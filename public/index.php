<?php
/**
 * سامانه مدیریت باشگاه — نقطه ورود (Front Controller)
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}
require_once APP_ROOT . '/app/bootstrap.php';

start_session();
send_security_headers();

$route = isset($_GET['r']) ? trim($_GET['r'], '/') : '';
if ($route === '') {
    $route = is_installed() ? 'dashboard' : 'install';
}

// ---------------------------------------------------------------
// مسیرهایی که بدون نصب در دسترس‌اند
// ---------------------------------------------------------------
if (!is_installed()) {
    $installRoutes = array('install', 'install_check', 'install_database', 'install_admin', 'install_finish');
    if (!in_array($route, $installRoutes, true)) {
        redirect('install');
    }
} else {
    $installRoutesLocked = array('install', 'install_check', 'install_database', 'install_admin');
    // صفحه پایان نصب فقط بلافاصله پس از تکمیل نصب (نشانه _install_done در نشست) نمایش داده می‌شود
    if ($route === 'install_finish' && empty($_SESSION['_install_done'])) {
        redirect('dashboard');
    }
    if (in_array($route, $installRoutesLocked, true)) {
        redirect('dashboard');
    }
}

// ---------------------------------------------------------------
// نقشه مسیرها: نام => [فایل کنترلر]
// ---------------------------------------------------------------
$routes = array(
    // نصب
    'install'            => 'install',
    'install_check'      => 'install',
    'install_database'   => 'install',
    'install_admin'      => 'install',
    'install_finish'     => 'install',

    // احراز هویت
    'login'              => 'auth',
    'logout'             => 'auth',
    'profile'            => 'profile',

    // داشبورد
    'dashboard'          => 'dashboard',

    // ورزش‌ها
    'sports'             => 'sports',
    'sports_save'        => 'sports',
    'sports_delete'      => 'sports',
    'sports_toggle'      => 'sports',

    // مربیان
    'coaches'            => 'coaches',
    'coaches_save'       => 'coaches',
    'coaches_delete'     => 'coaches',
    'coaches_toggle'     => 'coaches',

    // ورزشکاران
    'athletes'           => 'athletes',
    'athlete_form'       => 'athletes',
    'athlete_save'       => 'athletes',
    'athlete_view'       => 'athletes',
    'athlete_delete'     => 'athletes',
    'athlete_sports_save'=> 'athletes',

    // کلاس‌ها
    'classes'            => 'classes',
    'class_form'         => 'classes',
    'class_save'         => 'classes',
    'class_view'         => 'classes',
    'class_delete'       => 'classes',
    'class_enroll'       => 'classes',
    'enrollment_update'  => 'classes',
    'enrollment_delete'  => 'classes',
    'enroll_bulk'        => 'classes',

    // حضور و غیاب
    'attendance'         => 'attendance',
    'attendance_save'    => 'attendance',

    // پیشرفت ورزشکاران
    'progress_form'      => 'progress',
    'progress_save'      => 'progress',
    'progress_delete'    => 'progress',

    // پرداخت‌ها
    'payments'           => 'payments',
    'payment_save'       => 'payments',
    'payment_delete'     => 'payments',

    // گزارش‌ها
    'reports'            => 'reports',
    'reports_export'     => 'reports',

    // کاربران (مدیر سامانه)
    'users'              => 'users',
    'user_form'          => 'users',
    'user_save'          => 'users',
    'user_delete'        => 'users',
    'user_toggle'        => 'users',

    // تنظیمات
    'settings'           => 'settings',
    'settings_save'      => 'settings',
);

if (!isset($routes[$route])) {
    http_response_code(404);
    view_plain('errors/404');
    exit;
}

$controllerFile = APP_ROOT . '/app/controllers/' . $routes[$route] . '.php';
if (!is_file($controllerFile)) {
    http_response_code(500);
    echo 'کنترلر یافت نشد.';
    exit;
}

try {
    require $controllerFile;
    if (function_exists('handle_' . $route)) {
        call_user_func('handle_' . $route);
    } else {
        $fn = 'handle_' . $route;
        http_response_code(500);
        echo 'تابع کنترلر یافت نشد: ' . e($route);
    }
} catch (PDOException $e) {
    http_response_code(500);
    if (is_logged_in()) {
        flash('danger', friendly_db_error($e));
        redirect('dashboard');
    }
    view_plain('errors/500', array('message' => friendly_db_error($e)));
} catch (Exception $e) {
    http_response_code(500);
    if (is_logged_in()) {
        flash('danger', 'خطای غیرمنتظره: ' . $e->getMessage());
        redirect('dashboard');
    }
    view_plain('errors/500', array('message' => $e->getMessage()));
}
