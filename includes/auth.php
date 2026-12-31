<?php
/**
 * احراز هویت و سطوح دسترسی
 */

const PERMISSIONS = [
    'admin' => ['*'],
    'coach' => [
        'view_dashboard', 'view_athletes', 'edit_athletes',
        'view_disciplines', 'view_coaches', 'view_classes', 'manage_classes',
        'view_enrollments', 'manage_enrollments',
        'view_athlete_disciplines', 'manage_athlete_disciplines',
        'view_attendance', 'manage_attendance',
        'view_progress', 'manage_progress', 'manage_goals',
        'view_audit', 'view_account',
    ],
    'athlete' => [
        'view_dashboard', 'view_disciplines', 'view_account',
    ],
];

function current_user(): ?array
{
    global $__current_user;
    if (array_key_exists('__current_user', $GLOBALS) && ($__current_user === null || is_array($__current_user))) {
        if ($__current_user !== null && (int) $__current_user['id'] === (int) ($_SESSION['user_id'] ?? 0)) {
            return $__current_user;
        }
    }
    $uid = (int) ($_SESSION['user_id'] ?? 0);
    if ($uid <= 0) {
        $__current_user = null;
        return null;
    }
    $user = fetch_one('SELECT * FROM {prefix}users WHERE id = ? AND is_active = 1', [$uid]);
    $__current_user = $user ?: null;
    if (!$user) {
        unset($_SESSION['user_id']);
    }
    return $__current_user;
}

function login_user(string $username, string $password): array
{
    $errors = [];
    $now = time();
    $attempts = $_SESSION['login_attempts'] ?? ['count' => 0, 'time' => $now];
    if ($now - $attempts['time'] > 900) {
        $attempts = ['count' => 0, 'time' => $now];
    }
    if ($attempts['count'] >= 6) {
        return [false, 'تلاش‌های ناموفق زیاد بوده است. لطفاً ۱۵ دقیقه دیگر تلاش کنید.'];
    }

    $user = fetch_one('SELECT * FROM {prefix}users WHERE username = ?', [clean($username)]);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        $attempts['count']++;
        $attempts['time'] = $now;
        $_SESSION['login_attempts'] = $attempts;
        return [false, 'نام کاربری یا رمز عبور اشتباه است.'];
    }
    if (!(int) $user['is_active']) {
        return [false, 'حساب شما غیرفعال است. با مدیر باشگاه تماس بگیرید.'];
    }

    unset($_SESSION['login_attempts']);
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $GLOBALS['__current_user'] = null;
    db_update('users', ['last_login_at' => now()], 'id = :id', [':id' => $user['id']]);
    log_action('login', 'users', (int) $user['id'], 'ورود به سامانه');
    return [true, ''];
}

function logout_user(): void
{
    log_action('logout', 'users', (int) ($_SESSION['user_id'] ?? 0), 'خروج از سامانه');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function has_perm(string $permission): bool
{
    $user = current_user();
    if (!$user) {
        return false;
    }
    $role = $user['role'] ?? '';
    $perms = PERMISSIONS[$role] ?? [];
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function require_login(): void
{
    if (!current_user()) {
        $next = url(get('page', 'dashboard'), array_filter([
            'action' => get('action'), 'id' => get('id'), 'tab' => get('tab'),
        ], fn($v) => $v !== ''));
        redirect(url('login', ['next' => $next]));
    }
}

function require_perm(string $permission): void
{
    require_login();
    if (!has_perm($permission)) {
        flash('شما مجوز انجام این عملیات را ندارید.', 'danger');
        redirect(url('dashboard'));
    }
}

/** برای نقش ورزشکار، شناسه ورزشکار مرتبط با حساب را برمی‌گرداند */
function athlete_scope_id(): int
{
    $user = current_user();
    if (!$user || $user['role'] !== 'athlete') {
        return 0;
    }
    return (int) ($user['related_id'] ?? 0);
}

function coaches_list(): array
{
    return fetch_all('SELECT id, full_name FROM {prefix}coaches WHERE status = "active" ORDER BY full_name');
}

function disciplines_list(): array
{
    return fetch_all('SELECT * FROM {prefix}disciplines ORDER BY name');
}

function athletes_list(): array
{
    return fetch_all('SELECT id, full_name, phone FROM {prefix}athletes ORDER BY full_name');
}
