<?php
/**
 * ویزارد نصب سامانه مدیریت باشگاه
 * سازگار با هاست‌های اشتراکی سی‌پنل
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/helpers.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');

session_name('gyminstall');
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_start();
}

$configFile = APP_ROOT . '/config/config.php';
$uploadsDir = APP_ROOT . '/storage/uploads';
$installDone = $_SESSION['install_done'] ?? null;

// اگر فایل پیکربندی هست اما جداول ساخته نشده‌اند، اجازه ادامه نصب داده می‌شود
$tablesReady = false;
if (is_file($configFile)) {
    try {
        $existingConfig = require $configFile;
        if (is_array($existingConfig) && !empty($existingConfig['db'])) {
            DB::init($existingConfig['db']);
            $tablesReady = db_exists('users') && db_exists('settings');
        }
    } catch (Throwable $e) {
        $tablesReady = false;
    }
}
$locked = is_file($configFile) && $tablesReady && !$installDone;

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}

function install_csrf_field(): string
{
    return '<input type="hidden" name="_icsrf" value="' . htmlspecialchars((string) $_SESSION['install_csrf'], ENT_QUOTES, 'UTF-8') . '">';
}

/* ------------------------------ بررسی پیش‌نیازها ------------------------------ */
function requirements(): array
{
    $checks = [];
    $checks[] = [
        'name' => 'نسخه PHP (حداقل ۷.۴)',
        'ok' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'value' => PHP_VERSION,
    ];
    foreach (['pdo' => 'PDO', 'mbstring' => 'mbstring', 'json' => 'JSON', 'session' => 'Session'] as $ext => $label) {
        $checks[] = [
            'name' => 'افزونه ' . $label,
            'ok' => extension_loaded($ext),
            'value' => extension_loaded($ext) ? 'فعال' : 'غیرفعال',
        ];
    }
    $hasMysql = extension_loaded('pdo_mysql');
    $checks[] = [
        'name' => 'درایور MySQL (pdo_mysql)',
        'ok' => $hasMysql,
        'value' => $hasMysql ? 'فعال' : 'غیرفعال — SQLite قابل استفاده است',
        'warning' => !$hasMysql,
    ];
    $checks[] = [
        'name' => 'درایور SQLite (pdo_sqlite)',
        'ok' => extension_loaded('pdo_sqlite'),
        'value' => extension_loaded('pdo_sqlite') ? 'فعال' : 'غیرفعال',
        'warning' => true,
    ];
    $hasDriver = extension_loaded('pdo_mysql') || extension_loaded('pdo_sqlite');
    $checks[] = [
        'name' => 'حداقل یکی از درایورهای MySQL یا SQLite',
        'ok' => $hasDriver,
        'value' => $hasDriver ? 'موجود' : 'هیچ درایوری نصب نیست',
    ];
    $writable = [
        'config' => APP_ROOT . '/config',
        'storage' => APP_ROOT . '/storage',
        'storage/uploads' => APP_ROOT . '/storage/uploads',
    ];
    foreach ($writable as $label => $path) {
        if (!is_dir($path)) {
            @mkdir($path, 0775, true);
        }
        $ok = is_dir($path) && is_writable($path);
        $checks[] = [
            'name' => 'قابل نوشتن بودن ' . $label . '/',
            'ok' => $ok,
            'value' => $ok ? 'بله' : 'خیر — دسترسی ۷۵۵ یا ۷۷۵ بدهید',
        ];
    }
    $checks[] = [
        'name' => 'آپلود فایل (file_uploads)',
        'ok' => (bool) ini_get('file_uploads'),
        'value' => ini_get('upload_max_filesize') ?: '—',
        'warning' => true,
    ];
    return $checks;
}

function requirements_ok(array $checks): bool
{
    foreach ($checks as $check) {
        if (!$check['ok'] && empty($check['warning'])) {
            return false;
        }
    }
    return true;
}

/* ------------------------------ ساختار جداول ------------------------------ */
function create_tables(string $driver): void
{
    foreach (schema_statements($driver) as $sql) {
        DB::q($sql);
    }
}

function drop_tables(): void
{
    foreach (['payments', 'progress', 'attendance', 'enrollments', 'athlete_sports', 'athletes', 'classes', 'coaches', 'sports', 'users', 'settings'] as $table) {
        try {
            DB::q('DROP TABLE IF EXISTS `' . $table . '`');
        } catch (Throwable $e) {
            // نادیده گرفتن
        }
    }
}

/* ------------------------------ داده نمونه ------------------------------ */
function seed_settings(string $gymName, string $currency, string $timezone): void
{
    $rows = [
        'gym_name' => $gymName,
        'currency' => $currency,
        'timezone' => $timezone,
        'phone' => '',
        'address' => '',
        'email' => '',
        'website' => '',
        'logo' => '',
        'receipt_note' => 'از همکاری شما سپاسگزاریم',
    ];
    foreach ($rows as $key => $value) {
        db_insert('settings', ['k' => $key, 'v' => $value]);
    }
}

