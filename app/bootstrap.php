<?php
/**
 * راه‌اندازی اولیه برنامه
 */

if (!defined('APP_ROOT')) {
    exit;
}

require_once APP_ROOT . '/app/version.php';

date_default_timezone_set('Asia/Tehran');
mb_internal_encoding('UTF-8');

require_once APP_ROOT . '/app/helpers.php';
require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';

/**
 * مسیر پوشه storage
 * در حالت تست (توسط تست‌ها قبل از لود شدن برنامه تعریف می‌شود) می‌تواند به پوشه موقت
 * اشاره کند تا داده‌های اصلی دست‌نخورده بمانند.
 */
if (!defined('STORAGE_PATH')) {
    define('STORAGE_PATH', APP_ROOT . '/storage');
}

if (!defined('CONFIG_PATH')) {
    define('CONFIG_PATH', APP_ROOT . '/app/config.php');
}

/** آیا سامانه نصب شده است؟ */
function is_installed()
{
    if (is_file(STORAGE_PATH . '/installed.lock')) {
        return true;
    }
    return false;
}

/** شروع نشست امن */
function start_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    $params = array(
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax',
    );
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params($params);
    } else {
        session_set_cookie_params(0, '/', '', $secure, true);
    }
    session_name('gymsession');
    @session_start();
}

/** هدرهای امنیتی */
function send_security_headers()
{
    if (headers_sent()) {
        return;
    }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    header('X-XSS-Protection: 1; mode=block');
}

/** ترجمه پیام‌های خطای آپلود/PDO به فارسی */
function friendly_db_error($e)
{
    $msg = $e instanceof Exception ? $e->getMessage() : (string) $e;
    if (stripos($msg, 'Access denied') !== false) {
        return 'نام کاربری یا رمز عبور پایگاه داده نادرست است.';
    }
    if (stripos($msg, 'Unknown database') !== false) {
        return 'پایگاه داده‌ای با این نام وجود ندارد. ابتدا آن را در سی‌پنل بسازید.';
    }
    if (stripos($msg, 'Connection refused') !== false || stripos($msg, 'No such host') !== false || stripos($msg, 'getaddrinfo') !== false) {
        return 'اتصال به سرور پایگاه داده برقرار نشد. آدرس سرور را بررسی کنید (در بیشتر هاست‌های سی‌پنل: localhost).';
    }
    return 'خطا در اتصال به پایگاه داده: ' . $msg;
}
