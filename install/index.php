<?php
/**
 * ویزارد نصب آسان سامانه مدیریت باشگاه (سازگار با cPanel)
 */
define('INSTALL_MODE', true);
require dirname(__DIR__) . '/includes/bootstrap.php';
require_once dirname(__DIR__) . '/includes/seed.php';

$lockFile = BASE_PATH . '/install/.installed';
$configFile = BASE_PATH . '/config.php';
$alreadyInstalled = is_file($configFile) && is_file($lockFile);
$step = get_int('step', 1);
$wizard = $_SESSION['install_wizard'] ?? [];
$error = '';

function install_header(int $step, string $title): void
{
    $steps = [1 => 'پیش‌نیازها', 2 => 'دیتابیس', 3 => 'مدیر و باشگاه', 4 => 'تکمیل نصب'];
    ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>نصب سامانه باشگاه — <?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(base_url() . 'assets/css/app.css') ?>">
</head>
<body class="install-page">
<div class="install-shell">
    <div class="install-head">
        <span class="brand-mark">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 9v6M7 7v10M17 7v10M20 9v6M7 12h10"/></svg>
        </span>
        <h1>نصب سامانه مدیریت باشگاه</h1>
        <p>نسخه <?= e(APP_VERSION) ?> · نصب ساده در چند مرحله بدون نیاز به Composer</p>
    </div>
    <div class="wizard-steps">
        <?php foreach ($steps as $num => $label): ?>
            <div class="wizard-step<?= $step === $num ? ' active' : ($step > $num ? ' done' : '') ?>">
                <span class="step-num"><?= $step > $num ? '✓' : $num ?></span>
                <span><?= e($label) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="card"><div class="card-body">
    <?php
}

function install_footer(): void
{
    echo '</div></div><p class="install-note" style="text-align:center;margin-top:14px">سامانه مدیریت باشگاه ورزشی · PHP + PDO</p>'
        . '</div></body></html>';
}

/* ----------------------------- already installed ------------------------- */
if ($alreadyInstalled && get('step') !== 'done') {
    install_header(4, 'قبلاً نصب شده است');
    echo '<div class="alert alert-info">سامانه قبلاً نصب شده است. برای جلوگیری از حذف اطلاعات، ویزارد نصب قفل شده است.</div>';
    echo '<a class="btn btn-primary" href="' . e(base_url() . 'index.php') . '">ورود به سامانه</a>';
    install_footer();
    exit;
}

