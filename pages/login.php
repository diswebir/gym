<?php
/** ورود به سامانه */

if (get('action') === 'logout') {
    logout_user();
    flash('با موفقیت خارج شدید.', 'info');
    redirect(url('login'));
}

if (current_user()) {
    redirect(url('dashboard'));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    [$ok, $message] = login_user((string) post('username'), (string) post('password'));
    if ($ok) {
        $next = (string) post('next', '');
        $base = base_url();
        if ($next === '' || strpos($next, $base) !== 0 || strpos($next, '//') !== false) {
            $next = url('dashboard');
        }
        flash('خوش آمدید، ' . current_user()['full_name']);
        redirect($next);
    }
    $error = $message;
}
$clubName = setting('club_name', 'باشگاه ورزشی من');
$nextUrl = (string) get('next', '');
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>ورود | <?= e($clubName) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-page">
<div class="auth-card">
    <div class="auth-brand">
        <span class="brand-mark">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 9v6M7 7v10M17 7v10M20 9v6M7 12h10"/></svg>
        </span>
        <div>
            <strong><?= e($clubName) ?></strong>
            <small>سامانه مدیریت باشگاه ورزشی</small>
        </div>
    </div>

    <h1>ورود به پنل</h1>
    <p class="lead">برای دسترسی به برنامه‌ها و اطلاعات باشگاه، وارد شوید.</p>

    <?= render_flashes() ?>
    <?php if ($error !== ''): ?>
        <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="on">
        <?= csrf_field() ?>
        <input type="hidden" name="next" value="<?= e($nextUrl) ?>">
        <div class="field">
            <label for="username">نام کاربری <span class="req">*</span></label>
            <input id="username" name="username" type="text" required autofocus autocomplete="username" value="<?= e(post('username')) ?>">
        </div>
        <div class="field">
            <label for="password">رمز عبور <span class="req">*</span></label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary btn-block" type="submit">ورود به سامانه</button>
    </form>

    <?php if (setting('demo_mode') === '1'): ?>
        <div class="demo-box">
            <strong>حساب‌های آزمایشی (داده نمونه):</strong><br>
            مدیر: <code>admin</code> / <code>Admin@1234</code><br>
            مربی: <code>coach1</code> / <code>Coach@1234</code><br>
            ورزشکار: <code>athlete1</code> / <code>Athlete@1234</code>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
