<?php
declare(strict_types=1);

/**
 * Four-step installer: requirements -> database -> site & admin -> install.
 * Blocks itself permanently once storage/install.lock exists.
 */
require dirname(__DIR__) . '/app/bootstrap.php';

define('BASE_URL', detect_base_url(1));
define('APP_NAME', 'نصب سامانه باشگاه');
send_security_headers();
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

// Locked once installed. An existing config also blocks re-running, so deleting only the
// lock file cannot be abused to point the app at another database.
if (is_file(LOCK_FILE) || is_file(CONFIG_FILE)) {
    http_response_code(403);
    install_page('نصب قبلاً انجام شده است', '<div class="flash flash-info">سامانه قبلاً نصب شده و نصب‌کننده قفل است. برای امنیت بیشتر پوشه <code>install</code> را از هاست حذف کنید.</div><p><a class="btn btn-primary" href="' . e(BASE_URL) . '">رفتن به صفحه ورود</a></p>', 0);
    exit;
}

session_name('GYMINSTALL');
session_set_cookie_params(['lifetime' => 0, 'path' => BASE_URL, 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Strict']);
session_start();

$step = (int)($_GET['step'] ?? 1);
$step = max(1, min(4, $step));
$errors = [];

if (is_post() && !csrf_valid()) {
    $errors['_'] = 'نشست فرم منقضی شده است؛ صفحه را دوباره بارگذاری کنید.';
    $_POST = [];
}

// ---------- Step 1: requirements ----------
function requirements(): array
{
    $dirs = ['config' => ROOT_PATH . '/config', 'storage' => STORAGE_PATH, 'storage/uploads' => STORAGE_PATH . '/uploads', 'storage/logs' => STORAGE_PATH . '/logs'];
    $checks = [
        ['نسخه PHP حداقل ۸٫۰ (فعلی: ' . PHP_VERSION . ')', PHP_VERSION_ID >= 80000, true],
        ['افزونه PDO MySQL (pdo_mysql)', extension_loaded('pdo_mysql'), true],
        ['افزونه mbstring', extension_loaded('mbstring'), true],
        ['افزونه JSON', function_exists('json_encode'), true],
        ['افزونه GD (کوچک‌سازی عکس‌ها؛ اختیاری)', extension_loaded('gd'), false],
        ['افزونه fileinfo (بررسی نوع فایل؛ اختیاری)', extension_loaded('fileinfo'), false],
        ['افزونه cURL (پیامک و درگاه پرداخت؛ توصیه‌شده)', extension_loaded('curl'), false],
        ['افزونه sodium یا OpenSSL (رمزنگاری کلیدها)', function_exists('sodium_crypto_secretbox') || function_exists('openssl_encrypt'), true],
    ];
    foreach ($dirs as $label => $path) {
        $checks[] = ['قابل نوشتن بودن پوشه ' . $label, is_dir($path) && is_writable($path), true];
    }
    return $checks;
}

if ($step === 1) {
    $checks = requirements();
    $ok = !array_filter($checks, static fn($c) => $c[2] && !$c[1]);
    $rows = '';
    foreach ($checks as [$label, $pass, $required]) {
        $rows .= '<li class="list-row"><span class="grow">' . e($label) . '</span><span class="badge ' . ($pass ? 'badge-active' : ($required ? 'badge-off' : 'badge-warn')) . '">'
            . ($pass ? 'آماده' : ($required ? 'ناموفق' : 'موجود نیست')) . '</span></li>';
    }
    $body = '<p class="muted">پیش از نصب، سرور شما بررسی می‌شود.</p><ul class="list">' . $rows . '</ul>';
    if ($ok) {
        $body .= '<div class="form-actions"><a class="btn btn-primary" href="?step=2">مرحله بعد: پایگاه داده</a></div>';
    } else {
        $body .= '<div class="flash flash-error">موارد قرمز را برطرف کنید (مثلاً دسترسی پوشه‌ها را در فایل‌منیجر cPanel روی ۷۵۵ بگذارید یا نسخه PHP را از بخش «Select PHP Version» تغییر دهید) و صفحه را دوباره بارگذاری کنید.</div>';
    }
    install_page('بررسی پیش‌نیازها', $body, 1);
    exit;
}

// Steps 2+ require step 1 to pass.
if (array_filter(requirements(), static fn($c) => $c[2] && !$c[1])) {
    header('Location: ?step=1');
    exit;
}

// ---------- Step 2: database ----------
if ($step === 2) {
    $db = $_SESSION['install_db'] ?? ['host' => 'localhost', 'port' => '3306', 'name' => '', 'user' => '', 'pass' => '', 'prefix' => 'gym_'];
    if (is_post() && !$errors) {
        $db = [
            'host' => trim((string)($_POST['host'] ?? '')),
            'port' => trim(to_latin_digits((string)($_POST['port'] ?? '3306'))),
            'name' => trim((string)($_POST['name'] ?? '')),
            'user' => trim((string)($_POST['user'] ?? '')),
            'pass' => (string)($_POST['pass'] ?? ''),
            'prefix' => trim((string)($_POST['prefix'] ?? '')),
        ];
        if ($db['host'] === '' || !preg_match('/^[A-Za-z0-9.\-:_\[\]]+$/', $db['host'])) {
            $errors['host'] = 'آدرس سرور معتبر نیست.';
        }
        if (!ctype_digit($db['port']) || (int)$db['port'] < 1 || (int)$db['port'] > 65535) {
            $errors['port'] = 'پورت معتبر نیست.';
        }
        if ($db['name'] === '' || !preg_match('/^[A-Za-z0-9_\-$]+$/', $db['name'])) {
            $errors['name'] = 'نام پایگاه داده معتبر نیست.';
        }
        if ($db['user'] === '') {
            $errors['user'] = 'نام کاربری پایگاه داده الزامی است.';
        }
        if (!preg_match('/^[a-z0-9_]{0,20}$/', $db['prefix'])) {
            $errors['prefix'] = 'پیشوند فقط حروف کوچک انگلیسی، عدد و _ (حداکثر ۲۰).';
        }
        if (!$errors) {
            try {
                $pdo = DB::connect($db);
                $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
                $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
                $st->execute([$db['prefix'] . 'users']);
                if ((int)$st->fetchColumn() > 0) {
                    $errors['prefix'] = 'جدول‌هایی با این پیشوند از قبل وجود دارد. برای جلوگیری از بازنویسی اطلاعات، پیشوند دیگری انتخاب کنید یا جدول‌های قبلی را حذف کنید.';
                } else {
                    $_SESSION['install_db'] = $db;
                    $_SESSION['install_dbver'] = $ver;
                    header('Location: ?step=3');
                    exit;
                }
            } catch (Throwable $e) {
                $errors['_'] = 'اتصال به پایگاه داده برقرار نشد. نام پایگاه، نام کاربری، رمز و دسترسی کاربر به پایگاه را در cPanel بررسی کنید. (' . mb_substr($e->getMessage(), 0, 160) . ')';
            }
        }
    }
    $f = static function (string $k, string $label, string $type = 'text', string $hint = '') use ($db, $errors): string {
        $val = $type === 'password' ? '' : $db[$k];
        return '<div class="field"><label for="' . $k . '">' . e($label) . '</label><input id="' . $k . '" name="' . $k . '" type="' . $type . '" dir="ltr" autocomplete="off" value="' . e($val) . '"' . aria_err($errors, $k) . '>'
            . ($hint ? '<p class="hint">' . e($hint) . '</p>' : '') . field_error($errors, $k) . '</div>';
    };
    $body = (isset($errors['_']) ? '<div class="flash flash-error" role="alert">' . e($errors['_']) . '</div>' : '')
        . '<p class="muted">در cPanel از بخش «MySQL Databases» یک پایگاه داده و یک کاربر بسازید، کاربر را با دسترسی ALL PRIVILEGES به پایگاه اضافه کنید و اطلاعات را این‌جا وارد کنید.</p>'
        . '<form method="post" action="?step=2" class="stack" novalidate>' . csrf_field()
        . '<div class="row-2">' . $f('host', 'سرور پایگاه داده', 'text', 'معمولاً localhost') . $f('port', 'پورت') . '</div>'
        . $f('name', 'نام پایگاه داده', 'text', 'در cPanel معمولاً به شکل cpaneluser_dbname است')
        . '<div class="row-2">' . $f('user', 'نام کاربری پایگاه داده') . $f('pass', 'رمز پایگاه داده', 'password') . '</div>'
        . $f('prefix', 'پیشوند جدول‌ها', 'text', 'اگر پایگاه داده مشترک است، پیشوند از تداخل جلوگیری می‌کند')
        . '<div class="form-actions"><button class="btn btn-primary" type="submit">آزمایش اتصال و ادامه</button><a class="btn btn-ghost" href="?step=1">بازگشت</a></div></form>';
    install_page('اتصال به پایگاه داده', $body, 2);
    exit;
}

if (empty($_SESSION['install_db'])) {
    header('Location: ?step=2');
    exit;
}

// ---------- Step 3: site & admin ----------
if ($step === 3) {
    $site = $_SESSION['install_site'] ?? ['site_name' => '', 'full_name' => '', 'mobile' => '', 'username' => 'admin', 'timezone' => 'Asia/Tehran'];
    if (is_post() && !$errors) {
        $site = [
            'site_name' => normalize_fa((string)($_POST['site_name'] ?? '')),
            'full_name' => normalize_fa((string)($_POST['full_name'] ?? '')),
            'mobile' => post_num('mobile'),
            'username' => mb_strtolower(trim((string)($_POST['username'] ?? ''))),
            'timezone' => (string)($_POST['timezone'] ?? 'Asia/Tehran'),
        ];
        $pass = (string)($_POST['password'] ?? '');
        $pass2 = (string)($_POST['password2'] ?? '');
        if ($site['site_name'] === '' || mb_strlen($site['site_name']) > 100) {
            $errors['site_name'] = 'نام باشگاه را وارد کنید (حداکثر ۱۰۰ کاراکتر).';
        }
        if ($site['full_name'] === '' || mb_strlen($site['full_name']) > 150) {
            $errors['full_name'] = 'نام مدیر را وارد کنید.';
        }
        $mobile = Sms::normalizeMobile($site['mobile']);
        if ($mobile === null) {
            $errors['mobile'] = t('v.mobile_required');
        } else {
            $site['mobile'] = $mobile;
        }
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $site['username'])) {
            $errors['username'] = t('v.username');
        }
        if (mb_strlen($pass) < 8) {
            $errors['password'] = t('v.password');
        } elseif ($pass !== $pass2) {
            $errors['password2'] = t('v.password_match');
        }
        if (!in_array($site['timezone'], timezone_identifiers_list(), true)) {
            $site['timezone'] = 'Asia/Tehran';
        }
        if (!$errors) {
            $_SESSION['install_site'] = $site;
            $_SESSION['install_hash'] = password_hash($pass, PASSWORD_DEFAULT);
            header('Location: ?step=4');
            exit;
        }
    }
    $in = static function (string $k, string $label, string $type = 'text', bool $ltr = false, string $hint = '') use ($site, $errors): string {
        $val = $type === 'password' ? '' : ($site[$k] ?? '');
        return '<div class="field"><label for="' . $k . '">' . e($label) . '</label><input id="' . $k . '" name="' . $k . '" type="' . $type . '"' . ($ltr ? ' dir="ltr"' : '')
            . ($type === 'password' ? ' autocomplete="new-password"' : '') . ($type === 'tel' ? ' inputmode="tel" autocomplete="tel" required' : '') . ' value="' . e($val) . '"' . aria_err($errors, $k) . '>'
            . ($hint ? '<p class="hint">' . e($hint) . '</p>' : '') . field_error($errors, $k) . '</div>';
    };
    $tzOpts = '';
    foreach (['Asia/Tehran', 'Asia/Kabul', 'Asia/Dubai', 'Europe/Istanbul', 'UTC'] as $tz) {
        $tzOpts .= '<option value="' . $tz . '"' . selected($tz, $site['timezone']) . '>' . $tz . '</option>';
    }
    $body = '<form method="post" action="?step=3" class="stack" novalidate>' . csrf_field()
        . $in('site_name', 'نام باشگاه', 'text', false, 'در بالای منو و صفحه ورود نمایش داده می‌شود')
        . '<div class="field"><label for="timezone">منطقه زمانی</label><select id="timezone" name="timezone" dir="ltr">' . $tzOpts . '</select></div>'
        . '<h2 class="section-title">حساب مدیر</h2>'
        . $in('full_name', 'نام و نام خانوادگی مدیر')
        . $in('mobile', 'شماره موبایل مدیر', 'tel', true, 'الزامی؛ مثل ۰۹۱۲۱۲۳۴۵۶۷')
        . $in('username', 'نام کاربری (انگلیسی)', 'text', true)
        . '<div class="row-2">' . $in('password', 'رمز عبور (حداقل ۸ کاراکتر)', 'password', true) . $in('password2', 'تکرار رمز عبور', 'password', true) . '</div>'
        . '<div class="form-actions"><button class="btn btn-primary" type="submit">ادامه</button><a class="btn btn-ghost" href="?step=2">بازگشت</a></div></form>';
    install_page('مشخصات باشگاه و مدیر', $body, 3);
    exit;
}

