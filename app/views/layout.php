<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#14251e">
    <title><?= e($title) ?> | <?= e(setting_get('gym_name', 'باشگاه من')) ?></title>
    <link rel="icon" href="favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body>
<svg class="svg-sprite" aria-hidden="true" xmlns="http://www.w3.org/2000/svg">
    <symbol id="i-dashboard" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="2"/><rect x="14" y="3" width="7" height="7" rx="2"/><rect x="3" y="14" width="7" height="7" rx="2"/><rect x="14" y="14" width="7" height="7" rx="2"/></symbol>
    <symbol id="i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
    <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/></symbol>
    <symbol id="i-coach" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2M18 4l2 2 4-4"/></symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M16 3v4M8 3v4M3 11h18M8 15h.01M12 15h.01M16 15h.01M8 18h.01M12 18h.01"/></symbol>
    <symbol id="i-activity" viewBox="0 0 24 24"><path d="M3 12h4l3-8 4 16 3-8h4"/></symbol>
    <symbol id="i-settings" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .34 1.88l.06.06-2.83 2.83-.06-.06a1.7 1.7 0 0 0-1.88-.34 1.7 1.7 0 0 0-1 1.55V21h-4v-.08a1.7 1.7 0 0 0-1-1.55 1.7 1.7 0 0 0-1.88.34l-.06.06-2.83-2.83.06-.06A1.7 1.7 0 0 0 4.6 15a1.7 1.7 0 0 0-1.55-1H3v-4h.08a1.7 1.7 0 0 0 1.55-1 1.7 1.7 0 0 0-.34-1.88l-.06-.06 2.83-2.83.06.06A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.55V3h4v.08a1.7 1.7 0 0 0 1 1.55 1.7 1.7 0 0 0 1.88-.34l.06-.06 2.83 2.83-.06.06A1.7 1.7 0 0 0 19.4 9c.12.6.65 1.03 1.27 1.03H21v4h-.08A1.7 1.7 0 0 0 19.4 15Z"/></symbol>
    <symbol id="i-logout" viewBox="0 0 24 24"><path d="M10 17l5-5-5-5M15 12H3M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/></symbol>
    <symbol id="i-plus" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></symbol>
    <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></symbol>
    <symbol id="i-edit" viewBox="0 0 24 24"><path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></symbol>
    <symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18M8 6V4h8v2M19 6l-1 15H6L5 6M10 11v5M14 11v5"/></symbol>
    <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></symbol>
    <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M19 12H5M12 19l-7-7 7-7"/></symbol>
    <symbol id="i-clock" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
    <symbol id="i-x" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></symbol>
    <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
    <symbol id="i-download" viewBox="0 0 24 24"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></symbol>
    <symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></symbol>
    <symbol id="i-medal" viewBox="0 0 24 24"><circle cx="12" cy="14" r="6"/><path d="m8 2 2 6M16 2l-2 6M12 11v6M9 14h6"/></symbol>
    <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.9a2 2 0 0 1-.5 2.1L8.1 9.9a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.9.6 2.9.7a2 2 0 0 1 1.7 2Z"/></symbol>
    <symbol id="i-note" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/></symbol>