function seed_demo(): void
{
    $sports = [
        ['بدنسازی', '#0fa968', 'تمرینات قدرتی و تناسب اندام'],
        ['تکواندو', '#2563eb', 'هنرهای رزمی کره‌ای'],
        ['شنا', '#0891b2', 'آموزش شنا در استخر سرپوشیده'],
        ['والیبال', '#f59e0b', 'تمرینات تیمی و آمادگی'],
        ['یوگا', '#7c3aed', 'تمرینات انعطاف و تمرکز'],
        ['بوکس', '#e11d48', 'تمرینات رزمی و آمادگی'],
    ];
    $sportIds = [];
    foreach ($sports as $sport) {
        $sportIds[] = db_insert('sports', [
            'name' => $sport[0],
            'color' => $sport[1],
            'description' => $sport[2],
            'active' => 1,
            'created_at' => now_iso(),
        ]);
    }

    $coaches = [
        ['رضا', 'محمدی', '09121110001', 'مربی بدنسازی با ۱۲ سال سابقه', $sportIds[0], '2019-04-12'],
        ['سارا', 'کریمی', '09121110002', 'مربی یوگا و اصلاح حرکات', $sportIds[4], '2021-09-01'],
        ['امیر', 'حسینی', '09121110003', 'مربی تکواندو، کمربند مشکی دان ۴', $sportIds[1], '2020-01-20'],
        ['زهرا', 'رضایی', '09121110004', 'مربی شنا و نجات غریق', $sportIds[2], '2022-06-15'],
    ];
    $coachIds = [];
    foreach ($coaches as $c) {
        $coachIds[] = db_insert('coaches', [
            'first_name' => $c[0],
            'last_name' => $c[1],
            'phone' => $c[2],
            'bio' => $c[3],
            'sport_id' => $c[4],
            'hire_date' => $c[5],
            'active' => 1,
            'created_at' => now_iso(),
        ]);
    }

    $classes = [
        ['بدنسازی عمومی', $sportIds[0], $coachIds[0], 'سالن شماره ۱', '1,3,5', '17:00', '18:30', 25, 1200000, 'همه سطوح'],
        ['بدنسازی بانوان', $sportIds[0], $coachIds[0], 'سالن شماره ۲', '2,4', '09:00', '10:30', 20, 1300000, 'همه سطوح'],
        ['یوگا و پیلاتس', $sportIds[4], $coachIds[1], 'سالن آرامش', '1,3', '10:00', '11:15', 15, 1500000, 'مبتدی'],
        ['تکواندو نوجوانان', $sportIds[1], $coachIds[2], 'سالن رزمی', '2,4,6', '16:30', '18:00', 18, 1100000, 'مبتدی'],
        ['شنا مقدماتی', $sportIds[2], $coachIds[3], 'استخر', '5', '08:30', '10:00', 12, 1800000, 'مبتدی'],
        ['والیبال تیم بزرگسالان', $sportIds[3], $coachIds[0], 'سالن اصلی', '1,4', '19:00', '21:00', 16, 1000000, 'پیشرفته'],
    ];
    $classIds = [];
    foreach ($classes as $c) {
        $classIds[] = db_insert('classes', [
            'name' => $c[0],
            'sport_id' => $c[1],
            'coach_id' => $c[2],
            'room' => $c[3],
            'days' => $c[4],
            'start_time' => $c[5],
            'end_time' => $c[6],
            'capacity' => $c[7],
            'fee' => $c[8],
            'level' => $c[9],
            'start_date' => date('Y-m-d', strtotime('-2 months')),
            'end_date' => date('Y-m-d', strtotime('+4 months')),
            'active' => 1,
            'created_at' => now_iso(),
        ]);
    }

    $athletes = [
        ['علی', 'احمدی', 'male', '1388/03/12', '09121234501', '09011234501', 'مهدی احمدی', 178, 74, 'A+', [$sportIds[0], $sportIds[3]], '0012345671'],
        ['مریم', 'موسوی', 'female', '1375/11/02', '09121234502', '09011234502', 'حسن موسوی', 165, 58, 'B+', [$sportIds[4], $sportIds[0]], '0012345672'],
        ['سینا', 'نوری', 'male', '1385/07/21', '09121234503', '09011234503', 'بهرام نوری', 182, 80, 'O+', [$sportIds[1]], '0012345673'],
        ['نیلوفر', 'صادقی', 'female', '1392/01/15', '09121234504', '09011234504', 'فرهاد صادقی', 152, 42, 'AB+', [$sportIds[2]], '0012345674'],
        ['محمد', 'قاسمی', 'male', '1382/09/09', '09121234505', '09011234505', 'اکبر قاسمی', 175, 70, 'A-', [$sportIds[0], $sportIds[1]], '0012345675'],
        ['فاطمه', 'کاظمی', 'female', '1390/04/28', '09121234506', '09011234506', 'رضا کاظمی', 160, 50, 'B-', [$sportIds[4]], '0012345676'],
        ['پویا', 'رحیمی', 'male', '1394/12/05', '09121234507', '09011234507', 'سعید رحیمی', 140, 35, 'O-', [$sportIds[2]], '0012345677'],
        ['الهام', 'شریفی', 'female', '1387/06/18', '09121234508', '09011234508', 'جواد شریفی', 168, 61, 'AB-', [$sportIds[3], $sportIds[0]], '0012345678'],
    ];
    $athleteIds = [];
    $i = 0;
    foreach ($athletes as $a) {
        $i++;
        $birth = parse_date_input($a[3]);
        $id = db_insert('athletes', [
            'first_name' => $a[0],
            'last_name' => $a[1],
            'gender' => $a[2],
            'national_id' => $a[11],
            'birth_date' => $birth ?: null,
            'phone' => $a[4],
            'guardian_phone' => $a[5],
            'guardian_name' => $a[6],
            'height' => $a[7],
            'weight' => $a[8],
            'blood_type' => $a[9],
            'status' => $i === 8 ? 'trial' : 'active',
            'join_date' => date('Y-m-d', strtotime('-' . (90 - $i * 7) . ' days')),
            'created_at' => date('Y-m-d H:i:s', strtotime('-' . (90 - $i * 7) . ' days')),
        ]);
        $athleteIds[] = $id;
        foreach ($a[10] as $sportId) {
            db_insert('athlete_sports', [
                'athlete_id' => $id,
                'sport_id' => $sportId,
                'level' => ['مبتدی', 'متوسط', 'پیشرفته'][$i % 3],
                'started_at' => date('Y-m-d', strtotime('-' . (80 - $i * 5) . ' days')),
            ]);
        }
    }

    // ثبت‌نام‌ها
    $enrollments = [
        [0, 0], [0, 5], [1, 2], [1, 1], [2, 3], [3, 4], [4, 0], [4, 3], [5, 2], [6, 4], [7, 5], [7, 1],
    ];
    $enrollmentIds = [];
    foreach ($enrollments as $index => $pair) {
        $class = db_one('SELECT * FROM classes WHERE id = ?', [$classIds[$pair[1]]]);
        $fee = (float) $class['fee'];
        $paid = $index % 3 === 0 ? $fee : ($index % 3 === 1 ? $fee / 2 : 0);
        $enrollmentIds[] = [
            db_insert('enrollments', [
                'athlete_id' => $athleteIds[$pair[0]],
                'class_id' => $classIds[$pair[1]],
                'status' => 'active',
                'start_date' => date('Y-m-d', strtotime('-' . (60 - $index * 2) . ' days')),
                'end_date' => date('Y-m-d', strtotime('+' . (5 + $index * 3) . ' days')),
                'fee' => $fee,
                'discount' => 0,
                'paid' => $paid,
                'created_at' => date('Y-m-d H:i:s', strtotime('-' . (60 - $index * 2) . ' days')),
            ]),
            $paid,
            $index,
        ];
    }

    // پرداخت‌ها
    foreach ($enrollmentIds as $row) {
        if ($row[1] > 0) {
            db_insert('payments', [
                'athlete_id' => (int) db_val('SELECT athlete_id FROM enrollments WHERE id = ?', [$row[0]]),
                'enrollment_id' => $row[0],
                'amount' => $row[1],
                'method' => ['cash', 'card', 'pos'][$row[2] % 3],
                'ptype' => 'monthly',
                'paid_at' => date('Y-m-d', strtotime('-' . (10 + $row[2] * 2) . ' days')),
                'created_at' => now_iso(),
            ]);
        }
    }

    // حضور و غیاب ۴ جلسه اخیر هر کلاس
    foreach ($classIds as $ci => $classId) {
        $roster = db_all('SELECT athlete_id FROM enrollments WHERE class_id = ? AND status = ?', [$classId, 'active']);
        for ($session = 1; $session <= 3; $session++) {
            $date = date('Y-m-d', strtotime('-' . ($session * 7 + $ci % 3) . ' days'));
            foreach ($roster as $ri => $r) {
                $statuses = ['present', 'present', 'present', 'late', 'absent', 'present', 'excused'];
                db_insert('attendance', [
                    'class_id' => $classId,
                    'athlete_id' => (int) $r['athlete_id'],
                    'session_date' => $date,
                    'status' => $statuses[($ri + $session + $ci) % count($statuses)],
                    'created_at' => now_iso(),
                ]);
            }
        }
    }

    // رکوردهای پیشرفت
    foreach ($athleteIds as $index => $athleteId) {
        $baseWeight = (float) (db_val('SELECT weight FROM athletes WHERE id = ?', [$athleteId]) ?: 60);
        $firstSport = db_val('SELECT sport_id FROM athlete_sports WHERE athlete_id = ? LIMIT 1', [$athleteId]);
        for ($m = 3; $m >= 0; $m--) {
            db_insert('progress', [
                'athlete_id' => $athleteId,
                'sport_id' => $firstSport ?: null,
                'coach_id' => $coachIds[$index % count($coachIds)],
                'pdate' => date('Y-m-d', strtotime('-' . ($m * 21) . ' days')),
                'weight' => round($baseWeight - 2 + (3 - $m) * 1.1, 1),
                'body_fat' => round(24 - (3 - $m) * 1.2, 1),
                'height' => 150 + ($index * 3),
                'endurance' => 45 + (3 - $m) * 6,
                'strength' => 40 + (3 - $m) * 7,
                'flexibility' => 50 + (3 - $m) * 4,
                'score' => 50 + (3 - $m) * 8,
                'notes' => $m === 0 ? 'پیشرفت محسوس در تمرینات، ادامه روند فعلی' : null,
                'created_at' => now_iso(),
            ]);
        }
    }
}

