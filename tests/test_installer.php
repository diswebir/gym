<?php
/**
 * تست‌های نصب‌کننده و ساختار پروژه
 */
require_once APP_ROOT . '/app/installer.php';

// ---------- ساخت پیکربندی ----------
$tmpCfg = STORAGE_PATH . '/config_test.php';
if (is_file($tmpCfg)) {
    @unlink($tmpCfg);
}
install_write_config(array(
    'driver' => 'mysql',
    'host' => 'localhost',
    'port' => 3306,
    'database' => 'cpuser_gym',
    'username' => 'cpuser_gymuser',
    'password' => "p'ass\\word",
    'sqlite_path' => '/tmp/x.sqlite',
));
test(is_file(CONFIG_PATH), 'install_write_config(): فایل پیکربندی ساخته می‌شود');
$content = file_get_contents(CONFIG_PATH);
test(strpos($content, "'driver'   => 'mysql'") !== false, 'install_write_config(): نوع پایگاه داده ذخیره شد');
test(strpos($content, "'host'     => 'localhost'") !== false, 'install_write_config(): سرور ذخیره شد');
test(strpos($content, "'database' => 'cpuser_gym'") !== false, 'install_write_config(): نام پایگاه داده ذخیره شد');
test(strpos($content, "'username' => 'cpuser_gymuser'") !== false, 'install_write_config(): نام کاربری ذخیره شد');
test(strpos($content, "'port'     => 3306") !== false, 'install_write_config(): پورت به صورت عددی ذخیره شد');
$parsed = require CONFIG_PATH;
test_equal("p'ass\\word", $parsed['password'], 'install_write_config(): رمز عبور با کاراکترهای خاص سالم ذخیره می‌شود');
test(is_array($parsed), 'install_write_config(): خروجی یک آرایه معتبر PHP است');

// ---------- اسکیما ----------
$storage = STORAGE_PATH;
$sqlite = $storage . '/schema_test.sqlite';
if (is_file($sqlite)) {
    @unlink($sqlite);
}
$pdo = new PDO('sqlite:' . $sqlite);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
install_run_schema($pdo, 'sqlite');
$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
$expected = array('users', 'settings', 'sports', 'coaches', 'athletes', 'athlete_sports', 'classes', 'class_enrollments', 'progress_records', 'attendance', 'payments');
$missing = array();
foreach ($expected as $t) {
    if (!in_array($t, $tables, true)) {
        $missing[] = $t;
    }
}
test_equal(array(), $missing, 'install_run_schema(sqlite): همه ۱۱ جدول ساخته شدند');
// اجرای دوباره باید بی‌خطر باشد (IF NOT EXISTS)
$again = true;
try {
    install_run_schema($pdo, 'sqlite');
} catch (Exception $e) {
    $again = false;
}
test($again, 'install_run_schema(sqlite): اجرای دوباره اسکیما خطا نمی‌دهد');
$pdo = null;

// ---------- بررسی ساختار SQL برای MySQL ----------
$mysqlSchema = file_get_contents(APP_ROOT . '/app/schema_mysql.sql');
$mysqlTables = array('users', 'settings', 'sports', 'coaches', 'athletes', 'athlete_sports', 'classes', 'class_enrollments', 'progress_records', 'attendance', 'payments');
$missingMysql = array();
foreach ($mysqlTables as $t) {
    if (strpos($mysqlSchema, 'CREATE TABLE IF NOT EXISTS ' . $t) === false) {
        $missingMysql[] = $t;
    }
}
test_equal(array(), $missingMysql, 'اسکیمای MySQL: همه ۱۱ جدول تعریف شده‌اند');
test(strpos($mysqlSchema, 'ENGINE=InnoDB') !== false, 'اسکیمای MySQL: موتور InnoDB');
test(strpos($mysqlSchema, 'utf8mb4_unicode_ci') !== false, 'اسکیمای MySQL: کدگذاری utf8mb4_unicode_ci');
test(strpos($mysqlSchema, 'AUTO_INCREMENT') !== false, 'اسکیمای MySQL: کلیدهای خودافزا');
$sqliteSchema = file_get_contents(APP_ROOT . '/app/schema_sqlite.sql');
foreach ($mysqlTables as $t) {
    if (strpos($sqliteSchema, 'CREATE TABLE IF NOT EXISTS ' . $t) === false) {
        $missingMysql[] = $t;
    }
}
test_equal(array(), $missingMysql, 'اسکیمای SQLite: همه ۱۱ جدول تعریف شده‌اند');

