<?php
declare(strict_types=1);

function handle_install(): void
{
    $step = (int)($_GET['step'] ?? ($_SESSION['install_step'] ?? 1));
    $step = max(1, min(4, $step));
    $allowCompletion = is_installed() && $step === 4 && !empty($_SESSION['install_complete']);
    if (is_installed() && !$allowCompletion) {
        redirect('dashboard');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $action = (string)($_POST['install_action'] ?? '');
        if ($action === 'requirements_next') {
            $_SESSION['install_step'] = 2;
            redirect('install', ['step' => 2]);
        }
        if ($action === 'database_save') {
            $driver = ($_POST['driver'] ?? 'mysql') === 'sqlite' ? 'sqlite' : 'mysql';
            $config = [
                'driver' => $driver,
                'host' => trim((string)($_POST['host'] ?? 'localhost')),
                'port' => (int)($_POST['port'] ?? 3306),
                'database' => trim((string)($_POST['database'] ?? 'gym')),
                'username' => trim((string)($_POST['username'] ?? '')),
                'password' => (string)($_POST['password'] ?? ''),
                'sqlite_path' => trim((string)($_POST['sqlite_path'] ?? 'storage/gym.sqlite')),
            ];
            try {
                if ($driver === 'mysql' && $config['database'] === '') {
                    throw new RuntimeException('نام دیتابیس MySQL را وارد کنید.');
                }
                if ($driver === 'sqlite' && $config['sqlite_path'] === '') {
                    throw new RuntimeException('مسیر فایل SQLite را وارد کنید.');
                }
                if (!in_array($driver, PDO::getAvailableDrivers(), true)) {
                    throw new RuntimeException('درایور PDO ' . $driver . ' روی این هاست فعال نیست.');
                }
                $pdo = test_database_connection($config);
                if ($driver === 'sqlite') {
                    $pdo->exec('PRAGMA foreign_keys = ON');
                }
                install_schema($pdo);
                $GLOBALS['app_config']['db'] = $config;
                $GLOBALS['app_config']['installed'] = false;
                write_install_config($config, false);
                $_SESSION['install_db'] = $config;
                $_SESSION['install_step'] = 3;
                clear_old(); set_flash('success', 'اتصال پایگاه داده و ساخت جداول با موفقیت انجام شد.');
                redirect('install', ['step' => 3]);
            } catch (Throwable $e) {
                remember_install_old();
                set_flash('error', 'اتصال برقرار نشد: ' . $e->getMessage());
                redirect('install', ['step' => 2]);
            }
        }
        if ($action === 'admin_save') {
            $name = trim((string)($_POST['name'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $password = (string)($_POST['password'] ?? '');
            $confirm = (string)($_POST['password_confirm'] ?? '');
            $gymName = trim((string)($_POST['gym_name'] ?? 'باشگاه من'));
            if ($name === '' || $username === '' || strlen($password) < 8 || $password !== $confirm) {
                remember_install_old();
                set_flash('error', 'نام، نام کاربری و رمز عبور حداقل ۸ کاراکتری را درست وارد کنید.');
                redirect('install', ['step' => 3]);
            }
            try {
                $config = $_SESSION['install_db'] ?? ($GLOBALS['app_config']['db'] ?? null);
                if (!$config) {
                    throw new RuntimeException('اطلاعات پایگاه داده از دست رفته است؛ مرحله اتصال را دوباره انجام دهید.');
                }
                $GLOBALS['app_config']['db'] = $config;
                $pdo = db();
                install_schema($pdo);
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM users');
                $stmt->execute();
                if ((int)$stmt->fetchColumn() > 0) {
                    throw new RuntimeException('این دیتابیس قبلاً حساب کاربری دارد. برای نصب جدید از دیتابیس خالی استفاده کنید.');
                }
                $stmt = $pdo->prepare('INSERT INTO users (name, username, password_hash, role, active, created_at) VALUES (?, ?, ?, \'admin\', 1, ?)');
                $stmt->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
                setting_set('gym_name', $gymName);
                setting_set('gym_tagline', 'مدیریت هوشمند باشگاه');
                write_install_config($config, true, $gymName);
                $GLOBALS['app_config']['installed'] = true;
                $GLOBALS['app_config']['app']['name'] = $gymName;
                unset($_SESSION['install_db'], $_SESSION['install_step']);
                $_SESSION['install_complete'] = true;
                clear_old(); set_flash('success', 'نصب باشگاه با موفقیت انجام شد! اکنون می‌توانید وارد پنل شوید.');
                redirect('install', ['step' => 4]);
            } catch (Throwable $e) {
                remember_install_old();
                set_flash('error', 'تکمیل نصب انجام نشد: ' . $e->getMessage());
                redirect('install', ['step' => 3]);
            }
        }
    }

    $requirements = [
        'PHP 8.1 یا جدیدتر' => PHP_VERSION_ID >= 80100,
        'PDO و درایور پایگاه داده' => count(PDO::getAvailableDrivers()) > 0,
        'نوشتن در پوشه config' => is_writable(ROOT_DIR . '/config'),
        'نوشتن در پوشه storage' => is_writable(ROOT_DIR . '/storage'),
    ];
    render('install/index', [
        'title' => 'نصب سامانه باشگاه', 'step' => $step, 'requirements' => $requirements,
        'db' => $_SESSION['install_db'] ?? $GLOBALS['app_config']['db'] ?? [],
    ]);
}

function remember_install_old(): void
{
    $data = $_POST;
    unset($data['_token'], $data['password'], $data['password_confirm']);
    remember_old($data);
}

function write_install_config(array $db, bool $installed, string $gymName = 'باشگاه من'): void
{
    $config = [
        'installed' => $installed,
        'app' => ['name' => $gymName, 'tagline' => 'مدیریت هوشمند باشگاه'],
        'demo_mode' => false,
        'db' => $db,
    ];
    $content = "<?php\n// Generated by the Gym Manager installation wizard. Do not edit while the app is running.\nreturn " . var_export($config, true) . ";\n";
    $file = ROOT_DIR . '/config/config.php';
    if (file_put_contents($file, $content, LOCK_EX) === false) {
        throw new RuntimeException('پوشه config قابل نوشتن نیست.');
    }
    @chmod($file, 0640);
}