/* ------------------------------- step 1 --------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 1) {
    $driver = post('driver') === 'sqlite' ? 'sqlite' : 'mysql';
    $wizard['driver'] = $driver;
    $_SESSION['install_wizard'] = $wizard;
    redirect(base_url() . 'install/index.php?step=2');
}

if ($step === 1) {
    $phpOk = version_compare(PHP_VERSION, '7.4.0', '>=');
    $pdoOk = extension_loaded('pdo');
    $mysqlOk = extension_loaded('pdo_mysql');
    $sqliteOk = extension_loaded('pdo_sqlite');
    $writable = is_writable(BASE_PATH);
    $storageOk = is_dir(BASE_PATH . '/storage') ? is_writable(BASE_PATH . '/storage') : is_writable(BASE_PATH);
    $mbOk = extension_loaded('mbstring');
    $canContinue = $phpOk && $pdoOk && ($mysqlOk || $sqliteOk) && $writable && $storageOk;

    install_header(1, 'بررسی پیش‌نیازها');
    ?>
    <h2 style="margin-bottom:6px">بررسی پیش‌نیازهای سرور</h2>
    <p class="page-sub" style="margin-bottom:16px">برای نصب روی هاست cPanel، تنها به PHP 7.4 یا بالاتر و یکی از درایورهای دیتابیس نیاز دارید.</p>
    <ul class="req-list">
        <li><span>نسخه PHP (حداقل 7.4) — فعلی: <strong dir="ltr"><?= e(PHP_VERSION) ?></strong></span><span class="<?= $phpOk ? 'req-ok' : 'req-fail' ?>"><?= $phpOk ? '✓ مناسب' : '✕ نامناسب' ?></span></li>
        <li><span>افزونه PDO</span><span class="<?= $pdoOk ? 'req-ok' : 'req-fail' ?>"><?= $pdoOk ? '✓ فعال' : '✕ غیرفعال' ?></span></li>
        <li><span>افزونه PDO MySQL (پیشنهادی برای cPanel)</span><span class="<?= $mysqlOk ? 'req-ok' : 'req-fail' ?>"><?= $mysqlOk ? '✓ فعال' : '— غیرفعال' ?></span></li>
        <li><span>افزونه PDO SQLite (گزینه ساده بدون دیتابیس جدا)</span><span class="<?= $sqliteOk ? 'req-ok' : 'req-fail' ?>"><?= $sqliteOk ? '✓ فعال' : '— غیرفعال' ?></span></li>
        <li><span>افزونه mbstring (برای پشتیبانی کامل از فارسی)</span><span class="<?= $mbOk ? 'req-ok' : 'req-fail' ?>"><?= $mbOk ? '✓ فعال' : '⚠ توصیه می‌شود' ?></span></li>
        <li><span>دسترسی نوشتن به پوشه ریشه (برای ساخت config.php)</span><span class="<?= $writable ? 'req-ok' : 'req-fail' ?>"><?= $writable ? '✓ بله' : '✕ خیر' ?></span></li>
        <li><span>دسترسی نوشتن به پوشه storage</span><span class="<?= $storageOk ? 'req-ok' : 'req-fail' ?>"><?= $storageOk ? '✓ بله' : '✕ خیر' ?></span></li>
    </ul>

    <?php if (!$canContinue): ?>
        <div class="alert alert-danger" style="margin-top:16px">پیش‌نیازهای لازم برآورده نشده است. در cPanel از «Select PHP Version» گزینه‌های <strong>pdo_mysql</strong> و <strong>mbstring</strong> را فعال کنید و مجدداً تلاش نمایید.</div>
    <?php else: ?>
    <form method="post" style="margin-top:20px">
        <h3>نوع دیتابیس را انتخاب کنید</h3>
        <div class="form-grid" style="margin-top:12px">
            <label class="check-pill" style="padding:14px;align-items:flex-start">
                <input type="radio" name="driver" value="mysql"<?= $mysqlOk ? ' checked' : ' disabled' ?>>
                <span><strong>MySQL / MariaDB</strong><br><small class="cell-sub">پیشنهادی برای cPanel و هاست‌های اشتراکی</small></span>
            </label>
            <label class="check-pill" style="padding:14px;align-items:flex-start">
                <input type="radio" name="driver" value="sqlite"<?= $sqliteOk ? '' : ' disabled' ?>>
                <span><strong>SQLite (فایل‌محور)</strong><br><small class="cell-sub">بدون نیاز به ایجاد دیتابیس جدا؛ مناسب برای تست یا باشگاه‌های کوچک</small></span>
            </label>
        </div>
        <div class="install-footer"><span></span><button class="btn btn-primary" type="submit">ادامه به تنظیمات دیتابیس ←</button></div>
    </form>
    <?php endif; ?>
    <?php
    install_footer();
    exit;
}

/* ------------------------------- step 2 --------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 2) {
    $driver = $wizard['driver'] ?? 'mysql';
    $prefix = clean(post('db_prefix', 'gym_'));
    if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,19}$/', $prefix)) {
        $error = 'پیشوند جداول باید با حرف لاتین شروع شود و فقط شامل حروف، اعداد و underscore باشد (حداکثر ۲۰ کاراکتر).';
    }
    if (!$error) {
        if ($driver === 'sqlite') {
            $relPath = clean(post('sqlite_path', 'storage/gym.sqlite')) ?: 'storage/gym.sqlite';
            $cfg = [
                'db_driver' => 'sqlite', 'db_sqlite_path' => $relPath,
                'db_prefix' => $prefix, 'db_host' => '', 'db_port' => '',
                'db_name' => '', 'db_user' => '', 'db_pass' => '',
                'app_url' => '', 'timezone' => 'Asia/Tehran', 'debug' => false,
            ];
            try {
                $pdo = db_connect($cfg);
                $wizard['db'] = $cfg;
                $_SESSION['install_wizard'] = $wizard;
                redirect(base_url() . 'install/index.php?step=3');
            } catch (Throwable $e) {
                $error = 'نمی‌توان به فایل SQLite دسترسی نوشت داشت: ' . $e->getMessage();
            }
        } else {
            $host = clean(post('db_host', 'localhost'));
            $port = clean(post('db_port', '3306')) ?: '3306';
            $dbName = clean(post('db_name'));
            $dbUser = clean(post('db_user'));
            $dbPass = (string) post('db_pass');
            $createDb = post('create_db') === '1';
            $cfg = [
                'db_driver' => 'mysql', 'db_host' => $host, 'db_port' => $port,
                'db_name' => $dbName, 'db_user' => $dbUser, 'db_pass' => $dbPass,
                'db_prefix' => $prefix, 'db_sqlite_path' => 'storage/gym.sqlite',
                'app_url' => '', 'timezone' => 'Asia/Tehran', 'debug' => false,
            ];
            try {
                $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
                $rootPdo = new PDO('mysql:host=' . $host . ';port=' . $port . ';charset=utf8mb4', $dbUser, $dbPass, $opts);
                if ($dbName === '') {
                    throw new RuntimeException('نام دیتابیس را وارد کنید.');
                }
                $safeName = str_replace('`', '', $dbName);
                $exists = $rootPdo->query('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ' . $rootPdo->quote($dbName))->fetchColumn();
                if (!$exists) {
                    if (!$createDb) {
                        throw new RuntimeException('دیتابیس «' . $dbName . '» یافت نشد. آن را در cPanel بسازید یا گزینه «ایجاد خودکار دیتابیس» را انتخاب کنید.');
                    }
                    $rootPdo->exec('CREATE DATABASE `' . $safeName . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                }
                $testPdo = db_connect($cfg);
                $testPdo->query('SELECT 1')->fetchColumn();
                $wizard['db'] = $cfg;
                $_SESSION['install_wizard'] = $wizard;
                redirect(base_url() . 'install/index.php?step=3');
            } catch (Throwable $e) {
                $error = 'اتصال به دیتابیس ناموفق بود: ' . $e->getMessage();
            }
        }
    }
}

if ($step === 2) {
    $driver = $wizard['driver'] ?? 'mysql';
    install_header(2, 'تنظیمات دیتابیس');
    if ($error !== '') echo '<div class="alert alert-danger">' . e($error) . '</div>';
    ?>
    <h2>اطلاعات اتصال دیتابیس</h2>
    <p class="page-sub" style="margin-bottom:18px"><?= $driver === 'mysql'
        ? 'در cPanel از بخش «MySQL Databases» دیتابیس و کاربر بسازید و اطلاعات آن را اینجا وارد کنید.'
        : 'یک فایل دیتابیس در پوشه storage ایجاد می‌شود؛ نیازی به ساخت دیتابیس در cPanel نیست.' ?></p>
    <form method="post" class="form-grid">
        <?php if ($driver === 'mysql'): ?>
            <div class="field"><label>میزبان دیتابیس <span class="req">*</span></label><input type="text" name="db_host" dir="ltr" required value="<?= e(post('db_host', 'localhost')) ?>"></div>
            <div class="field"><label>پورت</label><input type="text" name="db_port" dir="ltr" value="<?= e(post('db_port', '3306')) ?>"></div>
            <div class="field"><label>نام دیتابیس <span class="req">*</span></label><input type="text" name="db_name" dir="ltr" required value="<?= e(post('db_name')) ?>" placeholder="مثلاً: cpaneluser_gym"></div>
            <div class="field"><label>کاربر دیتابیس <span class="req">*</span></label><input type="text" name="db_user" dir="ltr" required value="<?= e(post('db_user')) ?>"></div>
            <div class="field"><label>رمز عبور دیتابیس</label><input type="password" name="db_pass" dir="ltr" value="<?= e(post('db_pass')) ?>"></div>
            <div class="field"><label class="check-pill" style="margin-top:22px"><input type="checkbox" name="create_db" value="1"> ایجاد دیتابیس اگر وجود ندارد</label></div>
        <?php else: ?>
            <div class="field full"><label>مسیر فایل دیتابیس (نسبت به پوشه سامانه)</label><input type="text" name="sqlite_path" dir="ltr" value="<?= e(post('sqlite_path', 'storage/gym.sqlite')) ?>"></div>
        <?php endif; ?>
        <div class="field"><label>پیشوند جداول</label><input type="text" name="db_prefix" dir="ltr" value="<?= e(post('db_prefix', 'gym_')) ?>" placeholder="gym_"></div>
        <div class="field"><span class="hint">استفاده از پیشوند به شما اجازه می‌دهد چند سامانه را در یک دیتابیس نصب کنید.</span></div>
        <div class="field full"><div class="install-footer">
            <a class="btn btn-secondary" href="<?= e(base_url() . 'install/index.php?step=1') ?>">← مرحله قبل</a>
            <button class="btn btn-primary" type="submit">تست اتصال و ادامه ←</button>
        </div></div>
    </form>
    <?php
    install_footer();
    exit;
}

/* ------------------------------- step 3 --------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 3) {
    $admin = [
        'full_name' => clean(post('admin_name')),
        'username'  => clean(post('admin_username')),
        'password'  => (string) post('admin_password'),
    ];
    $club = [
        'club_name'     => clean(post('club_name')) ?: 'باشگاه ورزشی من',
        'club_subtitle' => clean(post('club_subtitle')),
        'club_phone'    => clean(post('club_phone')),
        'club_address'  => clean(post('club_address')),
        'club_email'    => clean(post('club_email')),
    ];
    $demo = post('demo') === '1';
    if ($admin['full_name'] === '') $error = 'نام مدیر را وارد کنید.';
    elseif (strlen($admin['username']) < 4) $error = 'نام کاربری مدیر حداقل ۴ کاراکتر باشد.';
    elseif (strlen($admin['password']) < 8) $error = 'رمز عبور مدیر حداقل ۸ کاراکتر باشد.';
    elseif ($admin['password'] !== (string) post('admin_password_confirm')) $error = 'تکرار رمز عبور مطابقت ندارد.';
    if (!$error) {
        $wizard['admin'] = $admin;
        $wizard['club'] = $club;
        $wizard['demo'] = $demo;
        $_SESSION['install_wizard'] = $wizard;
        redirect(base_url() . 'install/index.php?step=4');
    }
}

if ($step === 3) {
    install_header(3, 'حساب مدیر و باشگاه');
    if ($error !== '') echo '<div class="alert alert-danger">' . e($error) . '</div>';
    ?>
    <h2>اطلاعات باشگاه و حساب مدیر</h2>
    <p class="page-sub" style="margin-bottom:18px">حساب مدیر دارای دسترسی کامل به تمام بخش‌های سامانه است.</p>
    <form method="post">
        <div class="form-grid">
            <div class="field"><label>نام باشگاه <span class="req">*</span></label><input type="text" name="club_name" value="<?= e(post('club_name', 'باشگاه ورزشی من')) ?>"></div>
            <div class="field"><label>تلفن باشگاه</label><input type="tel" name="club_phone" dir="ltr" value="<?= e(post('club_phone')) ?>"></div>
            <div class="field full"><label>نشانی باشگاه</label><input type="text" name="club_address" value="<?= e(post('club_address')) ?>"></div>
            <div class="field full"><label>شعار / توضیح کوتاه</label><input type="text" name="club_subtitle" value="<?= e(post('club_subtitle')) ?>"></div>
        </div>
        <hr style="border:0;border-top:1px solid var(--border);margin:22px 0">
        <div class="form-grid">
            <div class="field"><label>نام و نام خانوادگی مدیر <span class="req">*</span></label><input type="text" name="admin_name" required value="<?= e(post('admin_name')) ?>"></div>
            <div class="field"><label>نام کاربری مدیر <span class="req">*</span></label><input type="text" name="admin_username" dir="ltr" required value="<?= e(post('admin_username', 'admin')) ?>"></div>
            <div class="field"><label>رمز عبور (حداقل ۸ کاراکتر) <span class="req">*</span></label><input type="password" name="admin_password" dir="ltr" required></div>
            <div class="field"><label>تکرار رمز عبور <span class="req">*</span></label><input type="password" name="admin_password_confirm" dir="ltr" required></div>
        </div>
        <div style="margin-top:18px">
            <label class="check-pill"><input type="checkbox" name="demo" value="1"<?= post('demo') === '1' ? ' checked' : '' ?>> بارگذاری داده نمونه (رشته‌ها، مربیان، ورزشکاران، کلاس‌ها و روند پیشرفت برای آشنایی)</label>
        </div>
        <div class="install-footer">
            <a class="btn btn-secondary" href="<?= e(base_url() . 'install/index.php?step=2') ?>">← مرحله قبل</a>
            <button class="btn btn-primary" type="submit">شروع نصب ←</button>
        </div>
    </form>
    <?php
    install_footer();
    exit;
}

/* ------------------------------- step 4 --------------------------------- */
if ($step === 4) {
    if (empty($wizard['db']) || empty($wizard['admin'])) {
        redirect(base_url() . 'install/index.php?step=1');
    }
    install_header(4, 'تکمیل نصب');
    $cfg = $wizard['db'];
    $admin = $wizard['admin'];
    $club = $wizard['club'] ?? [];
    $demo = !empty($wizard['demo']);
    $success = false;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('confirm') === '1') {
        try {
            $GLOBALS['DB_PREFIX_OVERRIDE'] = $cfg['db_prefix'];
            $pdo = db_connect($cfg);
            $GLOBALS['__db'] = $pdo;
            install_schema($pdo, $cfg['db_driver'], $cfg['db_prefix']);
            $settings = array_merge(default_settings(), $club, ['demo_mode' => $demo ? '1' : '0']);
            foreach ($settings as $k => $val) {
                save_setting($k, (string) $val);
            }
            if ($demo) {
                seed_demo_data($admin);
            } else {
                seed_admin_user($admin);
            }
            $export = var_export($cfg, true);
            $content = "<?php\n/**\n * تنظیمات سامانه مدیریت باشگاه — ساخته‌شده توسط ویزارد نصب\n * تاریخ: " . now() . "\n */\nreturn " . $export . ";\n";
            if (!file_put_contents($configFile, $content, LOCK_EX)) {
                throw new RuntimeException('امکان نوشتن فایل config.php وجود ندارد. دسترسی پوشه سامانه را به 755 تنظیم کنید.');
            }
            file_put_contents($lockFile, 'installed at ' . now() . "\n", LOCK_EX);
            $success = true;
            unset($_SESSION['install_wizard']);
        } catch (Throwable $e) {
            $error = 'خطا در هنگام نصب: ' . $e->getMessage();
        }
    }

    if ($success) {
        ?>
        <div class="alert alert-success">نصب با موفقیت تکمیل شد! 🎉</div>
        <p>جداول دیتابیس ساخته شدند و حساب مدیر ایجاد گردید. اکنون می‌توانید وارد پنل شوید.</p>
        <div class="info-list" style="margin:18px 0">
            <div class="info-item"><small>نام کاربری مدیر</small><strong dir="ltr"><?= e($admin['username']) ?></strong></div>
            <div class="info-item"><small>نام باشگاه</small><strong><?= e($club['club_name'] ?? 'باشگاه ورزشی من') ?></strong></div>
        </div>
        <?php if ($demo): ?>
            <div class="alert alert-info">داده نمونه بارگذاری شد. حساب‌های آزمایشی: <code>coach1</code> / <code>Coach@1234</code> و <code>athlete1</code> / <code>Athlete@1234</code></div>
        <?php endif; ?>
        <div class="alert alert-warning">برای امنیت بیشتر، پس از ورود، پوشه <code>install</code> را از روی هاست حذف کنید (ویزارد نصب به‌صورت خودکار قفل شده است).</div>
        <a class="btn btn-primary" href="<?= e(base_url() . 'index.php?page=login') ?>">ورود به سامانه ←</a>
        <?php
    } else {
        if ($error !== '') echo '<div class="alert alert-danger">' . e($error) . '</div>';
        ?>
        <h2>آماده برای نصب</h2>
        <p class="page-sub">با فشردن دکمه زیر، جداول دیتابیس ساخته شده، تنظیمات ذخیره و حساب مدیر ایجاد می‌شود.</p>
        <div class="info-list" style="margin:18px 0">
            <div class="info-item"><small>درایور دیتابیس</small><strong><?= e(strtoupper($cfg['db_driver'])) ?></strong></div>
            <div class="info-item"><small>پیشوند جداول</small><strong dir="ltr"><?= e($cfg['db_prefix']) ?></strong></div>
            <div class="info-item"><small>حساب مدیر</small><strong dir="ltr"><?= e($admin['username']) ?></strong></div>
            <div class="info-item"><small>داده نمونه</small><strong><?= $demo ? 'بله' : 'خیر' ?></strong></div>
        </div>
        <form method="post">
            <input type="hidden" name="confirm" value="1">
            <div class="install-footer">
                <a class="btn btn-secondary" href="<?= e(base_url() . 'install/index.php?step=3') ?>">← مرحله قبل</a>
                <button class="btn btn-primary" type="submit">نصب نهایی سامانه</button>
            </div>
        </form>
        <?php
    }
    install_footer();
    exit;
}

redirect(base_url() . 'install/index.php?step=1');
