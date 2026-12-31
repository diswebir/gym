<?php
/**
 * قالب رابط کاربری (RTL / فارسی)
 */

function nav_icon(string $key): string
{
    $paths = [
        'dashboard'   => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'athletes'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'coaches'     => '<path d="M12 2l3 6 6 1-4.5 4.5 1 6.5-5.5-3-5.5 3 1-6.5L3 9l6-1z"/>',
        'disciplines' => '<path d="M6.5 6.5h11M6.5 17.5h11M3 9v6M21 9v6M6.5 3v18M17.5 3v18M3 12h3.5M17.5 12H21"/>',
        'classes'     => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 14h3M8 18h6"/>',
        'enrollments' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
        'athlete_disc'=> '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M17 11v6M14 14h6"/>',
        'progress'    => '<path d="M3 17l6-6 4 4 8-8"/><path d="M17 7h4v4"/>',
        'settings'    => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.14.6.66 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'account'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($paths[$key] ?? $paths['dashboard']) . '</svg>';
}

function nav_items(): array
{
    $all = [
        ['dashboard',        'داشبورد',             'view_dashboard',           'dashboard',  'منوی اصلی'],
        ['athletes',         'ورزشکاران',           'view_athletes',            'athletes',   'باشگاه'],
        ['coaches',          'مربیان باشگاه',       'view_coaches',             'coaches',    'باشگاه'],
        ['disciplines',      'رشته‌های ورزشی',      'view_disciplines',         'disciplines','باشگاه'],
        ['classes',          'کلاس‌ها',             'view_classes',             'classes',    'برنامه و ثبت‌نام'],
        ['enrollments',      'ثبت‌نام کلاس‌ها',     'view_enrollments',         'enrollments','برنامه و ثبت‌نام'],
        ['athlete_disciplines', 'رشته‌های ورزشکاران', 'view_athlete_disciplines', 'athlete_disc','برنامه و ثبت‌نام'],
        ['progress',         'روند پیشرفت',         'view_progress',            'progress',   'پیگیری'],
        ['settings',         'تنظیمات باشگاه',      'view_settings',            'settings',   'سامانه'],
        ['account',          'حساب من',             'view_account',             'account',    'سامانه'],
    ];
    return array_values(array_filter($all, fn($item) => has_perm($item[2])));
}

function layout_header(string $title, string $activePage = '', string $activeTab = ''): void
{
    $user = current_user();
    $clubName = setting('club_name', 'باشگاه ورزشی من');
    $items = nav_items();
    $roleLabel = STATUS_MAP[$user['role'] ?? ''][0] ?? '';
    $initials = mb_substr(trim((string) ($user['full_name'] ?? '؟')), 0, 1, 'UTF-8');
    ?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($title) ?> | <?= e($clubName) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%230d9488'/%3E%3Cpath d='M18 26v12M24 22v20M40 22v20M46 26v12M24 32h16' stroke='white' stroke-width='5' stroke-linecap='round'/%3E%3C/svg%3E">
</head>
<body>
<div class="app-shell">
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="<?= e(url('dashboard')) ?>">
            <span class="brand-mark">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 9v6M7 7v10M17 7v10M20 9v6M7 12h10"/></svg>
            </span>
            <span class="brand-text">
                <strong><?= e($clubName) ?></strong>
                <small>سامانه مدیریت باشگاه</small>
            </span>
        </a>

        <nav class="nav">
            <div class="nav-group-label">منوی اصلی</div>
            <?php $prevGroup = null; foreach ($items as $item):
                [$page, $label, $perm, $icon, $group] = $item;
                $isActive = ($activePage === $page) || ($activeTab !== '' && $activeTab === $page);
                if ($group !== $prevGroup) {
                    if ($prevGroup !== null) { echo '<div class="nav-divider"></div>'; }
                    echo '<div class="nav-group-label">' . e($group) . '</div>';
                    $prevGroup = $group;
                }
            ?>
                <a class="nav-link<?= $isActive ? ' active' : '' ?>" href="<?= e(url($page)) ?>">
                    <?= nav_icon($icon) ?>
                    <span><?= e($label) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="version">نسخه <?= e(APP_VERSION) ?> · <?= e(setting('club_subtitle', '')) ?></div>
        </div>
    </aside>

    <div class="main-wrap">
        <header class="topbar">
            <button class="icon-btn menu-toggle" id="menuToggle" type="button" aria-label="باز کردن منو">
                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
            <div class="topbar-date"><?= e(persian_date(today())) ?></div>
            <div class="topbar-spacer"></div>
            <div class="user-chip">
                <span class="avatar"><?= e($initials) ?></span>
                <span class="user-meta">
                    <strong><?= e($user['full_name'] ?? '') ?></strong>
                    <small><?= e($roleLabel) ?></small>
                </span>
            </div>
            <a class="icon-btn logout-btn" href="<?= e(url('login', ['action' => 'logout'])) ?>" title="خروج" aria-label="خروج">
                <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5M21 12H9"/></svg>
            </a>
        </header>

        <main class="content">
            <?= render_flashes() ?>
    <?php
}

function layout_footer(): void
{
    ?>
        </main>
        <footer class="app-footer">
            <span><?= e(setting('club_name', 'باشگاه ورزشی من')) ?> — تمامی حقوق محفوظ است</span>
            <span>سامانه مدیریت باشگاه · <?= e(APP_VERSION) ?></span>
        </footer>
    </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
    <?php
}

function render_flashes(): string
{
    $html = '';
    foreach (take_flashes() as $f) {
        $html .= '<div class="alert alert-' . e($f['type']) . '" role="alert">'
            . '<span>' . e($f['message']) . '</span>'
            . '<button type="button" class="alert-close" aria-label="بستن">×</button>'
            . '</div>';
    }
    return $html;
}

function page_heading(string $title, string $subtitle = '', string $actions = ''): void
{
    echo '<div class="page-head">';
    echo '<div><h1>' . e($title) . '</h1>';
    if ($subtitle !== '') {
        echo '<p class="page-sub">' . e($subtitle) . '</p>';
    }
    echo '</div>';
    if ($actions !== '') {
        echo '<div class="page-actions">' . $actions . '</div>';
    }
    echo '</div>';
}

function empty_state(string $text, string $action = ''): void
{
    echo '<div class="empty-state">'
        . '<div class="empty-icon">∅</div>'
        . '<p>' . e($text) . '</p>'
        . ($action !== '' ? '<div>' . $action . '</div>' : '')
        . '</div>';
}

/** نوار تب‌های داخلی صفحه */
function tabs_bar(array $tabs, string $current): void
{
    echo '<div class="tabs-bar">';
    foreach ($tabs as $key => $label) {
        echo '<a class="tab' . ($current === $key ? ' active' : '') . '" href="?'
            . e(http_build_query(array_merge($_GET, ['tab' => $key, 'action' => '']))) . '">'
            . e($label) . '</a>';
    }
    echo '</div>';
}
