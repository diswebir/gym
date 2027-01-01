<?php
declare(strict_types=1);

final class Auth
{
    private const MAX_FAILS = 5;          // per window, per IP and per username
    private const WINDOW_MIN = 15;
    private const IDLE_SECONDS = 7200;    // 2h idle timeout

    private static ?array $user = null;

    public static function startSession(bool $https): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.use_trans_sid', '0');
        session_name('GYMSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => BASE_URL,
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        if (isset($_SESSION['uid'], $_SESSION['last_seen']) && $now - (int)$_SESSION['last_seen'] > self::IDLE_SECONDS) {
            self::logout();
            session_start();
            flash('info', 'به دلیل عدم فعالیت از حساب خارج شدید.');
        }
        $_SESSION['last_seen'] = $now;
    }

    public static function user(): ?array
    {
        if (self::$user !== null) {
            return self::$user;
        }
        if (empty($_SESSION['uid'])) {
            return null;
        }
        $u = DB::one('SELECT id, username, full_name, role, coach_id, is_active FROM {users} WHERE id = ?', [(int)$_SESSION['uid']]);
        if (!$u || !(int)$u['is_active']) {
            self::logout();
            return null;
        }
        // Coach accounts must be linked to a coach profile, otherwise they see nothing.
        self::$user = $u;
        return $u;
    }

    public static function id(): int
    {
        return (int)(self::user()['id'] ?? 0);
    }

    public static function isAdmin(): bool
    {
        return (self::user()['role'] ?? '') === 'admin';
    }

    public static function coachId(): int
    {
        $u = self::user();
        return ($u && $u['role'] === 'coach') ? (int)$u['coach_id'] : 0;
    }

    public static function isLocked(string $username): bool
    {
        $since = date('Y-m-d H:i:s', time() - self::WINDOW_MIN * 60);
        // Password-reset bookkeeping rows (r:/v:, v4) have their own limits and never lock sign-in.
        $byIp = (int)DB::value("SELECT COUNT(*) FROM {login_attempts} WHERE ip = ? AND attempted_at > ? AND username NOT LIKE 'r:%' AND username NOT LIKE 'v:%'", [client_ip(), $since]);
        $byUser = (int)DB::value('SELECT COUNT(*) FROM {login_attempts} WHERE username = ? AND attempted_at > ?', [$username, $since]);
        return $byIp >= self::MAX_FAILS * 2 || $byUser >= self::MAX_FAILS;
    }

    /** @return string 'ok' | 'locked' | 'failed' */
    public static function attempt(string $username, string $password): string
    {
        $username = mb_strtolower(trim($username));
        if (self::isLocked($username)) {
            return 'locked';
        }
        $u = DB::one('SELECT id, password_hash, is_active FROM {users} WHERE username = ?', [$username]);
        // Verify against a dummy hash when the user does not exist to keep timing similar.
        $hash = $u['password_hash'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $ok = password_verify($password, $hash) && $u && (int)$u['is_active'] === 1;
        if (!$ok) {
            DB::run('INSERT INTO {login_attempts} (ip, username, attempted_at) VALUES (?, ?, ?)', [client_ip(), $username, now_sql()]);
            return self::isLocked($username) ? 'locked' : 'failed';
        }
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            DB::run('UPDATE {users} SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), (int)$u['id']]);
        }
        DB::run('DELETE FROM {login_attempts} WHERE username = ?', [$username]);
        DB::run('UPDATE {users} SET last_login_at = ? WHERE id = ?', [now_sql(), (int)$u['id']]);
        session_regenerate_id(true);
        unset($_SESSION['pid']); // never both a staff and an athlete session (see PortalAuth)
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        self::$user = null;
        // Housekeeping: drop old attempts.
        DB::run('DELETE FROM {login_attempts} WHERE attempted_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        return 'ok';
    }

    public static function logout(): void
    {
        self::$user = null;
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                'httponly' => true, 'samesite' => 'Lax',
            ]);
            session_destroy();
        }
    }

    // ---- Object-level authorization for coaches ----

    /**
     * May the current user SEE this athlete's balance / unpaid charges? (v3, ADR-008 amended)
     * Admin: everyone. Coach: read-only, only athletes actively enrolled in one of their classes.
     * Writing money (payments, charges, voids), receipts, reports and club totals stay admin-only.
     */
    public static function canSeeAthleteFinance(int $athleteId): bool
    {
        return self::isAdmin() || self::canAccessAthlete($athleteId);
    }

    /** Can the current user act on this class (view roster, take attendance)? */
    public static function canAccessClass(int $classId): bool
    {
        if (self::isAdmin()) {
            return true;
        }
        $cid = self::coachId();
        return $cid > 0 && (int)DB::value('SELECT COUNT(*) FROM {classes} WHERE id = ? AND coach_id = ?', [$classId, $cid]) > 0;
    }

    /** Can the current user see this athlete (admin: all, coach: athletes actively enrolled in their classes)? */
    public static function canAccessAthlete(int $athleteId): bool
    {
        if (self::isAdmin()) {
            return true;
        }
        $cid = self::coachId();
        if ($cid <= 0) {
            return false;
        }
        return (int)DB::value(
            "SELECT COUNT(*) FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id
             WHERE e.athlete_id = ? AND c.coach_id = ? AND e.status = 'active'",
            [$athleteId, $cid]
        ) > 0;
    }
}