function make_config(array $config): string
{
    $lines = [];
    $lines[] = '<?php';
    $lines[] = '/**';
    $lines[] = ' * فایل پیکربندی سامانه مدیریت باشگاه';
    $lines[] = ' * این فایل به‌صورت خودکار توسط ویزارد نصب ایجاد شده است.';
    $lines[] = ' */';
    $lines[] = 'return [';
    $lines[] = "    'timezone' => " . var_export($config['timezone'], true) . ',';
    $lines[] = "    'debug' => false,";
    $lines[] = "    'db' => [";
    foreach ($config['db'] as $key => $value) {
        $lines[] = '        ' . var_export($key, true) . ' => ' . var_export($value, true) . ',';
    }
    $lines[] = '    ],';
    $lines[] = '];';
    $lines[] = '';
    return implode("\n", $lines);
}

function rrmdir(string $dir): bool
{
    if (!is_dir($dir)) {
        return false;
    }
    foreach (scandir($dir) as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        is_dir($path) ? rrmdir($path) : @unlink($path);
    }
    return @rmdir($dir);
}

/* ------------------------------ پردازش درخواست ------------------------------ */
$errors = [];
$state = $_SESSION['install_state'] ?? ['db' => [], 'gym' => [], 'admin' => []];
$step = max(1, min(4, (int) ($_GET['step'] ?? 1)));

