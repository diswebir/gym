<?php
/**
 * احراز هویت و سطح دسترسی
 */

function current_user(): ?array
{
    static $cached = false;
    static $user = null;

    if ($cached) {
        return $user;
    }
    $cached = true;

    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $row = db_one('SELECT * FROM users WHERE id = ?', [$id]);
    if (!$row || (int) $row['active'] !== 1) {
        return null;
    }
    $user = $row;
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['intended'] = $_SERVER['REQUEST_URI'] ?? null;
        redirect('login.php');
    }
}

function is_admin(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'admin';
}

function is_staff(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'staff';
}

function is_coach(): bool
{
    $u = current_user();
    return $u && $u['role'] === 'coach';
}

function has_cap(string $cap): bool
{
    $u = current_user();
    if (!$u) {
        return false;
    }
    $caps = [
        'admin' => ['view', 'edit', 'delete', 'users', 'settings', 'finance', 'attendance', 'progress'],
        'staff' => ['view', 'edit', 'finance', 'attendance', 'progress'],
        'coach' => ['view', 'attendance', 'progress'],
    ];
    return in_array($cap, $caps[$u['role']] ?? [], true);
}

function require_cap(string $cap): void
{
    require_login();
    if (!has_cap($cap)) {
        deny('شما اجازه دسترسی به این بخش را ندارید.');
    }
}

/**
 * محدوده مربی: شناسه مربی متصل به حساب کاربری یا null برای دسترسی کامل
 */
function coach_scope(): ?int
{
    $u = current_user();
    if ($u && $u['role'] === 'coach') {
        return (int) ($u['coach_id'] ?? 0);
    }
    return null;
}

/**
 * آیا کاربر جاری به این کلاس دسترسی دارد؟
 */
function can_access_class(int $classId): bool
{
    $scope = coach_scope();
    if ($scope === null) {
        return true;
    }
    $coachId = db_val('SELECT coach_id FROM classes WHERE id = ?', [$classId]);
    return (int) $coachId === $scope;
}

function can_access_athlete(int $athleteId): bool
{
    $scope = coach_scope();
    if ($scope === null) {
        return true;
    }
    $count = db_val(
        'SELECT COUNT(*) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.athlete_id = ? AND c.coach_id = ?',
        [$athleteId, $scope]
    );
    return (int) $count > 0;
}

function deny(string $message = 'دسترسی غیرمجاز', int $code = 403): void
{
    http_response_code($code);
    $title = 'دسترسی غیرمجاز';
    $content = '<div class="card"><div class="empty-state">' . icon('shield', 'icon-xl') .
        '<h2>دسترسی غیرمجاز</h2><p>' . e($message) . '</p>' .
        '<a class="btn btn-primary" href="' . e(url('dashboard')) . '">بازگشت به داشبورد</a></div></div>';
    include APP_ROOT . '/app/views/layout.php';
    exit;
}

function login_rate_limited(): bool
{
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'time' => 0];
    if ($attempts['count'] >= 6 && (time() - $attempts['time']) < 600) {
        return true;
    }
    return false;
}

function login_register_failure(): void
{
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'time' => 0];
    if ((time() - $attempts['time']) > 600) {
        $attempts = ['count' => 0, 'time' => time()];
    }
    $attempts['count']++;
    $attempts['time'] = time();
    $_SESSION['login_attempts'] = $attempts;
}

function attempt_login(string $username, string $password): bool
{
    if (login_rate_limited()) {
        return false;
    }
    $user = db_one('SELECT * FROM users WHERE username = ?', [trim($username)]);
    if (!$user || !password_verify($password, $user['password'])) {
        login_register_failure();
        return false;
    }
    if ((int) $user['active'] !== 1) {
        return false;
    }
    login_user($user);
    unset($_SESSION['login_attempts']);
    return true;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    db_update('users', ['last_login' => now_iso()], 'id = ?', [(int) $user['id']]);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
