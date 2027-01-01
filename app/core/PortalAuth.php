<?php
declare(strict_types=1);

/**
 * Athlete self-service portal authentication (v3, ADR-012).
 *
 * Athletes are NOT rows in {users}: they sign in against {athlete_accounts} and their session
 * carries `pid` (athlete id) instead of `uid`. Staff routes only ever look at `uid`, portal
 * routes only at `pid`, and signing in as one clears the other, so an athlete session can never
 * satisfy a staff access check. Every portal query is scoped by the session's athlete id; no
 * portal route accepts an athlete id from the request.
 */
final class PortalAuth
{
    private const MAX_FAILS = 5;
    private const WINDOW_MIN = 15;
    public const INVITE_DAYS = 7;

    private static ?array $athlete = null;

    /** The signed-in athlete (with account), or null. Disabled accounts are signed out. */
    public static function athlete(): ?array
    {
        if (self::$athlete !== null) {
            return self::$athlete;
        }
        if (empty($_SESSION['pid'])) {
            return null;
        }
        $a = DB::one(
            'SELECT a.id, a.first_name, a.last_name, a.national_code, a.mobile, a.photo, a.birth_date, a.gender, a.is_active,
                    acc.is_enabled, acc.last_login_at
             FROM {athletes} a JOIN {athlete_accounts} acc ON acc.athlete_id = a.id WHERE a.id = ?',
            [(int)$_SESSION['pid']]
        );
        if (!$a || !(int)$a['is_enabled'] || !(int)$a['is_active']) {
            Auth::logout();
            return null;
        }
        return self::$athlete = $a;
    }

    public static function id(): int
    {
        return (int)(self::athlete()['id'] ?? 0);
    }

    private static function lockKey(string $login): string
    {
        return 'p:' . mb_substr($login, 0, 58);
    }

    public static function isLocked(string $login): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
        // Password-reset bookkeeping rows (r:/v: keys) have their own limits and never lock sign-in.
        $byIp = (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND attempted_at > ? AND username NOT LIKE 'r:%' AND username NOT LIKE 'v:%'", [client_ip(), $since]);
        $byUser = (int)DB::value('SELECT COUNT(*) FROM {login_attempts} WHERE username = ? AND attempted_at > ?', [self::lockKey($login), $since]);
        return $byIp >= self::MAX_FAILS * 2 || $byUser >= self::MAX_FAILS;
    }

    private static function fail(string $login): string
    {
        DB::run('INSERT INTO {login_attempts} (ip, username, attempted_at) VALUES (?, ?, ?)', [client_ip(), self::lockKey($login), now_sql()]);
        return self::isLocked($login) ? 'locked' : 'failed';
    }

    /** Login identifier -> normalised national code or mobile ('' when neither). */
    public static function normalizeLogin(string $login): string
    {
        $s = preg_replace('/[\s\-]/', '', to_latin_digits(trim($login)));
        if (preg_match('/^\d{10}$/', $s) && $s[0] !== '9') {
            return $s; // national code
        }
        return Sms::normalizeMobile($s) ?? '';
    }

    /**
     * Accounts matching a national code (unique) or a mobile (siblings may share a parent's number).
     * @return array<int, array>
     */
    private static function candidates(string $login): array
    {
        if ($login === '') {
            return [];
        }
        $col = valid_mobile($login) ? 'a.mobile' : 'a.national_code';
        return DB::all(
            "SELECT a.id, a.is_active, acc.password_hash, acc.invite_hash, acc.invite_expires, acc.is_enabled
             FROM {athletes} a JOIN {athlete_accounts} acc ON acc.athlete_id = a.id WHERE $col = ? LIMIT 10",
            [$login]
        );
    }

    /** @return string ok | locked | failed */
    public static function attempt(string $rawLogin, string $password): string
    {
        $login = self::normalizeLogin($rawLogin);
        $key = $login !== '' ? $login : mb_strtolower(trim($rawLogin));
        if (self::isLocked($key)) {
            return 'locked';
        }
        $match = null;
        foreach (self::candidates($login) as $c) {
            if ($c['password_hash'] && password_verify($password, $c['password_hash']) && (int)$c['is_enabled'] && (int)$c['is_active']) {
                $match = $c;
                break;
            }
        }
        if ($match === null) {
            password_verify($password, password_hash('x', PASSWORD_DEFAULT)); // timing
            return self::fail($key);
        }
        self::signIn((int)$match['id']);
        return 'ok';
    }

