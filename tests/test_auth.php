<?php
/**
 * تست‌های احراز هویت، نقش‌ها و کنترل دسترسی
 */
require_once APP_ROOT . '/app/installer.php';

// سید کامل برای تست دسترسی‌ها
$adminId = reset_test_database(true);

// ---------- ورود ----------
$_SESSION = array();
test(attempt_login('admin', 'secret123') === null, 'attempt_login(): ورود با نام کاربری و رمز درست موفق است');
test(is_logged_in(), 'is_logged_in(): پس از ورود true');
test_equal('admin', user_role(), 'user_role(): نقش مدیر سامانه');
test(is_admin(), 'is_admin(): مدیر سامانه دسترسی مدیر دارد');
test(is_super_admin(), 'is_super_admin(): مدیر سامانه');

$_SESSION = array();
test(attempt_login('admin', 'رمزغلط') !== null, 'attempt_login(): رمز نادرست رد می‌شود');
test(!is_logged_in(), 'attempt_login(): پس از رمز نادرست وارد نشده است');

$_SESSION = array();
test(attempt_login('ناموجود', 'secret123') !== null, 'attempt_login(): نام کاربری ناموجود رد می‌شود');
test(attempt_login('', '') !== null, 'attempt_login(): ورودی خالی رد می‌شود');

// ورود با ایمیل
$_SESSION = array();
test(attempt_login('admin@test.local', 'secret123') === null, 'attempt_login(): ورود با ایمیل');

// کاربر غیرفعال
$inactiveId = db_insert('users', array(
    'username' => 'inactive1',
    'password_hash' => password_hash('pass123456', PASSWORD_DEFAULT),
    'full_name' => 'کاربر غیرفعال',
    'role' => 'manager',
    'is_active' => 0,
    'created_at' => date('Y-m-d H:i:s'),
));
$_SESSION = array();
$err = attempt_login('inactive1', 'pass123456');
test($err !== null && strpos($err, 'غیرفعال') !== false, 'attempt_login(): کاربر غیرفعال نمی‌تواند وارد شود');

// ---------- هش رمز ----------
$user = db_one('SELECT * FROM users WHERE id = ?', array($adminId));
test($user['password_hash'] !== 'secret123', 'رمز عبور به صورت متن ساده ذخیره نشده است');
test(password_verify('secret123', $user['password_hash']), 'هش رمز با password_verify تأیید می‌شود');
test(password_get_info($user['password_hash'])['algo'] !== null, 'الگوریتم هش رمز تعریف شده است');

// ---------- نقش‌ها ----------
$managerId = db_insert('users', array(
    'username' => 'manager1',
    'password_hash' => password_hash('pass123456', PASSWORD_DEFAULT),
    'full_name' => 'مدیر باشگاه',
    'role' => 'manager',
    'is_active' => 1,
    'created_at' => date('Y-m-d H:i:s'),
));
$coachUserId = db_insert('users', array(
    'username' => 'coachuser1',
    'password_hash' => password_hash('pass123456', PASSWORD_DEFAULT),
    'full_name' => 'مربی یک',
    'role' => 'coach',
    'coach_id' => 1,
    'is_active' => 1,
    'created_at' => date('Y-m-d H:i:s'),
));

login_as($managerId);
test(user_role() === 'manager', 'نقش مدیر باشگاه');
test(is_admin() === true, 'is_admin(): مدیر باشگاه هم دسترسی مدیر دارد');
test(is_super_admin() === false, 'is_super_admin(): مدیر باشگاه مدیر کل نیست');

login_as($coachUserId);
test(user_role() === 'coach', 'نقش مربی');
test(is_admin() === false, 'is_admin(): مربی دسترسی مدیر ندارد');
test(is_coach_only() === true, 'is_coach_only(): مربی');
test_equal(1, get_coach_id_for_user(current_user()), 'get_coach_id_for_user(): شناسه مربی متصل');

// ---------- محدوده دسترسی مربی ----------
login_as($coachUserId);
$scope = coach_scope_athlete_ids_sql();
test(is_array($scope) && strpos($scope['sql'], 'class_enrollments') !== false, 'coach_scope_athlete_ids_sql(): شرط محدودکننده برای مربی');
$rows = db_all("SELECT a.id FROM athletes a WHERE " . $scope['sql'], $scope['params']);
$coachAthletes = array();
foreach ($rows as $r) {
    $coachAthletes[] = (int) $r['id'];
}
test(count($coachAthletes) > 0, 'مربی فقط ورزشکاران کلاس‌های خودش را می‌بیند');
test(count($coachAthletes) < 6, 'مربی همه ورزشکاران باشگاه را نمی‌بیند');
test(can_access_athlete($coachAthletes[0]) === true, 'can_access_athlete(): دسترسی به ورزشکار کلاس خودش');
test(can_access_athlete(999999) === false, 'can_access_athlete(): عدم دسترسی به ورزشکار ناموجود/غیرمرتبط');

$cScope = classes_scope_sql();
test(is_array($cScope) && strpos($cScope['sql'], 'c.coach_id') !== false, 'classes_scope_sql(): شرط محدودکننده کلاس‌ها');
test(can_access_class(1) === true, 'can_access_class(): دسترسی به کلاس خودش (مربی ۱)');
// کلاس ۵ و ۶ مربی ۳ هستند
$otherClass = db_val('SELECT id FROM classes WHERE coach_id = 3 LIMIT 1');
test(can_access_class((int) $otherClass) === false, 'can_access_class(): عدم دسترسی به کلاس مربی دیگر');

// مدیر دسترسی کامل دارد
login_as($adminId);
test(can_access_athlete(1) === true && can_access_athlete(6) === true, 'مدیر به همه ورزشکاران دسترسی دارد');
test(can_access_class(1) === true && can_access_class((int) $otherClass) === true, 'مدیر به همه کلاس‌ها دسترسی دارد');
test(coach_scope_athlete_ids_sql() === null, 'مدیر محدودیت محدوده ندارد');
test(classes_scope_sql() === null, 'مدیر محدودیت کلاس ندارد');

// ---------- خروج ----------
login_as($adminId);
test(is_logged_in(), 'قبل از خروج وارد شده است');
logout();
test(!is_logged_in(), 'logout(): پس از خروج وارد نشده است');

// ---------- نشست کاربر حذف‌شده ----------
$_SESSION = array('user_id' => 999999);
test(!is_logged_in(), 'user_id ناموجود: کاربر واردشده محسوب نمی‌شود');
test(current_user() === null, 'current_user(): برای کاربر ناموجود null');

// ---------- دسترسی بدون ورود ----------
$_SESSION = array();
test(user_role() === '', 'user_role(): بدون ورود رشته خالی');
test(is_admin() === false, 'is_admin(): بدون ورود false');
test(get_coach_id_for_user(null) === 0, 'get_coach_id_for_user(null): صفر');

// ---------- role_label ----------
test_equal('مدیر باشگاه', role_label('manager'), 'role_label(): مدیر باشگاه');
test_equal('نقش ناشناس', role_label('نقش ناشناس'), 'role_label(): مقدار ناشناس همان‌طور برمی‌گردد');
