<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود به پنل مدیریت | <?= e(setting_get('gym_name', app_config('app')['name'] ?? 'باشگاه من')) ?></title>
    <link rel="icon" href="favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="auth-body">
<svg class="svg-sprite" aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><symbol id="i-activity" viewBox="0 0 24 24"><path d="M3 12h4l3-8 4 16 3-8h4"/></symbol><symbol id="i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></symbol><symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 11h18"/></symbol><symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol><symbol id="i-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol><symbol id="i-arrow" viewBox="0 0 24 24"><path d="M19 12H5M12 19l-7-7 7-7"/></symbol></svg>
<main class="auth-layout">
    <section class="auth-visual">
        <div class="auth-brand"><span class="brand-mark"><svg class="icon"><use href="#i-activity"></use></svg></span><span><strong><?= e(setting_get('gym_name', app_config('app')['name'] ?? 'باشگاه من')) ?></strong><small>مدیریت هوشمند باشگاه</small></span></div>
        <div class="auth-visual-copy"><span class="eyebrow light">باشگاهت، منظم‌تر از همیشه</span><h2>هر ورزشکار،<br>یک مسیر پیشرفت.</h2><p>از ثبت‌نام و برنامه کلاس‌ها تا حضور و گزارش پیشرفت، همه‌چیز را در یک پنل ساده مدیریت کن.</p><div class="auth-features"><span><svg class="icon"><use href="#i-check"></use></svg>مدیریت کامل ورزشکاران</span><span><svg class="icon"><use href="#i-check"></use></svg>برنامه منسجم کلاس‌ها</span><span><svg class="icon"><use href="#i-check"></use></svg>پیگیری حضور و پیشرفت</span></div></div>
        <div class="auth-visual-footer"><span class="pulse-dot"></span> سامانه مدیریت باشگاه · نسخه فارسی</div>
    </section>
    <section class="auth-form-side">
        <div class="auth-form-wrap">
            <div class="auth-mobile-brand"><span class="brand-mark"><svg class="icon"><use href="#i-activity"></use></svg></span><strong><?= e(setting_get('gym_name', 'باشگاه من')) ?></strong></div>
            <span class="eyebrow">خوش آمدید</span><h2>ورود به پنل مدیریت</h2><p class="auth-subtitle">برای ادامه، اطلاعات حساب مدیر باشگاه را وارد کنید.</p>
            <?php foreach (get_flashes() as $flash): ?><div class="flash flash-<?= e($flash['type']) ?>"><svg class="icon"><use href="#i-<?= $flash['type'] === 'success' ? 'check' : 'x' ?>"></use></svg><span><?= e($flash['message']) ?></span><button type="button" data-dismiss>×</button></div><?php endforeach; ?>
            <form method="post" action="<?= e(url('login')) ?>" class="auth-form">
                <?= csrf_field() ?>
                <label class="field"><span>نام کاربری</span><input type="text" name="username" value="<?= e(old('username')) ?>" placeholder="مثلاً admin" required autocomplete="username" dir="ltr"></label>
                <label class="field"><span>رمز عبور</span><input type="password" name="password" placeholder="رمز عبور خود را وارد کنید" required autocomplete="current-password" dir="ltr"></label>
                <button class="btn btn-primary btn-large btn-block" type="submit">ورود به داشبورد <svg class="icon"><use href="#i-arrow"></use></svg></button>
            </form>
            <?php if (!empty(app_config('demo_mode'))): ?><div class="demo-note"><strong>برای مشاهده نسخه نمایشی</strong><span>نام کاربری: <bdi>admin</bdi> · رمز عبور: <bdi>admin1234</bdi></span><button type="button" class="demo-fill" data-demo-fill>استفاده از حساب نمایشی</button></div><?php endif; ?>
            <p class="auth-help">مشکل در ورود دارید؟ با مدیر سیستم باشگاه تماس بگیرید.</p>
        </div>
    </section>
</main>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
