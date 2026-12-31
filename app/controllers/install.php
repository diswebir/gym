<?php
/**
 * ویزارد نصب سامانه (۴ مرحله)
 * ۱) بررسی پیش‌نیازها  ۲) اتصال به پایگاه داده  ۳) ساخت حساب مدیر  ۴) پایان
 */

require_once APP_ROOT . '/app/installer.php';

function handle_install()
{
    $checks = install_requirements();
    $ok = requirements_ok($checks);
    view_plain('install/requirements', array('checks' => $checks, 'ok' => $ok));
}

function handle_install_check()
{
    redirect('install');
}

function handle_install_database()
{
    $error = null;
    $old = array(
        'driver' => 'mysql',
        'host' => 'localhost',
        'port' => '3306',
        'database' => '',
        'username' => '',
        'password' => '',
    );

    $drivers = class_exists('PDO') ? PDO::getAvailableDrivers() : array();
    $mysqlAvailable = in_array('mysql', $drivers, true);
    $sqliteAvailable = in_array('sqlite', $drivers, true);

    if (is_post()) {
        csrf_verify();
        $driver = post('driver', 'mysql');
        if ($driver !== 'sqlite' && $driver !== 'mysql') {
            $driver = 'mysql';
        }
        if ($driver === 'mysql' && !$mysqlAvailable) {
            $error = 'درایور pdo_mysql روی این هاست فعال نیست. لطفاً گزینه SQLite را انتخاب کنید یا از پشتیبانی هاست بخواهید pdo_mysql را فعال کند.';
        } elseif ($driver === 'sqlite' && !$sqliteAvailable) {
            $error = 'درایور pdo_sqlite روی این هاست فعال نیست. لطفاً گزینه MySQL را انتخاب کنید.';
        } else {
            $host = post('host', 'localhost');
            $port = (int) en_digits(post('port', '3306'));
            if ($port < 1 || $port > 65535) {
                $port = 3306;
            }
            $database = post('database', '');
            $username = post('username', '');
            $password = (string) post('password', '');
            if ($driver === 'mysql' && ($database === '' || $username === '' || $host === '')) {
                $error = 'لطفاً نام پایگاه داده، نام کاربری و سرور را وارد کنید.';
            } else {
                $sqlitePath = (defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage') . '/gym.sqlite';
                if ($driver === 'sqlite') {
                    $sqliteDir = dirname($sqlitePath);
                    if (!is_dir($sqliteDir)) {
                        @mkdir($sqliteDir, 0755, true);
                    }
                    $host = 'localhost';
                    $port = 0;
                    $database = 'gym.sqlite';
                    $username = '';
                    $password = '';
                }
                $params = array(
                    'host' => $host,
                    'port' => $port,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                    'sqlite_path' => $sqlitePath,
                );
                try {
                    $pdo = Database::testConnection($driver, $params);
                    install_run_schema($pdo, $driver);
                    $config = array_merge($params, array('driver' => $driver));
                    install_write_config($config);
                    flash('success', 'اتصال به پایگاه داده برقرار شد و جداول با موفقیت ساخته شدند.');
                    redirect('install_admin');
                } catch (PDOException $ex) {
                    $error = friendly_db_error($ex);
                    if (stripos($ex->getMessage(), 'could not find driver') !== false) {
                        $error = 'افزونه مربوط به این پایگاه داده روی هاست فعال نیست.';
                    }
                } catch (Exception $ex) {
                    if (stripos($ex->getMessage(), 'UNIQUE constraint') !== false || stripos($ex->getMessage(), 'Duplicate entry') !== false) {
                        $error = 'جداول پایگاه داده از قبل وجود دارند و حاوی اطلاعات هستند. اگر سامانه قبلاً نصب شده، از بخش ورود وارد شوید. برای نصب مجدد، ابتدا جداول را پاک کنید.';
                    } else {
                        $error = $ex->getMessage();
                    }
                }
                $old = array(
                    'driver' => $driver,
                    'host' => $host,
                    'port' => (string) $port,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                );
            }
        }
        with_input($old);
    }

    $lockExists = is_file((defined('STORAGE_PATH') ? STORAGE_PATH : APP_ROOT . '/storage') . '/installed.lock');
    view_plain('install/database', array(
        'error' => $error,
        'mysqlAvailable' => $mysqlAvailable,
        'sqliteAvailable' => $sqliteAvailable,
        'lockExists' => $lockExists,
    ));
}

function handle_install_admin()
{
    if (!is_file(defined('CONFIG_PATH') ? CONFIG_PATH : APP_ROOT . '/app/config.php')) {
        redirect('install');
    }
    $error = null;
    if (is_post()) {
        csrf_verify();
        $clubName = trim(post('club_name', ''));
        $fullName = trim(post('full_name', ''));
        $username = trim(post('username', ''));
        $email = trim(post('email', ''));
        $password = (string) post('password', '');
        $password2 = (string) post('password2', '');

        if ($clubName === '') {
            $clubName = 'باشگاه ورزشی من';
        }
        if ($fullName === '') {
            $error = 'نام و نام خانوادگی مدیر را وارد کنید.';
        } elseif ($username === '' || !preg_match('/^[a-zA-Z0-9_.\-]{3,40}$/', $username)) {
            $error = 'نام کاربری باید ۳ تا ۴۰ کاراکتر انگلیسی، عدد یا _ . - باشد.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'آدرس ایمیل معتبر نیست.';
        } elseif (strlen($password) < 6) {
            $error = 'رمز عبور باید حداقل ۶ کاراکتر باشد.';
        } elseif ($password !== $password2) {
            $error = 'تکرار رمز عبور با رمز عبور یکسان نیست.';
        } else {
            try {
                $existing = (int) db_val('SELECT COUNT(*) FROM users WHERE username = ?', array($username), 0);
                if ($existing > 0) {
                    $error = 'این نام کاربری قبلاً ثبت شده است. نام دیگری انتخاب کنید.';
                } else {
                    $existingUsers = (int) db_val('SELECT COUNT(*) FROM users', array(), 0);
                    if ($existingUsers > 0) {
                        // اگر قبلاً نصب کامل شده، اجازه ساخت مدیر جدید ندهیم
                        redirect('login');
                    }
                    $adminId = db_insert('users', array(
                        'username' => $username,
                        'email' => $email !== '' ? $email : null,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $fullName,
                        'role' => 'admin',
                        'is_active' => 1,
                        'created_at' => date('Y-m-d H:i:s'),
                    ));
                    set_setting('club_name', $clubName);
                    set_setting('currency', 'تومان');
                    set_setting('week_starts', '0');
                    set_setting('installed_version', APP_VERSION);
                    if (post('demo_data', '') === '1') {
                        install_seed_demo(Database::pdo(), Database::driver(), $adminId);
                    }
                    install_write_lock();
                    $_SESSION['_install_done'] = true;
                    redirect('install_finish');
                }
            } catch (Exception $ex) {
                $error = friendly_db_error($ex);
            }
        }
        with_input(array(
            'club_name' => $clubName,
            'full_name' => $fullName,
            'username' => $username,
            'email' => $email,
        ));
    }
    view_plain('install/admin', array('error' => $error));
}

function handle_install_finish()
{
    $done = !empty($_SESSION['_install_done']);
    if ($done) {
        unset($_SESSION['user_id']);
        // صفحه پایان فقط یک بار پس از نصب نمایش داده می‌شود
        unset($_SESSION['_install_done']);
    }
    view_plain('install/finish', array('done' => $done));
}
