<?php
/**
 * عملیات نصب: بررسی پیش‌نیازها، ساخت جداول، کاربر مدیر و داده‌های نمونه
 */

function install_requirements()
{
    $checks = array();

    $checks[] = array(
        'label' => 'نسخه PHP (حداقل 7.4)',
        'ok' => version_compare(PHP_VERSION, '7.4.0', '>='),
        'detail' => 'نسخه فعلی: ' . PHP_VERSION,
    );

    $checks[] = array(
        'label' => 'افزونه PDO',
        'ok' => extension_loaded('pdo'),
        'detail' => extension_loaded('pdo') ? 'فعال' : 'غیرفعال',
    );

    $drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : array();
    $hasMysql = in_array('mysql', $drivers, true);
    $hasSqlite = in_array('sqlite', $drivers, true);
    $checks[] = array(
        'label' => 'درایور MySQL (pdo_mysql)',
        'ok' => $hasMysql,
        'detail' => $hasMysql ? 'فعال' : 'غیرفعال — در صورت غیرفعال بودن، از SQLite استفاده می‌شود',
        'optional' => true,
    );
    $checks[] = array(
        'label' => 'درایور SQLite (pdo_sqlite)',
        'ok' => $hasSqlite,
        'detail' => $hasSqlite ? 'فعال' : 'غیرفعال',
        'optional' => true,
    );

    $checks[] = array(
        'label' => 'افزونه mbstring',
        'ok' => extension_loaded('mbstring'),
        'detail' => extension_loaded('mbstring') ? 'فعال' : 'غیرفعال (پیشنهادی)',
        'optional' => true,
    );

    $checks[] = array(
        'label' => 'افزونه json',
        'ok' => extension_loaded('json'),
        'detail' => extension_loaded('json') ? 'فعال' : 'غیرفعال',
    );

    $appDir = APP_ROOT . '/app';
    $writeApp = is_writable($appDir);
    $checks[] = array(
        'label' => 'قابلیت نوشتن در پوشه app (برای فایل config.php)',
        'ok' => $writeApp,
        'detail' => $writeApp ? 'قابل نوشتن' : 'قابل نوشتن نیست — دسترسی 755 یا 775 بدهید',
    );

    $storage = (defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage');
    if (!is_dir($storage)) {
        @mkdir($storage, 0755, true);
    }
    $writeStorage = is_dir($storage) && is_writable($storage);
    $checks[] = array(
        'label' => 'قابلیت نوشتن در پوشه storage',
        'ok' => $writeStorage,
        'detail' => $writeStorage ? 'قابل نوشتن' : 'قابل نوشتن نیست — دسترسی 755 یا 775 بدهید',
    );

    $checks[] = array(
        'label' => 'پشتیبانی از یکی از پایگاه‌های داده (MySQL یا SQLite)',
        'ok' => $hasMysql || $hasSqlite,
        'detail' => $hasMysql || $hasSqlite ? 'موجود' : 'هیچ درایوری فعال نیست',
    );

    return $checks;
}

function requirements_ok(array $checks)
{
    foreach ($checks as $c) {
        if (empty($c['ok']) && empty($c['optional'])) {
            return false;
        }
    }
    return true;
}

/** ساخت جداول با استفاده از فایل SQL */
function install_run_schema(PDO $pdo, $driver)
{
    $file = APP_ROOT . '/app/schema_' . ($driver === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new Exception('فایل اسکیمای پایگاه داده یافت نشد.');
    }
    // حذف توضیحات خطی
    $lines = preg_split('/\r?\n/', $sql);
    $buffer = '';
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        $buffer .= $line . "\n";
        if (substr($trimmed, -1) === ';') {
            $stmt = trim($buffer);
            $buffer = '';
            if ($stmt !== '' && $stmt !== ';') {
                $pdo->exec($stmt);
            }
        }
    }
    if (trim($buffer) !== '') {
        $pdo->exec($buffer);
    }
}

