<?php
/**
 * سامانه مدیریت باشگاه — نقطه ورود اصلی
 */

require_once __DIR__ . '/app/bootstrap.php';

require_login();

$routes = [
    'dashboard'   => ['app/pages/dashboard.php', 'داشبورد', 'dashboard'],
    'athletes'    => ['app/pages/athletes.php', 'ورزشکاران', 'athletes'],
    'athlete_new' => ['app/pages/athlete_form.php', 'ثبت ورزشکار جدید', 'athletes'],
    'athlete_edit'=> ['app/pages/athlete_form.php', 'ویرایش ورزشکار', 'athletes'],
    'athlete_view'=> ['app/pages/athlete_view.php', 'پروفایل ورزشکار', 'athletes'],
    'sports'      => ['app/pages/sports.php', 'رشته‌های ورزشی', 'sports'],
    'coaches'     => ['app/pages/coaches.php', 'مربیان', 'coaches'],
    'coach_new'   => ['app/pages/coach_form.php', 'افزودن مربی', 'coaches'],
    'coach_edit'  => ['app/pages/coach_form.php', 'ویرایش مربی', 'coaches'],
    'coach_view'  => ['app/pages/coach_view.php', 'پروفایل مربی', 'coaches'],
    'classes'     => ['app/pages/classes.php', 'کلاس‌ها', 'classes'],
    'class_new'   => ['app/pages/class_form.php', 'کلاس جدید', 'classes'],
    'class_edit'  => ['app/pages/class_form.php', 'ویرایش کلاس', 'classes'],
    'class_view'  => ['app/pages/class_view.php', 'جزئیات کلاس', 'classes'],
    'enrollments' => ['app/pages/enrollments.php', 'ثبت‌نام‌ها', 'enrollments'],
    'attendance'  => ['app/pages/attendance.php', 'حضور و غیاب', 'attendance'],
    'progress'    => ['app/pages/progress.php', 'روند پیشرفت', 'progress'],
    'payments'    => ['app/pages/payments.php', 'پرداخت‌ها', 'payments'],
    'reports'     => ['app/pages/reports.php', 'گزارش‌ها', 'reports'],
    'users'       => ['app/pages/users.php', 'کاربران سامانه', 'users'],
    'settings'    => ['app/pages/settings.php', 'تنظیمات', 'settings'],
    'profile'     => ['app/pages/profile.php', 'حساب کاربری من', 'dashboard'],
];

$page = (string) ($_GET['page'] ?? 'dashboard');
$page = preg_replace('/[^a-z_]/', '', $page);
if (!isset($routes[$page])) {
    http_response_code(404);
    $page = 'dashboard';
}

[$file, $title, $activePage] = $routes[$page];
$pageTitle = $title;
$pageSubtitle = '';
$pageActions = '';

ob_start();
require APP_ROOT . '/' . $file;
$content = ob_get_clean();
if (!isset($pageTitle)) {
    $pageTitle = $title;
}
include APP_ROOT . '/app/views/layout.php';