if (empty($_SESSION['install_site']) || empty($_SESSION['install_hash'])) {
    header('Location: ?step=3');
    exit;
}

// ---------- Step 4: install ----------
$db = $_SESSION['install_db'];
$site = $_SESSION['install_site'];
if (!is_post()) {
    $body = '<p>همه چیز آماده است. با زدن دکمه زیر جدول‌ها ساخته می‌شوند، حساب مدیر ایجاد می‌شود و فایل تنظیمات نوشته می‌شود.</p>'
        . '<dl class="facts"><div><dt>پایگاه داده</dt><dd dir="ltr">' . e($db['name']) . ' @ ' . e($db['host']) . '</dd></div>'
        . '<div><dt>نسخه سرور</dt><dd dir="ltr">' . e($_SESSION['install_dbver'] ?? '') . '</dd></div>'
        . '<div><dt>پیشوند جدول‌ها</dt><dd dir="ltr">' . e($db['prefix'] ?: '—') . '</dd></div>'
        . '<div><dt>نام باشگاه</dt><dd>' . e($site['site_name']) . '</dd></div>'
        . '<div><dt>مدیر</dt><dd>' . e($site['full_name']) . ' (<code dir="ltr">' . e($site['username']) . '</code>)</dd></div></dl>'
        . (isset($errors['_']) ? '<div class="flash flash-error" role="alert">' . e($errors['_']) . '</div>' : '')
        . '<form method="post" action="?step=4" class="form-actions">' . csrf_field() . '<button class="btn btn-primary" type="submit">نصب کن</button><a class="btn btn-ghost" href="?step=3">بازگشت</a></form>';
    install_page('نصب', $body, 4);
    exit;
}