if (is_file($configFile) && !$installDone) {
    $step = 0;
}

if (is_post() && (!$locked || (string) ($_POST['do'] ?? '') === 'remove_installer')) {
    $do = (string) ($_POST['do'] ?? '');
    $csrfOk = hash_equals((string) ($_SESSION['install_csrf'] ?? ''), (string) ($_POST['_icsrf'] ?? ''));

    if (!$csrfOk) {
        $errors[] = 'اعتبارسنجی فرم نصب انجام نشد. صفحه را دوباره بارگذاری کنید.';
        $do = '';
    }

    if ($do === 'db') {
        $driver = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
        $dbConfig = [
            'driver' => $driver,
            'host' => trim((string) ($_POST['host'] ?? 'localhost')),
            'port' => (int) ($_POST['port'] ?? 3306),
            'database' => trim((string) ($_POST['database'] ?? '')),
            'username' => trim((string) ($_POST['username'] ?? '')),
            'password' => (string) ($_POST['password'] ?? ''),
        ];

        if ($driver === 'sqlite') {
            $dbConfig['path'] = APP_ROOT . '/storage/database.sqlite';
            try {
                DB::init($dbConfig);
                DB::q('CREATE TABLE IF NOT EXISTS _test (id INTEGER PRIMARY KEY)');
                DB::q('DROP TABLE IF EXISTS _test');
                $_SESSION['install_state']['db'] = $dbConfig;
                $_SESSION['install_state']['gym'] = $_SESSION['install_state']['gym'] ?? [];
                $_SESSION['install_state']['admin'] = $_SESSION['install_state']['admin'] ?? [];
                redirect_install(3);
            } catch (Throwable $e) {
                $errors[] = 'اتصال به SQLite ناموفق بود: ' . $e->getMessage();
            }
        } else {
            if ($dbConfig['database'] === '') {
                $errors[] = 'نام پایگاه داده را وارد کنید.';
            }
            if ($dbConfig['username'] === '') {
                $errors[] = 'نام کاربری پایگاه داده را وارد کنید.';
            }
            if (!$errors) {
                try {
                    $serverDsn = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbConfig['host'], $dbConfig['port']);
                    $pdo = new PDO($serverDsn, $dbConfig['username'], $dbConfig['password'], [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    ]);
                    try {
                        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $dbConfig['database']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    } catch (Throwable $e) {
                        // ممکن است کاربر اجازه ساخت نداشته باشد؛ بررسی وجود دیتابیس ادامه می‌یابد
                    }
                    DB::init($dbConfig);
                    DB::q('SELECT 1');
                    $_SESSION['install_state']['db'] = $dbConfig;
                    $_SESSION['install_state']['gym'] = $_SESSION['install_state']['gym'] ?? [];
                    $_SESSION['install_state']['admin'] = $_SESSION['install_state']['admin'] ?? [];
                    redirect_install(3);
                } catch (Throwable $e) {
                    $errors[] = 'اتصال به MySQL ناموفق بود: ' . $e->getMessage() . ' — اطلاعات را بررسی کنید یا از هاست خود دیتابیس بسازید.';
                }
            }
        }
        $state = $_SESSION['install_state'];
        $step = 2;
    }

    if ($do === 'info') {
        $gymName = trim((string) ($_POST['gym_name'] ?? ''));
        $currency = trim((string) ($_POST['currency'] ?? 'تومان')) ?: 'تومان';
        $timezone = (string) ($_POST['timezone'] ?? 'Asia/Tehran');
        $adminName = trim((string) ($_POST['admin_name'] ?? ''));
        $adminUser = trim((string) ($_POST['admin_username'] ?? ''));
        $adminPass = (string) ($_POST['admin_password'] ?? '');
        $adminPass2 = (string) ($_POST['admin_password2'] ?? '');
        $demo = !empty($_POST['demo']);
        $reset = !empty($_POST['reset']);

        if ($gymName === '') {
            $errors[] = 'نام باشگاه را وارد کنید.';
        }
        if ($adminName === '') {
            $errors[] = 'نام مدیر سامانه را وارد کنید.';
        }
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,40}$/', $adminUser)) {
            $errors[] = 'نام کاربری مدیر باید ۳ تا ۴۰ کاراکتر انگلیسی باشد.';
        }
        if (mb_strlen($adminPass) < 6) {
            $errors[] = 'رمز عبور مدیر باید حداقل ۶ کاراکتر باشد.';
        } elseif ($adminPass !== $adminPass2) {
            $errors[] = 'تکرار رمز عبور مطابقت ندارد.';
        }
        if (!$errors) {
            $_SESSION['install_state']['gym'] = [
                'gym_name' => $gymName,
                'currency' => $currency,
                'timezone' => $timezone,
                'demo' => $demo,
                'reset' => $reset,
            ];
            $_SESSION['install_state']['admin'] = [
                'name' => $adminName,
                'username' => $adminUser,
                'password' => $adminPass,
            ];
            $step = 4;

            $dbConfig = $_SESSION['install_state']['db'];
            try {
                DB::init($dbConfig);
                if ($reset) {
                    drop_tables();
                }
                create_tables($dbConfig['driver'] ?? 'mysql');

                db_delete('settings', '1 = 1');
                seed_settings($gymName, $currency, $timezone);
                db_delete('users', '1 = 1');
                db_insert('users', [
                    'name' => $adminName,
                    'username' => $adminUser,
                    'password' => password_hash($adminPass, PASSWORD_DEFAULT),
                    'role' => 'admin',
                    'active' => 1,
                    'created_at' => now_iso(),
                ]);

                if ($demo) {
                    // فقط اگر داده‌ای وجود ندارد، داده نمونه اضافه شود
                    if ((int) db_val('SELECT COUNT(*) FROM sports') === 0) {
                        seed_demo();
                    }
                }

                if (!is_dir(APP_ROOT . '/config')) {
                    @mkdir(APP_ROOT . '/config', 0775, true);
                }
                $configContent = make_config(['timezone' => $timezone, 'db' => $dbConfig]);
                $configTmp = $configFile . '.tmp';
                if (@file_put_contents($configTmp, $configContent) === false) {
                    throw new RuntimeException('نوشتن فایل config/config.php ممکن نشد. دسترسی پوشه config را بررسی کنید.');
                }
                if (!@rename($configTmp, $configFile)) {
                    @unlink($configTmp);
                    throw new RuntimeException('جایگزینی فایل config/config.php ممکن نشد. دسترسی پوشه config را بررسی کنید.');
                }
                @chmod($configFile, 0644);

                $_SESSION['install_done'] = [
                    'gym_name' => $gymName,
                    'username' => $adminUser,
                    'driver' => $dbConfig['driver'],
                    'demo' => $demo,
                    'date' => now_iso(),
                ];
                unset($_SESSION['install_state']);
                $installDone = $_SESSION['install_done'];
            } catch (Throwable $e) {
                $errors[] = 'نصب با خطا مواجه شد: ' . $e->getMessage();
                $step = 3;
            }
        } else {
            $step = 3;
        }
    }

    if ($do === 'remove_installer') {
        $removed = rrmdir(APP_ROOT . '/install');
        echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><title>حذف پوشه نصب</title>'
            . '<link rel="stylesheet" href="../assets/css/app.css"></head><body class="install-body"><div class="install-wrap">'
            . '<div class="install-card"><div class="install-card-body"><div class="success-hero">'
            . '<span class="success-icon">' . icon('check') . '</span><h2>' . ($removed ? 'پوشه نصب حذف شد' : 'حذف خودکار ممکن نشد') . '</h2>'
            . '<p>' . ($removed ? 'برای امنیت بیشتر، پوشه install به‌طور کامل حذف شد.' : 'لطفاً پوشه install را از کنترل پنل هاست (File Manager) حذف کنید.') . '</p>'
            . '<div class="btn-row mt-3" style="justify-content:center"><a class="btn btn-primary btn-lg" href="../login.php">ورود به سامانه</a></div>'
            . '</div></div></div></div></body></html>';
        exit;
    }
}

