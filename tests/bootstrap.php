<?php
/**
 * بوت‌استرپ تست‌های سامانه مدیریت باشگاه
 * ------------------------------------------------------------------
 * تست‌ها مستقل از داده‌های واقعی اجرا می‌شوند: یک پوشه موقت برای
 * storage و config ساخته می‌شود و پایگاه داده SQLite تستی در آن
 * قرار می‌گیرد. بنابراین اجرای تست‌ها هیچ اثری روی فایل‌های پروژه
 * ندارد و روی هر ماشینی (لوکال یا گیت‌هاب اکشنز) قابل اجراست.
 *
 * اجرا:  php tests/run.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.save_path', sys_get_temp_dir());
    @session_start();
}

define('APP_ROOT', dirname(__DIR__));

// پوشه موقت تست
$testStorage = sys_get_temp_dir() . '/gym_test_' . getmypid() . '_' . mt_rand(1000, 9999);
if (!is_dir($testStorage)) {
    mkdir($testStorage, 0777, true);
}
define('STORAGE_PATH', $testStorage);
define('CONFIG_PATH', $testStorage . '/config.php');

require_once APP_ROOT . '/app/bootstrap.php';
require_once APP_ROOT . '/app/installer.php';

// ----------------------------------------------------------------
// چارچوب کوچک تست
// ----------------------------------------------------------------

class TestRunner
{
    public static $passed = 0;
    public static $failed = 0;
    public static $failures = array();
    public static $currentFile = '';

    public static function ok($condition, $message)
    {
        if ($condition) {
            self::$passed++;
            echo "  \033[32m✔\033[0m {$message}\n";
        } else {
            self::$failed++;
            self::$failures[] = self::$currentFile . ' — ' . $message;
            echo "  \033[31m✖ {$message}\033[0m\n";
        }
    }

    public static function equal($expected, $actual, $message)
    {
        if ($expected === $actual) {
            self::ok(true, $message);
        } else {
            self::ok(false, $message . ' (انتظار: ' . var_export($expected, true) . ' | دریافت: ' . var_export($actual, true) . ')');
        }
    }

    public static function summary()
    {
        echo "\n==============================================\n";
        echo "نتیجه: " . self::$passed . " موفق، " . self::$failed . " ناموفق\n";
        if (self::$failed > 0) {
            echo "\nموارد ناموفق:\n";
            foreach (self::$failures as $f) {
                echo " - {$f}\n";
            }
        }
        echo "==============================================\n";
        return self::$failed === 0 ? 0 : 1;
    }
}

function test($condition, $message)
{
    TestRunner::ok($condition, $message);
}

function test_equal($expected, $actual, $message)
{
    TestRunner::equal($expected, $actual, $message);
}

/** بازنشانی کامل پایگاه داده تست */
function reset_test_database($seed = false)
{
    $cfg = CONFIG_PATH;
    if (is_file($cfg)) {
        @unlink($cfg);
    }
    $storage = STORAGE_PATH;
    foreach (glob($storage . '/*') as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
    $sqlite = $storage . '/gym.sqlite';
    Database::reset();
    $config = array(
        'driver' => 'sqlite',
        'sqlite_path' => $sqlite,
        'host' => 'localhost',
        'port' => 0,
        'database' => 'gym.sqlite',
        'username' => '',
        'password' => '',
        'charset' => 'utf8mb4',
    );
    install_write_config($config);
    $pdo = Database::testConnection('sqlite', array('sqlite_path' => $sqlite));
    install_run_schema($pdo, 'sqlite');
    install_write_lock();
    $adminId = db_insert('users', array(
        'username' => 'admin',
        'email' => 'admin@test.local',
        'password_hash' => password_hash('secret123', PASSWORD_DEFAULT),
        'full_name' => 'مدیر تست',
        'role' => 'admin',
        'is_active' => 1,
        'created_at' => date('Y-m-d H:i:s'),
    ));
    set_setting('club_name', 'باشگاه تست');
    set_setting('currency', 'تومان');
    if ($seed) {
        install_seed_demo(Database::pdo(), Database::driver(), $adminId);
    }
    return $adminId;
}

/** شبیه‌سازی ورود کاربر در نشست */
function login_as($userId)
{
    $_SESSION = array();
    $_SESSION['user_id'] = (int) $userId;
    $_SESSION['_csrf'] = 'test-csrf-token';
}

/** خواندن صفحه از کنترلر با ریدایرکت شبیه‌سازی‌شده */
function run_controller($name, $fn)
{
    $file = APP_ROOT . '/app/controllers/' . $name . '.php';
    if (!is_file($file)) {
        return 'missing controller';
    }
    require_once $file;
    if (!function_exists($fn)) {
        return 'missing handler ' . $fn;
    }
    return $fn();
}

/** ثبت فایل‌های تست */
function run_test_file($file)
{
    TestRunner::$currentFile = basename($file);
    echo "\n\033[1m▶ " . basename($file) . "\033[0m\n";
    require $file;
}

/** پاک‌سازی پوشه موقت تست در پایان */
register_shutdown_function(function () {
    $storage = STORAGE_PATH;
    if (is_dir($storage)) {
        foreach (glob($storage . '/*') as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        @rmdir($storage);
    }
});
