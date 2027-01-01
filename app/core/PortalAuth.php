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
        $byIp = (int)DB::value('SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND attempted_at > ?', [client_ip(), $since]);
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
}
