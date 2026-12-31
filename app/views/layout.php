<?php
/**
 * قالب اصلی سامانه
 * متغیرهای ورودی: $pageTitle، $activePage، $content، $pageSubtitle (اختیاری)، $pageActions (اختیاری)
 */
$pageTitle = $pageTitle ?? 'داشبورد';
$activePage = $activePage ?? 'dashboard';
$content = $content ?? '';
$pageSubtitle = $pageSubtitle ?? '';
$pageActions = $pageActions ?? '';
$user = current_user();
$gymName = setting('gym_name', 'باشگاه ورزشی');
$logo = setting('logo', '');
$flashes = flash_pull();

$navGroups = [
    'مدیریت باشگاه' => [
        ['dashboard', 'داشبورد', 'dashboard', true],
        ['athletes', 'ورزشکاران', 'athletes', true],
        ['classes', 'کلاس‌ها', 'classes', true],
        ['enrollments', 'ثبت‌نام‌ها', 'enroll', true],
        ['attendance', 'حضور و غیاب', 'attendance', true],
    ],
    'پیشرفت و مربیان' => [
        ['progress', 'روند پیشرفت', 'progress', true],
        ['coaches', 'مربیان', 'coach', !is_coach()],
        ['sports', 'رشته‌های ورزشی', 'sports', !is_coach()],
    ],
    'مالی و گزارش' => [
        ['payments', 'پرداخت‌ها', 'payments', has_cap('finance')],
        ['reports', 'گزارش‌ها', 'reports', has_cap('finance')],
    ],
    'سامانه' => [
        ['users', 'کاربران', 'users', has_cap('users')],
        ['settings', 'تنظیمات', 'settings', has_cap('settings')],
    ],
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle) ?> | <?= e($gymName) ?></title>
    <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
    <div class="sidebar-backdrop" data-sidebar-close></div>
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <span class="brand-logo">
                <?php if ($logo && is_file(APP_ROOT . '/storage/uploads/' . $logo)): ?>
                    <img src="storage/uploads/<?= e($logo) ?>" alt="">
                <?php else: ?>
                    <?= icon('sports') ?>
                <?php endif; ?>
            </span>
            <span class="brand-text">
                <strong><?= e($gymName) ?></strong>
                <small>سامانه مدیریت باشگاه</small>
            </span>
            <button type="button" class="btn-icon sidebar-close" data-sidebar-close aria-label="بستن منو"><?= icon('close') ?></button>
        </div>

        <nav class="side-nav">
            <?php foreach ($navGroups as $groupTitle => $items): ?>
                <?php
                $visible = array_filter($items, static function ($item) {
                    return $item[3];
                });
                if (!$visible) {
                    continue;
                }
                ?>
                <div class="nav-group">
                    <span class="nav-label"><?= e($groupTitle) ?></span>
                    <?php foreach ($visible as $item): ?>
                        <a class="nav-item<?= active_nav($item[0], $activePage) ?>" href="<?= e(url($item[0])) ?>">
                            <?= icon($item[2]) ?>
                            <span><?= e($item[1]) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-footer">
            <div class="user-chip">
                <?= avatar($user ?: ['first_name' => 'ک', 'last_name' => 'ا'], 'sm') ?>
                <span class="user-meta">
                    <strong><?= e($user['name'] ?? 'کاربر') ?></strong>
                    <small><?= e(role_label($user['role'] ?? 'staff')) ?></small>
                </span>
                <a class="btn-icon" href="logout.php?t=<?= e(urlencode(csrf_token())) ?>" title="خروج" data-confirm="از حساب کاربری خود خارج می‌شوید؟"><?= icon('logout') ?></a>
            </div>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <button type="button" class="btn-icon menu-toggle" data-sidebar-open aria-label="منوی اصلی"><?= icon('menu') ?></button>
            <div class="topbar-title">
                <h1><?= e($pageTitle) ?></h1>
                <?php if ($pageSubtitle): ?>
                    <p><?= e($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>

            <form class="topbar-search" action="index.php" method="get" role="search">
                <input type="hidden" name="page" value="athletes">
                <?= icon('search') ?>
                <input type="search" name="q" placeholder="جست‌وجوی ورزشکار..." value="" aria-label="جست‌وجوی ورزشکار">
            </form>

            <div class="topbar-date" title="تاریخ امروز">
                <?= icon('calendar') ?>
                <span><?= e(jdate_long(today_iso(), true)) ?></span>
            </div>

            <?php if ($pageActions): ?>
                <div class="topbar-actions"><?= $pageActions ?></div>
            <?php endif; ?>
        </header>

        <main class="content">
            <?php if ($flashes): ?>
                <div class="flash-stack">
                    <?php foreach ($flashes as $flash): ?>
                        <div class="flash flash-<?= e($flash['type']) ?>" role="status">
                            <?= icon($flash['type'] === 'success' ? 'check' : ($flash['type'] === 'error' ? 'alert' : 'info')) ?>
                            <span><?= e($flash['text']) ?></span>
                            <button type="button" class="btn-icon flash-close" aria-label="بستن"><?= icon('close') ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?= $content ?>
        </main>

        <footer class="app-footer">
            <span><?= e($gymName) ?> — سامانه مدیریت باشگاه، نسخه <?= e(fa_digits(APP_VERSION)) ?></span>
            <span class="muted">ساخته‌شده برای هاست‌های سی‌پنل · PHP <?= e(PHP_VERSION) ?></span>
        </footer>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