    /**
     * Redeem a one-time invite code and set the password. @return string ok | locked | failed | weak
     */
    public static function activate(string $rawLogin, string $code, string $password): string
    {
        $login = self::normalizeLogin($rawLogin);
        $key = $login !== '' ? $login : mb_strtolower(trim($rawLogin));
        if (self::isLocked($key)) {
            return 'locked';
        }
        $code = strtoupper(preg_replace('/[\s\-]/', '', to_latin_digits($code)));
        $hash = hash('sha256', $code);
        $match = null;
        foreach (self::candidates($login) as $c) {
            if ($c['invite_hash'] && hash_equals($c['invite_hash'], $hash) && $c['invite_expires'] >= now_sql()
                && (int)$c['is_enabled'] && (int)$c['is_active']) {
                $match = $c;
                break;
            }
        }
        if ($match === null) {
            return self::fail($key);
        }
        if (!self::strongEnough($password)) {
            return 'weak';
        }
        DB::run('UPDATE {athlete_accounts} SET password_hash = ?, invite_hash = NULL, invite_expires = NULL, updated_at = ? WHERE athlete_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), now_sql(), (int)$match['id']]);
        self::signIn((int)$match['id']);
        return 'ok';
    }

    public static function strongEnough(string $pw): bool
    {
        return mb_strlen($pw) >= 8 && preg_match('/\d/', to_latin_digits($pw)) && preg_match('/\D/', $pw);
    }

    private static function signIn(int $athleteId): void
    {
        session_regenerate_id(true);
        unset($_SESSION['uid']);          // never both a staff and an athlete session
        $_SESSION['pid'] = $athleteId;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        self::$athlete = null;
        DB::run('UPDATE {athlete_accounts} SET last_login_at = ? WHERE athlete_id = ?', [now_sql(), $athleteId]);
        DB::run('DELETE FROM {login_attempts} WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        Activity::log('portal.login', 'ورود ورزشکار به پنل', 'athletes/show', $athleteId);
    }

    /** New one-time invite code (returned once, stored hashed). Format: XXXX-XXXX, no look-alike chars. */
    public static function newInvite(int $athleteId): array
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $expires = date('Y-m-d H:i:s', time() + self::INVITE_DAYS * 86400);
        self::ensureAccount($athleteId);
        DB::run('UPDATE {athlete_accounts} SET invite_hash = ?, invite_expires = ?, is_enabled = 1, updated_at = ? WHERE athlete_id = ?',
            [hash('sha256', $code), $expires, now_sql(), $athleteId]);
        return ['code' => substr($code, 0, 4) . '-' . substr($code, 4), 'expires' => $expires];
    }

    public static function ensureAccount(int $athleteId): void
    {
        DB::run('INSERT IGNORE INTO {athlete_accounts} (athlete_id, is_enabled, created_by, created_at) VALUES (?, 1, ?, ?)',
            [$athleteId, Auth::id() ?: null, now_sql()]);
    }

    // ------------------------------------------------------------------ password reset by SMS OTP (v4)

    public const OTP_TTL_MIN = 10;
    public const OTP_MAX_TRIES = 5;          // wrong codes per issued code
    public const OTP_PER_HOUR = 3;           // codes per identifier per hour
    public const OTP_COOLDOWN_SEC = 60;      // between two requests for the same identifier
    public const OTP_IP_PER_HOUR = 10;       // reset requests per IP per hour (known or not)
    public const OTP_VERIFY_IP_PER_HOUR = 20;

    public static function otpHash(int $athleteId, string $code): string
    {
        return hash_hmac('sha256', 'otp|' . $athleteId . '|' . $code, Crypto::key());
    }

    /** A fresh 6-digit code (leading zeros kept). */
    public static function otpCode(): string
    {
        return str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** Typed code -> 6 Latin digits or '' (Persian/Arabic digits, spaces and dashes accepted). */
    public static function otpNormalize(string $raw): string
    {
        $code = (string)preg_replace('/\D/', '', to_latin_digits($raw));
        return strlen($code) === 6 ? $code : '';
    }

    /**
     * Pure check of one stored reset row against a typed code (unit-tested): unused, not expired,
     * under the wrong-code limit, and the keyed hash matches (constant-time).
     */
    public static function otpMatches(?array $row, string $rawCode, string $nowSql): bool
    {
        $code = self::otpNormalize($rawCode);
        if ($row === null || $code === '' || !empty($row['used_at']) || (string)$row['expires_at'] < $nowSql
            || (int)$row['attempts'] >= self::OTP_MAX_TRIES) {
            return false;
        }
        return hash_equals((string)$row['code_hash'], self::otpHash((int)$row['athlete_id'], $code));
    }

    private static function countKey(string $col, string $val, int $seconds): int
    {
        $since = date('Y-m-d H:i:s', time() - $seconds);
        return (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE $col = ? AND attempted_at > ?", [$val, $since]);
    }

    private static function countIpPrefix(string $prefix, int $seconds): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND username LIKE ? AND attempted_at > ?',
            [client_ip(), $prefix . '%', date('Y-m-d H:i:s', time() - $seconds)]);
    }

    /**
     * Step 1: send a one-time code. The answer never says whether an account exists ('sent' for
     * unknown identifiers too); limits apply equally to known and unknown identifiers.
     * @return string sent | unavailable | locked | wait
     */
    public static function requestReset(string $rawLogin): string
    {
        if (!Sms::canDeliver()) {
            return 'unavailable';
        }
        $login = self::normalizeLogin($rawLogin);
        $key = 'r:' . mb_substr($login !== '' ? $login : mb_strtolower(trim($rawLogin)), 0, 58);
        if (self::countIpPrefix('r:', 3600) >= self::OTP_IP_PER_HOUR || self::countKey('username', $key, 3600) >= self::OTP_PER_HOUR) {
            return 'locked';
        }
        if (self::countKey('username', $key, self::OTP_COOLDOWN_SEC) > 0) {
            return 'wait';
        }
        DB::run('INSERT INTO {login_attempts} (ip, username, attempted_at) VALUES (?, ?, ?)', [client_ip(), $key, now_sql()]);
        $eligible = array_values(array_filter(self::candidates($login), static fn($c) => (int)$c['is_enabled'] && (int)$c['is_active']));
        if (!$eligible) {
            return 'sent';
        }
        if (count($eligible) > 1) {
            // Siblings sharing a parent's mobile: a code can't say whose password it resets.
            $a = DB::one('SELECT mobile FROM {athletes} WHERE id = ?', [(int)$eligible[0]['id']]);
            Sms::send(null, $a['mobile'] ?? null, 'otp', 'برای بازیابی رمز پنل ورزشکار ' . APP_NAME . '، چون این شماره برای چند نفر ثبت شده، با «کد ملی» درخواست بدهید.');
            return 'sent';
        }
        $aid = (int)$eligible[0]['id'];
        $a = DB::one('SELECT mobile FROM {athletes} WHERE id = ?', [$aid]);
        if (!Sms::normalizeMobile($a['mobile'] ?? null)) {
            return 'sent'; // nowhere to send; same answer
        }
        $code = self::otpCode();
        DB::run('UPDATE {password_resets} SET used_at = ? WHERE athlete_id = ? AND used_at IS NULL', [now_sql(), $aid]);
        DB::insert('password_resets', ['athlete_id' => $aid, 'code_hash' => self::otpHash($aid, $code),
            'expires_at' => date('Y-m-d H:i:s', time() + self::OTP_TTL_MIN * 60), 'attempts' => 0, 'ip' => client_ip(), 'created_at' => now_sql()]);
        $text = 'کد بازیابی رمز پنل ورزشکار ' . APP_NAME . ': ' . $code . "\n" . 'این کد ' . fa((string)self::OTP_TTL_MIN) . ' دقیقه اعتبار دارد. آن را به کسی ندهید.';
        Sms::send($aid, $a['mobile'], 'otp', $text, str_replace($code, '******', $text));
        Activity::log('portal.reset_request', 'درخواست بازیابی رمز پنل ورزشکار', 'athletes/show', $aid);
        return 'sent';
    }

    /** Step 2: code + new password. @return string ok | invalid | locked | weak */
    public static function completeReset(string $rawLogin, string $code, string $password): string
    {
        $login = self::normalizeLogin($rawLogin);
        $vkey = 'v:' . mb_substr($login !== '' ? $login : mb_strtolower(trim($rawLogin)), 0, 58);
        if (self::countIpPrefix('v:', 3600) >= self::OTP_VERIFY_IP_PER_HOUR) {
            return 'locked';
        }
        $match = null;
        foreach (self::candidates($login) as $c) {
            if (!(int)$c['is_enabled'] || !(int)$c['is_active']) {
                continue;
            }
            $r = DB::one('SELECT * FROM {password_resets} WHERE athlete_id = ? AND used_at IS NULL AND expires_at >= ? ORDER BY id DESC LIMIT 1',
                [(int)$c['id'], now_sql()]);
            if ($r) {
                $match = $r;
                break;
            }
        }
        if (!self::otpMatches($match, $code, now_sql())) {
            DB::run('INSERT INTO {login_attempts} (ip, username, attempted_at) VALUES (?, ?, ?)', [client_ip(), $vkey, now_sql()]);
            if ($match !== null) {
                DB::run('UPDATE {password_resets} SET attempts = attempts + 1, used_at = IF(attempts >= ?, ?, used_at) WHERE id = ?',
                    [self::OTP_MAX_TRIES, now_sql(), (int)$match['id']]);
            }
            return 'invalid';
        }
        if (!self::strongEnough($password)) {
            return 'weak';
        }
        $aid = (int)$match['athlete_id'];
        $claimed = DB::run('UPDATE {password_resets} SET used_at = ? WHERE id = ? AND used_at IS NULL', [now_sql(), (int)$match['id']])->rowCount();
        if ($claimed !== 1) {
            return 'invalid';
        }
        DB::run('UPDATE {athlete_accounts} SET password_hash = ?, invite_hash = NULL, invite_expires = NULL, updated_at = ? WHERE athlete_id = ?',
            [password_hash($password, PASSWORD_DEFAULT), now_sql(), $aid]);
        Activity::log('portal.reset', 'رمز پنل ورزشکار با کد پیامکی بازیابی شد', 'athletes/show', $aid);
        self::signIn($aid);
        return 'ok';
    }
}
