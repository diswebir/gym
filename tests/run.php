<?php
/**
 * تست‌های خودکار سامانه (بدون وابستگی خارجی)
 * اجرا: php tests/run.php
 */
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
$failures = 0;
$passes = 0;

function check(bool $ok, string $label): void
{
    global $failures, $passes;
    if ($ok) {
        $passes++;
        echo "  ✓ {$label}\n";
    } else {
        $failures++;
        echo "  ✗ {$label}\n";
    }
}

echo "== ۱. بررسی نحو PHP تمام فایل‌ها\n";
$lintFails = 0;
$iter = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
foreach ($iter as $file) {
    if ($file->getExtension() !== 'php') continue;
    $path = $file->getPathname();
    if (strpos($path, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) !== false) continue;
    try {
        token_get_all((string) file_get_contents($path), TOKEN_PARSE);
    } catch (ParseError $e) {
        $lintFails++;
        echo '    ' . substr($path, strlen($root)) . ': ' . $e->getMessage() . "\n";
    }
}
check($lintFails === 0, 'همه فایل‌های PHP نحو معتبر دارند');

echo "== ۲. نصب شِما و داده نمونه روی SQLite موقت\n";
define('INSTALL_MODE', true);
$tmpDb = sys_get_temp_dir() . '/gym_test_' . getmypid() . '.sqlite';
@unlink($tmpDb);

// bootstrap بدون config.php: فقط توابع بارگذاری می‌شوند
require $root . '/includes/bootstrap.php';
require_once $root . '/includes/seed.php';

$cfg = [
    'db_driver' => 'sqlite', 'db_sqlite_path' => $tmpDb, 'db_prefix' => 'gym_',
    'db_host' => '', 'db_port' => '', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    'app_url' => '', 'timezone' => 'Asia/Tehran',
];
$GLOBALS['DB_PREFIX_OVERRIDE'] = 'gym_';
$pdo = db_connect($cfg);
$GLOBALS['__db'] = $pdo;

install_schema($pdo, 'sqlite', 'gym_');
check(true, 'install_schema اجرا شد');

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'gym_%'")->fetchAll(PDO::FETCH_COLUMN);
check(count($tables) >= 12, 'حداقل ۱۲ جدول ساخته شد (' . count($tables) . ' جدول)');

foreach (array_merge(default_settings(), ['club_name' => 'باشگاه تست', 'demo_mode' => '1']) as $k => $v) {
    save_setting($k, (string) $v);
}
check(setting('club_name') === 'باشگاه تست', 'تنظیمات ذخیره و خوانده می‌شوند');

seed_demo_data(['username' => 'admin', 'password' => 'Admin@1234', 'full_name' => 'مدیر تست']);
check((int) fetch_column('SELECT COUNT(*) FROM {prefix}athletes') === 12, 'داده نمونه: ۱۲ ورزشکار');
check((int) fetch_column('SELECT COUNT(*) FROM {prefix}classes') === 8, 'داده نمونه: ۸ کلاس');
check((int) fetch_column('SELECT COUNT(*) FROM {prefix}progress_logs') > 0, 'داده نمونه: سوابق پیشرفت');

echo "== ۳. احراز هویت و رمز عبور\n";
$admin = fetch_one('SELECT * FROM {prefix}users WHERE username = ?', ['admin']);
check($admin !== null && password_verify('Admin@1234', $admin['password_hash']), 'رمز مدیر با password_verify معتبر است');
check($admin !== null && !password_verify('wrong-pass', $admin['password_hash']), 'رمز اشتباه رد می‌شود');
check($admin !== null && strpos($admin['password_hash'], 'Admin@1234') === false, 'رمز به صورت متن ساده ذخیره نشده');
foreach (['coach1', 'athlete1'] as $u) {
    check(fetch_one('SELECT id FROM {prefix}users WHERE username = ?', [$u]) !== null, "حساب نمونه {$u} وجود دارد");
}

echo "== ۴. توابع کمکی\n";
check(persian_digits(123) === '۱۲۳', 'persian_digits اعداد را فارسی می‌کند');
$j = jalali_from_gregorian(2026, 12, 31);
check(is_array($j) && $j[0] === 1405, 'تبدیل میلادی به جلالی: ۱۴۰۵');
check(isset(STATUS_MAP['active']) && isset(PERMISSIONS['coach']), 'STATUS_MAP و PERMISSIONS بارگذاری شدند');
check(day_name(0) !== '' && day_name(6) !== '', 'day_name برای روزهای هفته مقدار دارد');

echo "== ۵. کوئری‌های اصلی صفحات\n";
$pagesQueries = [
    'داشبورد: کلاس‌های امروز' => 'SELECT COUNT(*) FROM {prefix}classes',
    'ثبت‌نام‌ها با join' => 'SELECT COUNT(*) FROM {prefix}class_enrollments e JOIN {prefix}classes c ON c.id = e.class_id JOIN {prefix}athletes a ON a.id = e.athlete_id',
    'حضور و غیاب' => 'SELECT COUNT(*) FROM {prefix}attendance',
    'لاگ فعالیت با join کاربر' => 'SELECT l.id FROM {prefix}audit_logs l LEFT JOIN {prefix}users u ON u.id = l.user_id LIMIT 5',
];
foreach ($pagesQueries as $label => $sql) {
    $ok = true;
    try { fetch_all($sql); } catch (Throwable $e) { $ok = false; echo "    " . $e->getMessage() . "\n"; }
    check($ok, $label);
}

echo "== ۶. تولید SQL جداول\n";
$stmts = schema_statements('mysql', 'gym_');
$createCount = count(array_filter($stmts, fn($s) => strpos($s, 'CREATE TABLE') !== false));
check($createCount >= 12, 'schema_statements برای MySQL حداقل ۱۲ جدول تولید می‌کند');

@unlink($tmpDb);
@unlink($tmpDb . '-journal');

echo "\nنتیجه: {$passes} موفق، {$failures} ناموفق\n";
exit($failures === 0 ? 0 : 1);
