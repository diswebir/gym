<?php
declare(strict_types=1);

define('ROOT_DIR', dirname(__DIR__));
define('PUBLIC_DIR', ROOT_DIR . '/public');

$configFile = ROOT_DIR . '/config/config.php';
if (is_file($configFile)) {
    // Some development servers keep opcache entries between requests. Invalidate
    // the generated config so the installer can finish without a server restart.
    clearstatcache(true, $configFile);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($configFile, true);
    }
    $GLOBALS['app_config'] = require $configFile;
} else {
    $GLOBALS['app_config'] = [
        'installed' => false,
        'app' => ['name' => 'باشگاه من', 'tagline' => 'مدیریت هوشمند باشگاه'],
        'db' => ['driver' => 'sqlite', 'sqlite_path' => 'storage/gym.sqlite'],
    ];
}

if (session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/schema.php';