function redirect_install(int $step): void
{
    header('Location: index.php?step=' . $step);
    exit;
}

/* ------------------------------ نمایش ------------------------------ */
$checks = requirements();
$checksOk = requirements_ok($checks);
$state = $_SESSION['install_state'] ?? ['db' => [], 'gym' => [], 'admin' => []];
$dbState = $state['db'] ?? [];
$gymState = $state['gym'] ?? [];
$adminState = $state['admin'] ?? [];

$posted = is_post() ? (string) ($_POST['do'] ?? '') : '';
if ($installDone) {
    $currentStep = 4;
} elseif ($posted === 'info') {
    $currentStep = 3;
} elseif ($posted === 'db') {
    $currentStep = 2;
} else {
    $currentStep = (int) ($_GET['step'] ?? 1);
    if ($currentStep < 1 || $currentStep > 4) {
        $currentStep = 1;
    }
    if ($currentStep >= 3 && !$dbState) {
        $currentStep = 2;
    }
}
$stepLabels = [1 => 'پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'اطلاعات باشگاه', 4 => 'پایان نصب'];
$alreadyInstalled = $locked;
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب سامانه مدیریت باشگاه</title>
    <link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body class="install-body">
<div class="install-wrap">
    <header class="install-head">
        <span class="brand-logo"><?= icon('sports') ?></span>
        <div>
            <h1>نصب سامانه مدیریت باشگاه</h1>
            <p>در چهار گام ساده سامانه را روی هاست خود راه‌اندازی کنید.</p>
        </div>
    </header>

    <?php if ($alreadyInstalled): ?>
        <div class="install-card">
            <div class="install-card-body">
                <div class="success-hero">
                    <span class="success-icon" style="background:var(--amber-soft);color:#b45309"><?= icon('shield') ?></span>
                    <h2>سامانه قبلاً نصب شده است</h2>
                    <p>فایل <span class="kbd">config/config.php</span> وجود دارد، بنابراین ویزارد نصب غیرفعال است.</p>
                </div>
                <div class="install-summary">
                    <div class="item"><span>برای ورود</span><strong><a href="../login.php">صفحه ورود به سامانه</a></strong></div>
                    <div class="item"><span>برای نصب مجدد</span><strong>فایل config/config.php را حذف کنید</strong></div>
                    <div class="item"><span>امنیت</span><strong>پوشه install را حذف کنید</strong></div>
                </div>
                <div class="btn-row" style="justify-content:center">
                    <a class="btn btn-primary btn-lg" href="../login.php">ورود به سامانه</a>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="install-steps">
            <?php foreach ($stepLabels as $num => $label): ?>
                <div class="install-step <?= $currentStep === $num ? 'active' : ($currentStep > $num ? 'done' : '') ?>">
                    <span class="num"><?= $currentStep > $num ? '✓' : fa_digits($num) ?></span>
                    <span><?= e($label) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($errors): ?>
            <div class="flash flash-error mb-2">
                <?= icon('alert') ?>
                <div>
                    <?php foreach ($errors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($installDone): ?>
            <div class="install-card">
                <div class="install-card-body">
                    <div class="success-hero">
                        <span class="success-icon"><?= icon('check') ?></span>
                        <h2>نصب با موفقیت انجام شد!</h2>
                        <p>سامانه مدیریت «<?= e($installDone['gym_name']) ?>» آماده استفاده است.</p>
                    </div>
                    <div class="install-summary">
                        <div class="item"><span>نام کاربری مدیر</span><strong dir="ltr"><?= e($installDone['username']) ?></strong></div>
                        <div class="item"><span>پایگاه داده</span><strong><?= $installDone['driver'] === 'sqlite' ? 'SQLite' : 'MySQL / MariaDB' ?></strong></div>
                        <div class="item"><span>تاریخ نصب</span><strong><?= e(jdate_long($installDone['date'], true)) ?></strong></div>
                        <div class="item"><span>داده نمونه</span><strong><?= $installDone['demo'] ? 'افزوده شد' : 'افزوده نشد' ?></strong></div>
                    </div>

                    <div class="note note-warning">
                        <?= icon('alert') ?>
                        <div>
                            <strong>مهم:</strong> اکنون پوشه <span class="kbd">install/</span> را حذف کنید تا امکان نصب مجدد توسط دیگران از بین برود.
                        </div>
                    </div>

                    <div class="btn-row mt-3" style="justify-content:space-between">
                        <a class="btn btn-primary btn-lg" href="../login.php"><?= icon('logout') ?> ورود به سامانه</a>
                        <form method="post" data-confirm="پوشه install به‌طور کامل حذف شود؟">
                            <?= install_csrf_field() ?>
                            <input type="hidden" name="do" value="remove_installer">
                            <button class="btn btn-danger" type="submit"><?= icon('trash') ?> حذف پوشه نصب</button>
                        </form>
                    </div>
                </div>
            </div>

        <?php elseif ($currentStep === 2): ?>
            <form class="install-card" method="post">
                <?= install_csrf_field() ?>
                <input type="hidden" name="do" value="db">
                <div class="install-card-head">
                    <h2>اتصال به پایگاه داده</h2>
                    <p>اطلاعات دیتابیس خود را از بخش MySQL Databases در سی‌پنل بردارید.</p>
                </div>
                <div class="install-card-body">
                    <div class="radio-cards mb-3">
                        <label class="radio-card">
                            <input type="radio" name="driver" value="mysql"<?= ($dbState['driver'] ?? 'mysql') === 'mysql' ? ' checked' : '' ?>>
                            <span>
                                <strong>MySQL / MariaDB</strong>
                                <small>پیشنهاد برای هاست سی‌پنل — دیتابیس و کاربر را از cPanel بسازید.</small>
                            </span>
                        </label>
                        <label class="radio-card">
                            <input type="radio" name="driver" value="sqlite"<?= ($dbState['driver'] ?? '') === 'sqlite' ? ' checked' : '' ?>>
                            <span>
                                <strong>SQLite</strong>
                                <small>بدون نیاز به ساخت دیتابیس؛ مناسب تست و باشگاه‌های کوچک.</small>
                            </span>
                        </label>
                    </div>

                    <div class="form-grid">
                        <label class="field">
                            <span class="field-label">هاست پایگاه داده</span>
                            <input type="text" name="host" value="<?= e($dbState['host'] ?? 'localhost') ?>" dir="ltr" style="text-align:left">
                            <span class="field-hint">در بیشتر هاست‌های سی‌پنل: localhost</span>
                        </label>
                        <label class="field">
                            <span class="field-label">پورت</span>
                            <input type="number" name="port" value="<?= e($dbState['port'] ?? 3306) ?>" dir="ltr" style="text-align:left">
                        </label>
                        <label class="field">
                            <span class="field-label">نام پایگاه داده</span>
                            <input type="text" name="database" value="<?= e($dbState['database'] ?? '') ?>" dir="ltr" style="text-align:left" placeholder="cpaneluser_gym">
                        </label>
                        <label class="field">
                            <span class="field-label">نام کاربری</span>
                            <input type="text" name="username" value="<?= e($dbState['username'] ?? '') ?>" dir="ltr" style="text-align:left" placeholder="cpaneluser_gymuser">
                        </label>
                        <label class="field span-2">
                            <span class="field-label">رمز عبور</span>
                            <input type="password" name="password" value="" dir="ltr" style="text-align:left" autocomplete="new-password">
                            <span class="field-hint">اگر دیتابیس وجود نداشته باشد، سامانه تلاش می‌کند آن را بسازد.</span>
                        </label>
                    </div>

                    <div class="note mt-3">
                        <?= icon('info') ?>
                        <span>اگر SQLite را انتخاب کنید، فایل دیتابیس در مسیر <span class="kbd">storage/database.sqlite</span> ساخته می‌شود.</span>
                    </div>
                </div>
                <div class="install-card-foot">
                    <a class="btn btn-outline" href="index.php?step=1">مرحله قبل</a>
                    <button class="btn btn-primary" type="submit"><?= icon('database') ?> بررسی اتصال و ادامه</button>
                </div>
            </form>

        <?php elseif ($currentStep === 3): ?>
            <form class="install-card" method="post">
                <?= install_csrf_field() ?>
                <input type="hidden" name="do" value="info">
                <div class="install-card-head">
                    <h2>اطلاعات باشگاه و حساب مدیر</h2>
                    <p>این اطلاعات در سامانه و فاکتورها نمایش داده می‌شود.</p>
                </div>
                <div class="install-card-body">
                    <div class="form-grid">
                        <label class="field">
                            <span class="field-label">نام باشگاه <span class="req">*</span></span>
                            <input type="text" name="gym_name" value="<?= e($gymState['gym_name'] ?? '') ?>" required placeholder="مثلاً باشگاه ورزشی ستارگان">
                        </label>
                        <label class="field">
                            <span class="field-label">واحد پول</span>
                            <input type="text" name="currency" value="<?= e($gymState['currency'] ?? 'تومان') ?>" maxlength="20">
                        </label>
                        <label class="field">
                            <span class="field-label">منطقه زمانی</span>
                            <select name="timezone">
                                <?php foreach (['Asia/Tehran' => 'تهران', 'Asia/Kabul' => 'کابل', 'Asia/Baghdad' => 'بغداد', 'Asia/Dubai' => 'دبی', 'UTC' => 'UTC'] as $tz => $label): ?>
                                    <option value="<?= e($tz) ?>"<?= ($gymState['timezone'] ?? 'Asia/Tehran') === $tz ? ' selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>

                    <div class="divider"></div>
                    <div class="form-section-title"><?= icon('shield') ?> حساب مدیر سامانه</div>
                    <div class="form-grid">
                        <label class="field">
                            <span class="field-label">نام و نام خانوادگی <span class="req">*</span></span>
                            <input type="text" name="admin_name" value="<?= e($adminState['name'] ?? '') ?>" required>
                        </label>
                        <label class="field">
                            <span class="field-label">نام کاربری <span class="req">*</span></span>
                            <input type="text" name="admin_username" value="<?= e($adminState['username'] ?? 'admin') ?>" required dir="ltr" style="text-align:left" pattern="[a-zA-Z0-9_.\-]{3,40}">
                            <span class="field-hint">برای ورود، حروف انگلیسی و عدد</span>
                        </label>
                        <label class="field">
                            <span class="field-label">رمز عبور <span class="req">*</span></span>
                            <input type="password" name="admin_password" required autocomplete="new-password">
                        </label>
                        <label class="field">
                            <span class="field-label">تکرار رمز عبور <span class="req">*</span></span>
                            <input type="password" name="admin_password2" required autocomplete="new-password">
                        </label>
                    </div>

                    <div class="divider"></div>
                    <div class="stack">
                        <label class="check">
                            <input type="checkbox" name="demo" value="1"<?= !empty($gymState['demo']) || !isset($gymState['demo']) ? ' checked' : '' ?>>
                            افزودن داده‌های نمونه (رشته‌ها، مربیان، کلاس‌ها و ورزشکاران آزمایشی)
                        </label>
                        <label class="check">
                            <input type="checkbox" name="reset" value="1"<?= !empty($gymState['reset']) ? ' checked' : '' ?>>
                            پاک کردن جداول قبلی در صورت وجود (نصب تمیز)
                        </label>
                    </div>
                </div>
                <div class="install-card-foot">
                    <a class="btn btn-outline" href="index.php?step=2">مرحله قبل</a>
                    <button class="btn btn-primary btn-lg" type="submit"><?= icon('sparkle') ?> نصب سامانه</button>
                </div>
            </form>

        <?php else: ?>
            <div class="install-card">
                <div class="install-card-head">
                    <h2>بررسی پیش‌نیازهای سرور</h2>
                    <p>پیش از نصب، از آماده بودن هاست مطمئن شوید.</p>
                </div>
                <div class="install-card-body">
                    <div class="req-list">
                        <?php foreach ($checks as $check): ?>
                            <div class="req-item <?= $check['ok'] ? 'ok' : (empty($check['warning']) ? 'bad' : '') ?>">
                                <?= $check['ok'] ? icon('check') : icon(empty($check['warning']) ? 'close' : 'alert') ?>
                                <span class="req-name"><?= e($check['name']) ?></span>
                                <span class="req-value"><?= e(fa_digits($check['value'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if (!$checksOk): ?>
                        <div class="note note-danger mt-3">
                            <?= icon('alert') ?>
                            <span>برای ادامه، موارد قرمز رنگ را برطرف کنید. در هاست سی‌پنل می‌توانید نسخه PHP را از بخش MultiPHP Manager و دسترسی فایل‌ها را از File Manager (تنظیم Permission روی ۷۵۵ یا ۷۷۵) اصلاح کنید.</span>
                        </div>
                    <?php else: ?>
                        <div class="note mt-3">
                            <?= icon('check') ?>
                            <span>همه پیش‌نیازهای ضروری برقرار است؛ می‌توانید نصب را ادامه دهید.</span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="install-card-foot">
                    <span class="small muted">PHP <?= e(fa_digits(PHP_VERSION)) ?> · <?= e(PHP_OS) ?></span>
                    <a class="btn btn-primary btn-lg<?= $checksOk ? '' : ' disabled' ?>" href="index.php?step=2">ادامه نصب <?= icon('arrow-left') ?></a>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <p class="small muted text-center mt-3">سامانه مدیریت باشگاه — نسخه <?= e(fa_digits(APP_VERSION)) ?></p>
</div>
<script src="../assets/js/app.js"></script>
</body>
</html>