try {
    $pdo = DB::connect($db);
    $schema = (string)file_get_contents(ROOT_PATH . '/database/schema.sql');
    $schema = str_replace('{p}', $db['prefix'], $schema);
    $schema = preg_replace('/^\s*--.*$/m', '', $schema);
    foreach (array_filter(array_map('trim', explode(";\n", $schema))) as $stmt) {
        $pdo->exec(rtrim($stmt, ';'));
    }
    $p = $db['prefix'];
    $now = date('Y-m-d H:i:s');
    $pdo->prepare("INSERT INTO `{$p}users` (username, password_hash, full_name, mobile, role, is_active, created_at) VALUES (?, ?, ?, ?, 'admin', 1, ?)")
        ->execute([$site['username'], $_SESSION['install_hash'], $site['full_name'], $site['mobile'] ?? null, $now]);
    $st = $pdo->prepare("INSERT INTO `{$p}settings` (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    $st->execute(['schema_version', (string)Migrator::LATEST]);
    $st->execute(['installed_at', $now]);
    $st->execute(['billing_start', date('Y-m-d')]);
    $st->execute(['currency', 'toman']);
    $st->execute(['sms_driver', 'log']);
    $st->execute(['sms_debt_interval_days', '7']);
    $st->execute(['pay_gateway', 'none']);
    $st->execute(['pay_sandbox', '1']);

    $config = [
        'db' => ['host' => $db['host'], 'port' => (int)$db['port'], 'name' => $db['name'], 'user' => $db['user'], 'pass' => $db['pass'], 'prefix' => $db['prefix']],
        'app' => ['name' => $site['site_name'], 'timezone' => $site['timezone'], 'key' => bin2hex(random_bytes(32))],
        'installed_at' => $now,
        'version' => APP_VERSION,
    ];
    $php = "<?php\n// Generated by the installer on " . $now . ". Keep this file private.\nreturn " . var_export($config, true) . ";\n";
    $tmp = CONFIG_FILE . '.tmp';
    if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, CONFIG_FILE)) {
        throw new RuntimeException('Cannot write config/config.php');
    }
    @chmod(CONFIG_FILE, 0640);
    if (file_put_contents(LOCK_FILE, 'installed ' . $now . "\n", LOCK_EX) === false) {
        @unlink(CONFIG_FILE);
        throw new RuntimeException('Cannot write storage/install.lock');
    }
} catch (Throwable $e) {
    error_log('Install failed: ' . $e->getMessage());
    $body = '<div class="flash flash-error" role="alert">نصب انجام نشد: ' . e(mb_substr($e->getMessage(), 0, 300)) . '</div><p><a class="btn" href="?step=4">تلاش دوباره</a></p>';
    install_page('خطا در نصب', $body, 4);
    exit;
}

