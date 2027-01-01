<?php
declare(strict_types=1);

define('APP_VERSION', '4.0.0');
define('ROOT_PATH', dirname(__DIR__));
define('APP_PATH', __DIR__);
define('CONFIG_FILE', ROOT_PATH . '/config/config.php');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('LOCK_FILE', STORAGE_PATH . '/install.lock');

if (PHP_VERSION_ID < 80000) {
    http_response_code(500);
    exit('PHP 8.0 or newer is required.');
}

mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Tehran');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
if (is_dir(STORAGE_PATH . '/logs') && is_writable(STORAGE_PATH . '/logs')) {
    ini_set('error_log', STORAGE_PATH . '/logs/php-error.log');
}
error_reporting(E_ALL);

require APP_PATH . '/core/helpers.php';
require APP_PATH . '/core/Jdate.php';
require APP_PATH . '/core/DB.php';
require APP_PATH . '/core/Auth.php';
require APP_PATH . '/core/Upload.php';
require APP_PATH . '/core/Chart.php';
require APP_PATH . '/core/Migrator.php';
require APP_PATH . '/core/Ledger.php';
require APP_PATH . '/core/Activity.php';
require APP_PATH . '/core/Crypto.php';
require APP_PATH . '/core/Http.php';
require APP_PATH . '/core/Sms.php';
require APP_PATH . '/core/PortalAuth.php';
require APP_PATH . '/core/Backup.php';
require APP_PATH . '/core/Qr.php';
require APP_PATH . '/core/Payment.php';
require APP_PATH . '/core/Membership.php';
require APP_PATH . '/core/Notify.php';
require APP_PATH . '/core/Analytics.php';
require APP_PATH . '/views/layout/icons.php';

spl_autoload_register(static function (string $class): void {
    if (preg_match('/^[A-Za-z]+Controller$/', $class)) {
        $f = APP_PATH . '/controllers/' . $class . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});

/** Base URL path ("/" or "/sub/dir/") detected from the entry script, so the app works in any folder. */
function detect_base_url(int $levelsUp = 0): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    for ($i = 0; $i < $levelsUp; $i++) {
        $dir = str_replace('\\', '/', dirname($dir));
    }
    $dir = rtrim($dir, '/');
    return $dir . '/';
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/**
 * @param string[] $formTargets extra origins a form on this page may submit/redirect to (the payment
 *                              gateway's StartPay page: browsers apply form-action to redirects too)
 */
function send_security_headers(array $formTargets = [], bool $camera = false): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=' . ($camera ? '(self)' : '()') . ', microphone=(), geolocation=()');
    $fa = "'self'" . ($formTargets ? ' ' . implode(' ', array_map(static fn($o) => preg_replace('~[^A-Za-z0-9:/.\-]~', '', $o), $formTargets)) : '');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; font-src 'self'; worker-src 'self'; manifest-src 'self'; form-action $fa; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
