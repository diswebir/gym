<?php
/**
 * بارگذاری تنظیمات، نشست و فایل‌های پایه
 */

define('APP_VERSION', '1.0.0');
define('BASE_PATH', dirname(__DIR__));

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
$scriptDir = rtrim($scriptDir, '/');
if (substr($scriptDir, -7) === '/install') {
    $scriptDir = substr($scriptDir, 0, -7);
}
$cookiePath = ($scriptDir === '' || $scriptDir === '.') ? '/' : $scriptDir . '/';

$configFile = BASE_PATH . '/config.php';
$config = null;
if (is_file($configFile)) {
    $config = require $configFile;
}
if (!is_array($config)) {
    $config = null;
}

if (!defined('BASE_URL')) {
    define('BASE_URL', ($config !== null && !empty($config['app_url']))
        ? rtrim($config['app_url'], '/') . '/'
        : $cookiePath);
}

define('APP_INSTALLED', $config !== null && is_file(BASE_PATH . '/install/.installed'));
define('APP_CONFIG', $config);

if (!defined('DB_PREFIX')) {
    define('DB_PREFIX', $config !== null ? (string) ($config['db_prefix'] ?? 'gym_') : 'gym_');
}
date_default_timezone_set($config['timezone'] ?? 'Asia/Tehran');

$https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => $cookiePath,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

if (!defined('INSTALL_MODE')) {
    ini_set('display_errors', !empty($config['debug']) ? '1' : '0');
    error_reporting(E_ALL);
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/charts.php';
require_once __DIR__ . '/layout.php';