$_SESSION = [];
session_destroy();
$body = '<div class="flash flash-success" role="status">نصب با موفقیت انجام شد.</div>'
    . '<p>نصب‌کننده اکنون قفل شده و دوباره اجرا نمی‌شود. برای امنیت بیشتر، پوشه <code>install</code> را از هاست حذف کنید.</p>'
    . '<p><a class="btn btn-primary" href="' . e(BASE_URL) . '">ورود به سامانه</a></p>';
install_page('پایان نصب', $body, 5);
exit;

// ---------- Page shell ----------
function install_page(string $title, string $body, int $step): void
{
    $steps = [1 => ['پیش‌نیازها', 'بررسی سرور و دسترسی پوشه‌ها'], 2 => ['پایگاه داده', 'اتصال به MySQL / MariaDB'],
        3 => ['باشگاه و مدیر', 'نام باشگاه و حساب مدیر'], 4 => ['نصب', 'ساخت جدول‌ها و فایل تنظیمات']];
    $nav = '';
    if ($step > 0) {
        $nav = '<ol class="install-steps">';
        foreach ($steps as $i => [$label, $sub]) {
            $cls = $i < $step ? 'done' : ($i === $step ? 'current' : '');
            $nav .= '<li class="' . $cls . '"' . ($i === $step ? ' aria-current="step"' : '') . '><span class="num">' . ($i < $step ? '✓' : fa((string)$i)) . '</span><span><strong>' . e($label) . '</strong><small>' . e($sub) . '</small></span></li>';
        }
        $nav .= '</ol>';
    }
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta name="color-scheme" content="light dark">'
        . '<title>' . e($title) . ' · نصب</title><link rel="stylesheet" href="' . e(asset('css/app.css')) . '"><link rel="stylesheet" href="' . e(asset('css/install.css')) . '">'
        . '<script src="' . e(asset('js/theme.js')) . '"></script><script src="' . e(asset('js/app.js')) . '" defer></script></head>'
        . '<body class="guest"><div class="auth-layout install-layout">'
        . '<aside class="auth-aside"><div class="auth-brand"><span class="brand-mark brand-mark-lg" aria-hidden="true">ب</span><strong>سامانه مدیریت باشگاه</strong></div>'
        . '<div class="auth-pitch"><h2>نصب در <em>چهار</em> قدم.</h2><p>بدون Composer، بدون خط فرمان. نسخه ' . e(fa(APP_VERSION)) . '</p></div>'
        . '<nav aria-label="مراحل نصب">' . $nav . '</nav></aside>'
        . '<main id="main" class="auth-main"><section class="auth-card install-card"><h1 class="auth-title">' . e($title) . '</h1>' . $body . '</section></main>'
        . '</div></body></html>';
}