</svg>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <a href="<?= e(url('dashboard')) ?>" class="brand-link">
                <span class="brand-mark"><svg class="icon"><use href="#i-activity"></use></svg></span>
                <span><strong><?= e(setting_get('gym_name', 'باشگاه من')) ?></strong><small><?= e(setting_get('gym_tagline', 'مدیریت هوشمند باشگاه')) ?></small></span>
            </a>
            <button class="sidebar-close icon-button" type="button" data-sidebar-close aria-label="بستن منو"><svg class="icon"><use href="#i-x"></use></svg></button>
        </div>
        <nav class="side-nav" aria-label="منوی اصلی">
            <span class="nav-caption">مدیریت باشگاه</span>
            <?php $route = trim((string)($_GET['r'] ?? 'dashboard'), '/'); ?>
            <a class="nav-item <?= $route === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard')) ?>"><svg class="icon"><use href="#i-dashboard"></use></svg><span>داشبورد</span></a>
            <a class="nav-item <?= str_starts_with($route, 'athlete') || $route === 'athletes' || $route === 'export_athletes' ? 'active' : '' ?>" href="<?= e(url('athletes')) ?>"><svg class="icon"><use href="#i-users"></use></svg><span>ورزشکاران</span></a>
            <a class="nav-item <?= str_starts_with($route, 'discipline') ? 'active' : '' ?>" href="<?= e(url('disciplines')) ?>"><svg class="icon"><use href="#i-layers"></use></svg><span>رشته‌های ورزشی</span></a>
            <a class="nav-item <?= str_starts_with($route, 'coach') ? 'active' : '' ?>" href="<?= e(url('coaches')) ?>"><svg class="icon"><use href="#i-coach"></use></svg><span>مربیان</span></a>
            <a class="nav-item <?= str_starts_with($route, 'class') || str_starts_with($route, 'enrollment') || str_starts_with($route, 'attendance') ? 'active' : '' ?>" href="<?= e(url('classes')) ?>"><svg class="icon"><use href="#i-calendar"></use></svg><span>کلاس‌ها و ثبت‌نام</span></a>
            <span class="nav-caption nav-caption-spaced">گزارش و تنظیمات</span>
            <a class="nav-item <?= $route === 'activities' ? 'active' : '' ?>" href="<?= e(url('activities')) ?>"><svg class="icon"><use href="#i-activity"></use></svg><span>فعالیت‌های اخیر</span></a>
            <a class="nav-item <?= $route === 'settings' ? 'active' : '' ?>" href="<?= e(url('settings')) ?>"><svg class="icon"><use href="#i-settings"></use></svg><span>تنظیمات باشگاه</span></a>
        </nav>
        <div class="sidebar-footer">
            <div class="sidebar-help"><span class="help-icon"><svg class="icon"><use href="#i-medal"></use></svg></span><div><strong>باشگاهت را حرفه‌ای مدیریت کن</strong><p>همه اطلاعات در یک جا، همیشه در دسترس</p></div></div>
            <a class="logout-link" href="<?= e(url('logout')) ?>"><svg class="icon"><use href="#i-logout"></use></svg>خروج از حساب</a>
        </div>
    </aside>
    <div class="sidebar-overlay" data-sidebar-close></div>
    <main class="main-panel">
        <header class="topbar">
            <div class="topbar-right">
                <button class="icon-button menu-button" type="button" data-sidebar-open aria-label="باز کردن منو"><svg class="icon"><use href="#i-menu"></use></svg></button>
                <div><span class="topbar-kicker">پنل مدیریت</span><h1><?= e($title) ?></h1></div>
            </div>
            <div class="topbar-left">
                <span class="today-chip"><svg class="icon"><use href="#i-calendar"></use></svg><?= e(fa_date('now', 'l، Y/m/d')) ?></span>
                <div class="user-chip"><span class="avatar avatar-small"><?= initials($user['name'] ?? 'مدیر') ?></span><span><strong><?= e($user['name'] ?? 'مدیر باشگاه') ?></strong><small>مدیر سیستم</small></span></div>
            </div>
        </header>
        <div class="page-content">
            <?php foreach (get_flashes() as $flash): ?>
                <div class="flash flash-<?= e($flash['type']) ?>"><svg class="icon"><use href="#i-<?= $flash['type'] === 'success' ? 'check' : 'x' ?>"></use></svg><span><?= e($flash['message']) ?></span><button type="button" data-dismiss aria-label="بستن">×</button></div>
            <?php endforeach; ?>
            <?= $content ?>
        </div>
        <footer class="app-footer"><span><?= e(setting_get('gym_name', 'باشگاه من')) ?> · سامانه مدیریت باشگاه</span><span>ساخته‌شده برای رشد باشگاه شما</span></footer>
    </main>
</div>
<script src="<?= e(asset('app.js')) ?>"></script>
</body>
</html>
