<?php
/**
 * راه‌انداز سامانه: بارگذاری تنظیمات، اتصال پایگاه داده و نشست
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');

$configFile = APP_ROOT . '/config/config.php';

if (!is_file($configFile)) {
    if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/install') === false) {
        header('Location: install/index.php');
        exit;
    }
    return;
}

$CONFIG = require $configFile;
if (!is_array($CONFIG)) {
    http_response_code(500);
    exit('فایل پیکربندی نامعتبر است. لطفاً سامانه را دوباره نصب کنید.');
}

date_default_timezone_set($CONFIG['timezone'] ?? 'Asia/Tehran');
mb_internal_encoding('UTF-8');

if (!empty($CONFIG['debug'])) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
    ini_set('display_errors', '0');
}

require_once APP_ROOT . '/app/helpers.php';
require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';

// نشست امن
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $secure,
    ]);
    session_name('gymsess');
    @session_start();
}

// اتصال پایگاه داده
try {
    DB::init($CONFIG['db']);
} catch (Throwable $e) {
    http_response_code(500);
    $message = 'اتصال به پایگاه داده برقرار نشد. لطفاً اطلاعات فایل config/config.php را بررسی کنید.';
    if (!empty($CONFIG['debug'])) {
        $message .= '<br><small style="direction:ltr;display:block;margin-top:10px">' . e($e->getMessage()) . '</small>';
    }
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>خطای پایگاه داده</title>'
        . '<style>body{font-family:Tahoma,sans-serif;background:#f4f6f8;display:grid;place-items:center;min-height:100vh;margin:0}'
        . '.box{background:#fff;padding:32px 36px;border-radius:16px;box-shadow:0 10px 40px rgba(15,23,42,.09);max-width:540px;line-height:2}'
        . 'h1{font-size:20px;margin:0 0 10px;color:#b91c1c}</style></head><body><div class="box"><h1>خطا در اتصال به پایگاه داده</h1><p>'
        . $message . '</p><p><a href="install/index.php">اجرای مجدد ویزارد نصب</a></p></div></body></html>';
    exit;
}

// بررسی نصب بودن جداول
try {
    if (!db_exists('users') || !db_exists('settings')) {
        if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/install') === false) {
            header('Location: install/index.php');
            exit;
        }
    }
} catch (Throwable $e) {
    // ادامه می‌دهیم؛ خطا در صفحه مربوطه نمایش داده می‌شود
}