/** ذخیره فایل پیکربندی */
function install_write_config(array $config)
{
    $file = (defined('CONFIG_PATH') ? CONFIG_PATH : APP_ROOT . '/app/config.php');
    $lines = array();
    $lines[] = '<?php';
    $lines[] = '/**';
    $lines[] = ' * پیکربندی اتصال به پایگاه داده';
    $lines[] = ' * این فایل توسط ویزارد نصب ساخته شده است.';
    $lines[] = ' */';
    $lines[] = '';
    $lines[] = 'return array(';
    $lines[] = "    'driver'   => " . var_export($config['driver'], true) . ',';
    $lines[] = "    'host'     => " . var_export($config['host'], true) . ',';
    $lines[] = "    'port'     => " . (int) $config['port'] . ',';
    $lines[] = "    'database' => " . var_export($config['database'], true) . ',';
    $lines[] = "    'username' => " . var_export($config['username'], true) . ',';
    $lines[] = "    'password' => " . var_export($config['password'], true) . ',';
    $lines[] = "    'charset'  => 'utf8mb4',";
    $lines[] = "    'sqlite_path' => " . var_export($config['sqlite_path'], true) . ',';
    $lines[] = "    'table_prefix' => '',";
    $lines[] = ');';
    $lines[] = '';
    $content = implode("\n", $lines);
    if (@file_put_contents($file, $content) === false) {
        throw new Exception('نوشتن فایل app/config.php ممکن نشد. دسترسی پوشه app را بررسی کنید.');
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($file, true);
    }
    // تلاش برای محدود کردن دسترسی فایل
    @chmod($file, 0644);
}

