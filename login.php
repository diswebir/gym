<?php
require_once __DIR__ . '/app/bootstrap.php';

if (is_logged_in()) {
    redirect(url('dashboard'));
}

$error = '';
$username = '';

if (is_post()) {
    csrf_check();
    $username = trim((string) post('username'));
    $password = (string) post('password');
    if ($username === '' || $password === '') {
        $error = 'نام کاربری و رمز عبور را وارد کنید.';
    } elseif (login_rate_limited()) {
        $error = 'تعداد تلاش‌های ناموفق زیاد است. لطفاً ۱۰ دقیقه بعد دوباره امتحان کنید.';
    } elseif (attempt_login($username, $password)) {
        flash_success('خوش آمدید! ورود شما با موفقیت انجام شد.');
        redirect(url('dashboard'));
    } else {
        $error = 'نام کاربری یا رمز عبور اشتباه است.';
    }
}

$gymName = setting('gym_name', 'سامانه مدیریت باشگاه');
$logo = setting('logo', '');
$flashes = flash_pull();
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود | <?= e($gymName) ?></title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-wrap">
    <aside class="auth-aside">
        <div class="auth-brand">
            <span class="brand-logo">
                <?php if ($logo && is_file(APP_ROOT . '/storage/uploads/' . $logo)): ?>
                    <img src="storage/uploads/<?= e($logo) ?>" alt="">
                <?php else: ?>
                    <?= icon('sports') ?>
                <?php endif; ?>
            </span>
            <span>
                <strong><?= e($gymName) ?></strong>
                <small>سامانه مدیریت باشگاه</small>
            </span>
        </div>

        <div class="auth-hero">
            <h1>مدیریت حرفه‌ای باشگاه<br>در یک سامانه ساده</h1>
            <p>ثبت‌نام ورزشکاران، مدیریت کلاس‌ها، حضور و غیاب و پیگیری روند پیشرفت — همه در یک‌جا.</p>
            <ul class="auth-features">
                <li><?= icon('athletes') ?><span>پرونده کامل ورزشکاران و رشته‌های ورزشی</span></li>
                <li><?= icon('classes') ?><span>برنامه‌ریزی کلاس‌ها و ثبت‌نام سریع</span></li>
                <li><?= icon('progress') ?><span>نمودار پیشرفت جسمانی و امتیاز آمادگی</span></li>
                <li><?= icon('payments') ?><span>مدیریت شهریه و پرداخت‌ها</span></li>
            </ul>
        </div>

        <div class="auth-aside-footer">
            <span>نسخه <?= e(fa_digits(APP_VERSION)) ?></span>
            <span>سازگار با سی‌پنل</span>
        </div>
    </aside>

    <main class="auth-main">
        <div class="auth-card">
            <div class="auth-card-head">
                <span class="auth-icon"><?= icon('shield') ?></span>
                <h2>ورود به حساب کاربری</h2>
                <p>برای مدیریت باشگاه وارد شوید.</p>
            </div>

            <?php foreach ($flashes as $flash): ?>
                <div class="flash flash-<?= e($flash['type']) ?>">
                    <?= icon($flash['type'] === 'success' ? 'check' : 'info') ?>
                    <span><?= e($flash['text']) ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ($error): ?>
                <div class="flash flash-error">
                    <?= icon('alert') ?>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" class="form-stack" autocomplete="on">
                <?= csrf_field() ?>
                <label class="field">
                    <span class="field-label">نام کاربری</span>
                    <span class="input-wrap">
                        <?= icon('user') ?>
                        <input type="text" name="username" value="<?= e($username) ?>" required autofocus placeholder="مثلاً admin" autocomplete="username">
                    </span>
                </label>
                <label class="field">
                    <span class="field-label">رمز عبور</span>
                    <span class="input-wrap">
                        <?= icon('key') ?>
                        <input type="password" name="password" required placeholder="••••••••" autocomplete="current-password" data-toggle-password>
                        <button type="button" class="btn-icon input-action" data-toggle-password-btn title="نمایش رمز"><?= icon('eye') ?></button>
                    </span>
                </label>
                <button type="submit" class="btn btn-primary btn-block btn-lg"><?= icon('logout') ?> ورود به سامانه</button>
            </form>

            <p class="auth-hint">
                <?= icon('info') ?>
                <span>در صورت فراموشی رمز عبور، با مدیر سامانه تماس بگیرید.</span>
            </p>
        </div>
    </main>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
