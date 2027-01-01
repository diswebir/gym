<?php
/** @var string $content */
$u = Auth::user();
$nav = $nav ?? '';
$isAdmin = Auth::isAdmin();
$overdueCount = 0;
if ($isAdmin && !Migrator::pending()) {
    try {
        $overdueCount = (int)DB::value(
            "SELECT COUNT(DISTINCT c.athlete_id) FROM {charges} c
             LEFT JOIN (SELECT charge_id, SUM(amount) AS s FROM {payment_allocations} GROUP BY charge_id) al ON al.charge_id = c.id
             WHERE c.status = 'open' AND c.due_date < ? AND c.amount - c.discount > COALESCE(al.s, 0)",
            [today_sql()]
        );
    } catch (Throwable $e) {
        $overdueCount = 0;
    }
}
$unread = Migrator::pending() ? 0 : Notify::unreadCount(Auth::id());
$groups = [
    'روزانه' => [
        ['dashboard', 'dashboard', 'nav.dashboard', true],
        ['kiosk', 'kiosk', 'nav.kiosk', true],
        ['classes', 'classes', 'nav.classes', true],
        ['schedule', 'schedule', 'nav.schedule', true],
        ['athletes', 'athletes', 'nav.athletes', true],
    ],
    'مالی' => [
        ['finance', 'finance', 'nav.finance', $isAdmin],
        ['transactions', 'pay/transactions', 'nav.transactions', $isAdmin],
        ['reports', 'reports', 'nav.reports', $isAdmin],
        ['analytics', 'analytics', 'nav.analytics', $isAdmin],
        ['sms', 'sms', 'nav.sms', $isAdmin],
    ],
    'مدیریت باشگاه' => [
        ['plans', 'plans', 'nav.plans', $isAdmin],
        ['enrollments', 'enrollments', 'nav.enrollments', $isAdmin],
        ['sports', 'sports', 'nav.sports', $isAdmin],
        ['coaches', 'coaches', 'nav.coaches', $isAdmin],
        ['users', 'users', 'nav.users', $isAdmin],
        ['settings', 'settings', 'nav.settings', $isAdmin],
    ],
    'داده و امنیت' => [
        ['backup', 'backup', 'nav.backup', $isAdmin],
        ['audit', 'audit', 'nav.audit', $isAdmin],
    ],
];
$bottom = $isAdmin
    ? [['dashboard', 'dashboard', 'پیشخوان'], ['athletes', 'athletes', 'ورزشکاران'], ['classes', 'classes', 'کلاس‌ها'], ['finance', 'finance', 'مالی']]
    : [['dashboard', 'dashboard', 'پیشخوان'], ['classes', 'classes', 'کلاس‌ها'], ['athletes', 'athletes', 'ورزشکاران'], ['account', 'account', 'حساب من']];