/** نوشتن قفل نصب */
function install_write_lock()
{
    $storage = (defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage');
    $file = $storage . '/installed.lock';
    if (!is_dir($storage)) {
        @mkdir($storage, 0755, true);
    }
    $data = array('installed_at' => date('c'), 'version' => APP_VERSION);
    @file_put_contents($file, json_encode($data));
}

/** داده‌های نمونه */
function install_seed_demo(PDO $pdo, $driver, $adminId)
{
    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');

    $sports = array(
        array('بدنسازی', 'تمرینات قدرتی و آمادگی جسمانی با دستگاه و وزنه آزاد'),
        array('فیتنس هوازی', 'کلاس‌های هوازی، ایروبیک و چربی‌سوزی'),
        array('یوگا', 'تمرینات کشش، تعادل و آرامش ذهن و بدن'),
        array('کراس‌فیت', 'تمرینات ترکیبی با شدت بالا'),
        array('شنا', 'آموزش و تمرین شنا در استخر باشگاه'),
        array('رزمی', 'آموزش هنرهای رزمی و دفاع شخصی'),
    );
    foreach ($sports as $s) {
        $st = $pdo->prepare('INSERT INTO sports (name, description, is_active, created_at) VALUES (?, ?, 1, ?)');
        $st->execute(array($s[0], $s[1], $now));
    }

    $coaches = array(
        array('رضا', 'کریمی', '09121110001', 'بدنسازی و آمادگی جسمانی'),
        array('مریم', 'احمدی', '09121110002', 'یوگا و فیتنس هوازی'),
        array('حسین', 'موسوی', '09121110003', 'کراس‌فیت و رزمی'),
    );
    foreach ($coaches as $c) {
        $st = $pdo->prepare('INSERT INTO coaches (first_name, last_name, phone, specialty, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)');
        $st->execute(array($c[0], $c[1], $c[2], $c[3], $now));
    }

    $athletes = array(
        array('علی', 'رضایی', 'male', '1995-04-12', '09130000001', 'intermediate'),
        array('سارا', 'محمدی', 'female', '1998-09-23', '09130000002', 'beginner'),
        array('امیر', 'حسینی', 'male', '1990-01-05', '09130000003', 'advanced'),
        array('نگار', 'کاظمی', 'female', '2000-06-17', '09130000004', 'beginner'),
        array('محمد', 'جعفری', 'male', '1988-11-30', '09130000005', 'intermediate'),
        array('زهرا', 'نوری', 'female', '1993-03-08', '09130000006', 'beginner'),
    );
    foreach ($athletes as $a) {
        $st = $pdo->prepare('INSERT INTO athletes (first_name, last_name, gender, birth_date, phone, level, status, joined_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute(array($a[0], $a[1], $a[2], $a[3], $a[4], $a[5], 'active', $today, $now));
    }

    // ثبت ورزش‌ها برای ورزشکاران
    $pairs = array(array(1, 1), array(1, 4), array(2, 2), array(2, 3), array(3, 1), array(3, 4), array(4, 3), array(5, 5), array(6, 2));
    foreach ($pairs as $p) {
        $st = $pdo->prepare('INSERT INTO athlete_sports (athlete_id, sport_id, level, registered_at) VALUES (?, ?, ?, ?)');
        $st->execute(array($p[0], $p[1], 'beginner', $today));
    }

    // کلاس‌ها: [عنوان, ورزش, مربی, ظرفیت, روزها, شروع, پایان, اتاق, سطح, شهریه]
    $classes = array(
        array('بدنسازی صبحگاهی', 1, 1, 20, '0,2,4', '07:00', '08:30', 'سالن وزنه', 'beginner', 1500000),
        array('بدنسازی پیشرفته', 1, 1, 12, '1,3', '18:00', '19:30', 'سالن وزنه', 'advanced', 2000000),
        array('یوگا بانوان', 3, 2, 15, '0,3', '09:00', '10:15', 'سالن آرامش', 'beginner', 1200000),
        array('فیتنس هوازی', 2, 2, 25, '1,4', '17:00', '18:00', 'سالن اصلی', 'intermediate', 1300000),
        array('کراس‌فیت', 4, 3, 16, '2,5', '19:00', '20:15', 'سالن کراس‌فیت', 'intermediate', 1800000),
        array('رزمی مبتدی', 6, 3, 18, '1,3,5', '16:00', '17:30', 'سالن رزمی', 'beginner', 1400000),
    );
    foreach ($classes as $c) {
        $st = $pdo->prepare('INSERT INTO classes (title, sport_id, coach_id, capacity, days_of_week, start_time, end_time, room, level, fee, start_date, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute(array($c[0], $c[1], $c[2], $c[3], $c[4], $c[5], $c[6], $c[7], $c[8], $c[9], $today, 'active', $now));
    }

    // ثبت‌نام در کلاس‌ها
    $enrolls = array(array(1, 1), array(1, 2), array(2, 3), array(2, 4), array(3, 1), array(3, 5), array(4, 3), array(4, 4), array(5, 2), array(5, 6), array(6, 3), array(6, 4));
    foreach ($enrolls as $en) {
        $st = $pdo->prepare('INSERT INTO class_enrollments (class_id, athlete_id, status, enrolled_at) VALUES (?, ?, ?, ?)');
        $st->execute(array($en[0], $en[1], 'active', $today));
    }

    // سوابق پیشرفت
    $progress = array(
        array(1, 1, 1, '-30 days', 82.5, 180, 70, 'وزن اولیه اندازه‌گیری شد'),
        array(1, 1, 1, '-10 days', 80.0, 180, 78, 'پیشرفت خوب در تمرینات قدرتی'),
        array(2, 3, 3, '-20 days', 60.0, 165, 75, 'انعطاف‌پذیری بهتر شد'),
        array(3, 2, 1, '-15 days', 91.0, 177, 85, 'افزایش قدرت در اسکوات'),
        array(5, 2, 1, '-6 days', 88.0, 178, 80, 'کاهش وزن مطابق برنامه'),
    );
    foreach ($progress as $pr) {
        $d = date('Y-m-d', strtotime($pr[3]));
        $st = $pdo->prepare('INSERT INTO progress_records (athlete_id, class_id, sport_id, recorded_at, weight, height, score, notes, recorded_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute(array($pr[0], $pr[1], $pr[2], $d, $pr[4], $pr[5], $pr[6], $pr[7], $adminId, $now));
    }

    // چند حضور و غیبت نمونه برای کلاس ۱
    $att = array(array(1, 1, '-4 days', 'present'), array(1, 3, '-4 days', 'present'), array(1, 5, '-2 days', 'present'), array(1, 1, '-2 days', 'absent'));
    foreach ($att as $a) {
        $d = date('Y-m-d', strtotime($a[2]));
        $st = $pdo->prepare('INSERT INTO attendance (class_id, athlete_id, session_date, status, recorded_by, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute(array($a[0], $a[1], $d, $a[3], $adminId, $now));
    }

    // پرداخت‌های نمونه
    $pays = array(array(1, 1, 1500000, '-5 days', 'cash'), array(2, 3, 1200000, '-8 days', 'card'), array(3, 6, 1400000, '-3 days', 'online'));
    foreach ($pays as $p) {
        $d = date('Y-m-d', strtotime($p[3]));
        $st = $pdo->prepare('INSERT INTO payments (athlete_id, class_id, amount, paid_at, method, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $st->execute(array($p[0], $p[1], $p[2], $d, $p[4], $now));
    }
}
