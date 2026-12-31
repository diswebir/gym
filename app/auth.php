<?php
/**
 * احراز هویت و کنترل دسترسی
 */

function current_user()
{
    static $user = null;
    static $loadedKey = null;
    $id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    $reset = isset($_SESSION['_auth_reset']) ? (string) $_SESSION['_auth_reset'] : '';
    $key = $id . '|' . $reset;
    if ($loadedKey !== $key) {
        $loadedKey = $key;
        $user = null;
        if ($id > 0) {
            $row = db_one('SELECT * FROM users WHERE id = ? AND is_active = 1', array($id));
            if ($row) {
                $user = $row;
            }
        }
    }
    return $user;
}

/** پاک کردن حافظه موقت کاربر جاری (بعد از تغییر اطلاعات کاربر) */
function reset_auth_cache()
{
    if (!isset($_SESSION['_auth_reset'])) {
        $_SESSION['_auth_reset'] = 0;
    }
    $_SESSION['_auth_reset'] = (int) $_SESSION['_auth_reset'] + 1;
}

function is_logged_in()
{
    return current_user() !== null;
}

function user_role()
{
    $u = current_user();
    return $u ? $u['role'] : '';
}

function is_admin()
{
    $role = user_role();
    return $role === 'admin' || $role === 'manager';
}

function is_super_admin()
{
    return user_role() === 'admin';
}

function is_coach_only()
{
    return user_role() === 'coach';
}

/** تلاش برای ورود */
function attempt_login($username, $password)
{
    $username = trim($username);
    if ($username === '' || $password === '') {
        return 'نام کاربری و رمز عبور را وارد کنید.';
    }
    $user = db_one('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1', array($username, $username));
    if (!$user) {
        return 'نام کاربری یا رمز عبور نادرست است.';
    }
    if ((int) $user['is_active'] !== 1) {
        return 'حساب کاربری شما غیرفعال است. با مدیر باشگاه تماس بگیرید.';
    }
    if (!password_verify($password, $user['password_hash'])) {
        return 'نام کاربری یا رمز عبور نادرست است.';
    }
    // بازتولید شناسه نشست برای جلوگیری از session fixation
    if (!headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user_id'] = (int) $user['id'];
    db_update('users', array('last_login_at' => date('Y-m-d H:i:s')), 'id = ?', array((int) $user['id']));
    return null;
}

function logout()
{
    $_SESSION = array();
    if (ini_get('session.use_cookies') && !headers_sent()) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/** الزام ورود */
function require_login()
{
    if (!is_logged_in()) {
        redirect('login');
    }
}

/** الزام نقش مدیر */
function require_admin()
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        flash('danger', 'شما مجوز دسترسی به این بخش را ندارید.');
        redirect('dashboard');
    }
}

/** الزام یکی از نقش‌های داده شده */
function require_role(array $roles)
{
    require_login();
    if (!in_array(user_role(), $roles, true)) {
        http_response_code(403);
        flash('danger', 'شما مجوز دسترسی به این بخش را ندارید.');
        redirect('dashboard');
    }
}

/** بررسی مالکیت رکورد برای مربیان */
function can_access_athlete($athleteId)
{
    if (is_admin()) {
        return true;
    }
    $u = current_user();
    if (!$u || $u['role'] !== 'coach') {
        return false;
    }
    $count = (int) db_val(
        'SELECT COUNT(*) FROM class_enrollments ce
         JOIN classes c ON c.id = ce.class_id
         WHERE ce.athlete_id = ? AND c.coach_id = ?',
        array((int) $athleteId, (int) $u['coach_id'] ?: (int) $u['id']),
        0
    );
    return $count > 0;
}

function can_access_class($classId)
{
    if (is_admin()) {
        return true;
    }
    $u = current_user();
    if (!$u || $u['role'] !== 'coach') {
        return false;
    }
    $coachId = get_coach_id_for_user($u);
    if (!$coachId) {
        return false;
    }
    $count = (int) db_val('SELECT COUNT(*) FROM classes WHERE id = ? AND coach_id = ?', array((int) $classId, $coachId), 0);
    return $count > 0;
}

/** یافتن شناسه مربی متصل به کاربر */
function get_coach_id_for_user($user)
{
    if (!$user) {
        return 0;
    }
    if (!empty($user['coach_id'])) {
        return (int) $user['coach_id'];
    }
    $cid = (int) db_val('SELECT id FROM coaches WHERE user_id = ?', array((int) $user['id']), 0);
    return $cid;
}


/* ------------------------------------------------------------------ */
/* محدوده دسترسی مربیان (SQL)                                          */
/* ------------------------------------------------------------------ */

/** شرط SQL برای مشاهده فقط ورزشکاران کلاس‌های مربی واردشده */
function coach_scope_athlete_ids_sql()
{
    $u = current_user();
    if (!$u || $u['role'] !== 'coach') {
        return null;
    }
    $coachId = get_coach_id_for_user($u);
    if (!$coachId) {
        return array('sql' => '1 = 0', 'params' => array());
    }
    return array(
        'sql' => 'a.id IN (SELECT ce.athlete_id FROM class_enrollments ce JOIN classes c ON c.id = ce.class_id WHERE c.coach_id = ?)',
        'params' => array((int) $coachId),
    );
}

/** شرط SQL برای مشاهده فقط کلاس‌های مربی واردشده (alias جدول classes = c) */
function classes_scope_sql()
{
    $u = current_user();
    if (!$u || $u['role'] !== 'coach') {
        return null;
    }
    $coachId = get_coach_id_for_user($u);
    if (!$coachId) {
        return array('sql' => '1 = 0', 'params' => array());
    }
    return array('sql' => 'c.coach_id = ?', 'params' => array((int) $coachId));
}