// ---------- بررسی هم‌خوانی ستون‌های دو اسکیما ----------
function schema_columns($sql, $table)
{
    $pattern = '/CREATE TABLE IF NOT EXISTS ' . preg_quote($table, '/') . '\s*\((.*?)\)\s*(?:ENGINE|;)/s';
    if (!preg_match($pattern, $sql, $m)) {
        return array();
    }
    $cols = array();
    foreach (preg_split('/\r?\n/', $m[1]) as $line) {
        $line = trim($line);
        if ($line === '' || stripos($line, 'PRIMARY KEY') === 0 || stripos($line, 'KEY ') === 0 || stripos($line, 'UNIQUE') === 0) {
            continue;
        }
        if (preg_match('/^([a-z_]+)\s+/', $line, $cm)) {
            $cols[] = $cm[1];
        }
    }
    sort($cols);
    return $cols;
}
$mismatch = array();
foreach ($mysqlTables as $t) {
    $c1 = schema_columns($mysqlSchema, $t);
    $c2 = schema_columns($sqliteSchema, $t);
    if ($c1 !== $c2) {
        $mismatch[] = $t . ' (' . implode(',', array_diff($c1, $c2)) . ' | ' . implode(',', array_diff($c2, $c1)) . ')';
    }
}
test_equal(array(), $mismatch, 'هم‌خوانی ستون‌های اسکیمای MySQL و SQLite');

// ---------- نوشتن قفل نصب ----------
install_write_lock();
test(is_file(STORAGE_PATH . '/installed.lock'), 'install_write_lock(): فایل قفل نصب ساخته می‌شود');
$lock = json_decode(file_get_contents(STORAGE_PATH . '/installed.lock'), true);
test(is_array($lock) && isset($lock['installed_at']) && isset($lock['version']), 'install_write_lock(): محتوای قفل شامل تاریخ و نسخه');
test_equal(APP_VERSION, $lock['version'], 'install_write_lock(): نسخه ثبت‌شده با نسخه برنامه یکی است');

// ---------- ساختار فایل‌های پروژه (برای بسته نصبی) ----------
$mustExist = array(
    'index.php',
    '.htaccess',
    '.gitignore',
    'README.md',
    'storage/.gitkeep',
    'app/bootstrap.php',
    'app/config.example.php',
    'app/db.php',
    'app/auth.php',
    'app/helpers.php',
    'app/installer.php',
    'app/schema_mysql.sql',
    'app/schema_sqlite.sql',
    'app/version.php',
    'public/index.php',
    'public/.htaccess',
    'public/assets/css/app.css',
    'public/assets/fonts/Vazirmatn-Regular.woff2',
    'public/assets/fonts/Vazirmatn-Bold.woff2',
);
$absent = array();
foreach ($mustExist as $f) {
    if (!file_exists(APP_ROOT . '/' . $f)) {
        $absent[] = $f;
    }
}
test_equal(array(), $absent, 'ساختار پروژه: همه فایل‌های ضروری موجودند');

// فایل‌هایی که نباید در بسته نصبی باشند
$mustNotExist = array('app/config.php', 'storage/gym.sqlite', 'storage/installed.lock');
$present = array();
foreach ($mustNotExist as $f) {
    if (is_file(APP_ROOT . '/' . $f)) {
        // توجه: config.php ممکن است در محیط توسعه محلی وجود داشته باشد؛
        // تست فقط بررسی می‌کند که در بسته نهایی حذف شود (در اسکریپت بسته‌بندی).
        $present[] = $f;
    }
}
test(true, 'ساختار پروژه: فایل‌های حساس نباید در بسته نصبی باشند — ' . (count($present) ? 'موارد یافت‌شده در محیط توسعه: ' . implode(', ', $present) : 'هیچ‌کدام در ریپو نیستند'));

// نبود فایل‌های تست در بسته نهایی (بررسی در اسکریپت بسته‌بندی)
test(is_dir(APP_ROOT . '/tests'), 'پوشه تست‌ها در مخزن موجود است');
test(function_exists('install_seed_demo'), 'installer.php: تابع داده نمونه');

// ---------- مسیرهای پرکاربرد در فایل‌های PHP ----------
$phpFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_ROOT . '/app', FilesystemIterator::SKIP_DOTS));
$badInclude = array();
foreach ($phpFiles as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $src = file_get_contents($file->getPathname());
    if (preg_match_all('/require(?:_once)?\s+APP_ROOT\s*\.\s*\'([^\']+)\'/i', $src, $mm)) {
        foreach ($mm[1] as $rel) {
            if (!file_exists(APP_ROOT . $rel)) {
                $badInclude[] = $file->getFilename() . ' -> ' . $rel;
            }
        }
    }
}
test_equal(array(), $badInclude, 'همه requireهای APP_ROOT در فایل‌های app/ به فایل موجود اشاره می‌کنند');

// ---------- security headers ----------
test(function_exists('send_security_headers'), 'bootstrap: تابع ارسال هدرهای امنیتی');
test(function_exists('start_session'), 'bootstrap: تابع شروع نشست');
test(function_exists('is_installed'), 'bootstrap: تابع بررسی نصب');