$todayJ = Jdate::longFromSql(today_sql());
$weekday = t('day.' . Jdate::weekdayIndex(today_sql()));
$crumbs = $crumbs ?? [];
$flashes = take_flashes();
$icons = ['success' => 'check', 'error' => 'alert', 'info' => 'info'];
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' . APP_NAME : APP_NAME) ?></title>
<link rel="preload" href="<?= e(asset('fonts/Vazirmatn-Regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(asset('fonts/Vazirmatn-Bold.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="manifest" href="<?= e(url('pwa/manifest', ['app' => 'staff'])) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('img/icon-192.png')) ?>">
<meta name="theme-color" content="#0b2a21">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/datepicker.js')) ?>" defer></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body data-sw="<?= e(BASE_URL . 'sw.js') ?>" data-notify="<?= e(url('notifications/count')) ?>">
<div class="loadbar" aria-hidden="true"></div>
<a class="skip-link" href="#main">پرش به محتوای اصلی</a>
<div class="shell">
  <aside class="sidebar" id="sidebar" aria-label="منوی اصلی">
    <div class="brand">
      <span class="brand-mark" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span>
      <span class="brand-text">
        <strong><?= e(APP_NAME) ?></strong>
        <small>مدیریت باشگاه</small>
      </span>
    </div>
    <nav>
      <?php foreach ($groups as $gLabel => $items):
        $items = array_filter($items, static fn($i) => $i[3]);
        if (!$items) { continue; } ?>
      <div class="nav-group">
        <span class="nav-group-label" id="ng-<?= e(md5($gLabel)) ?>"><?= e($gLabel) ?></span>
        <ul class="nav-list" aria-labelledby="ng-<?= e(md5($gLabel)) ?>">
          <?php foreach ($items as [$key, $route, $label]): ?>
          <li><a href="<?= e(url($route)) ?>" class="nav-link<?= $nav === $key ? ' is-active' : '' ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e(t($label)) ?></span><?php if ($key === 'finance' && $overdueCount > 0): ?><span class="nav-count" title="ورزشکار با بدهی معوق"><?= efa($overdueCount) ?><span class="sr-only"> ورزشکار بدهی معوق دارند</span></span><?php endif; ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <a class="me" href="<?= e(url('account')) ?>"<?= $nav === 'account' ? ' aria-current="page"' : '' ?>>
        <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($u['full_name'] ?? '')) ?></span>
        <span><strong><?= e($u['full_name'] ?? '') ?></strong><small><?= e(t('role.' . ($u['role'] ?? 'coach'))) ?></small></span>
      </a>
      <button type="button" class="icon-btn" data-theme-toggle aria-label="تغییر حالت روشن و تیره" title="حالت روشن / تیره"><?= icon('theme') ?></button>
      <form method="post" action="<?= e(url('auth/logout')) ?>">
        <?= csrf_field() ?>
        <button type="submit" class="icon-btn" aria-label="<?= e(t('nav.logout')) ?>" title="<?= e(t('nav.logout')) ?>"><?= icon('logout') ?></button>
      </form>
    </div>
  </aside>
  <div class="sidebar-scrim" data-nav-close hidden></div>

  <div class="main-col">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="باز کردن منو"><?= icon('menu') ?></button>
      <div class="page-head">
        <?php if ($crumbs): ?>
        <ol class="crumbs" aria-label="مسیر صفحه">
          <?php foreach ($crumbs as [$cl, $cu]): ?><li><a href="<?= e($cu) ?>"><?= e($cl) ?></a></li><?php endforeach; ?>
        </ol>
        <?php endif; ?>
        <h1 class="page-title"><?= e($title ?? '') ?></h1>
      </div>
      <div class="topbar-tools">
        <form method="get" action="<?= e(url('')) ?>" class="quick-search" role="search" data-live-search="<?= e(url('search', ['format' => 'json'])) ?>">
          <input type="hidden" name="r" value="search">
          <?= icon('search') ?>
          <label class="sr-only" for="qs">جستجو در ورزشکاران، کلاس‌ها<?= $isAdmin ? ' و مربیان' : '' ?></label>
          <input id="qs" name="q" type="search" placeholder="جستجو: نام، کد ملی، موبایل، کلاس…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="qs-list" aria-autocomplete="list" value="<?= e(($nav ?? '') === 'search' ? ($q ?? '') : '') ?>">
          <ul id="qs-list" class="qs-list" role="listbox" hidden></ul>
        </form>
        <a class="icon-btn search-btn" href="<?= e(url('search')) ?>" aria-label="جستجو"><?= icon('search') ?></a>
        <a class="icon-btn bell<?= $nav === 'notifications' ? ' is-active' : '' ?>" href="<?= e(url('notifications')) ?>" data-bell aria-label="اعلان‌ها<?= $unread ? ' (' . e(fa((string)$unread)) . ' خوانده‌نشده)' : '' ?>" title="اعلان‌ها"><?= icon('bell') ?><span class="bell-count num" data-bell-count<?= $unread ? '' : ' hidden' ?>><?= $unread > 99 ? '۹۹+' : efa($unread) ?></span></a>
        <p class="today"><strong><?= e($weekday) ?></strong><?= e(fa($todayJ)) ?></p>
      </div>
    </header>
    <main id="main" class="content" tabindex="-1">
      <?= $content ?>
    </main>
    <footer class="app-foot"><span><?= e(APP_NAME) ?></span><span>نسخه <?= efa(APP_VERSION) ?></span></footer>
  </div>
</div>

<nav class="bottom-nav" aria-label="ناوبری سریع">
  <?php foreach ($bottom as [$key, $route, $label]): ?>
  <a href="<?= e(url($route)) ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span><?php if ($key === 'finance' && $overdueCount > 0): ?><span class="nav-count" aria-hidden="true"><?= efa($overdueCount) ?></span><?php endif; ?></a>
  <?php endforeach; ?>
  <button type="button" data-nav-toggle aria-controls="sidebar" aria-expanded="false"><?= icon('more') ?><span>بیشتر</span></button>
</nav>

<div class="toast-region" aria-live="polite">
  <?php foreach ($flashes as $f): $type = in_array($f['type'], ['success', 'error', 'info'], true) ? $f['type'] : 'info'; ?>
  <div class="toast flash flash-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>" data-toast="<?= e($type) ?>">
    <span class="toast-icon" aria-hidden="true"><?= icon($icons[$type]) ?></span>
    <span><?= e($f['msg']) ?></span>
    <button type="button" class="toast-close" aria-label="بستن پیام" data-toast-close><?= icon('x') ?></button>
  </div>
  <?php endforeach; ?>
</div>

<dialog class="dialog" id="confirm-dialog" aria-labelledby="confirm-title" aria-describedby="confirm-text">
  <form method="dialog">
    <div class="dialog-body">
      <span class="dialog-icon" aria-hidden="true"><?= icon('alert') ?></span>
      <div><h2 id="confirm-title">آیا مطمئن هستید؟</h2><p id="confirm-text"></p></div>
    </div>
    <div class="dialog-actions">
      <button type="submit" value="cancel" class="btn" data-dialog-cancel>انصراف</button>
      <button type="submit" value="ok" class="btn btn-danger" data-dialog-ok>تأیید</button>
    </div>
  </form>
</dialog>

<dialog class="dialog dialog-wide" id="form-dialog" aria-labelledby="form-dialog-title">
  <div class="dialog-head">
    <div><h2 id="form-dialog-title"></h2><p id="form-dialog-text" hidden></p></div>
    <button type="button" class="icon-btn" data-dialog-close aria-label="بستن"><?= icon('x') ?></button>
  </div>
  <div data-dialog-slot></div>
</dialog>
</body>
</html>
