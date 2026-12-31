<?php
/** @var string $content */
$u = Auth::user();
$nav = $nav ?? '';
$isAdmin = Auth::isAdmin();
$items = [
    ['dashboard', 'dashboard', 'nav.dashboard', true],
    ['athletes', 'athletes', 'nav.athletes', true],
    ['classes', 'classes', 'nav.classes', true],
    ['enrollments', 'enrollments', 'nav.enrollments', $isAdmin],
    ['sports', 'sports', 'nav.sports', $isAdmin],
    ['coaches', 'coaches', 'nav.coaches', $isAdmin],
];
$todayJ = Jdate::longFromSql(today_sql());
$weekday = t('day.' . Jdate::weekdayIndex(today_sql()));
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? '') !== '' ? $title . ' · ' . APP_NAME : APP_NAME) ?></title>
<link rel="preload" href="<?= e(asset('fonts/Vazirmatn-Regular.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body>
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
      <ul class="nav-list">
        <?php foreach ($items as [$key, $route, $label, $show]): if (!$show) { continue; } ?>
        <li><a href="<?= e(url($route)) ?>" class="nav-link<?= $nav === $key ? ' is-active' : '' ?>"<?= $nav === $key ? ' aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e(t($label)) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
    <div class="sidebar-foot">
      <a class="me" href="<?= e(url('account')) ?>"<?= $nav === 'account' ? ' aria-current="page"' : '' ?>>
        <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($u['full_name'] ?? '')) ?></span>
        <span><strong><?= e($u['full_name'] ?? '') ?></strong><small><?= e(t('role.' . ($u['role'] ?? 'coach'))) ?></small></span>
      </a>
      <div class="sidebar-actions">
        <button type="button" class="icon-btn" data-theme-toggle aria-label="تغییر حالت روشن و تیره"><?= icon('theme') ?></button>
        <form method="post" action="<?= e(url('auth/logout')) ?>">
          <?= csrf_field() ?>
          <button type="submit" class="icon-btn" aria-label="<?= e(t('nav.logout')) ?>" title="<?= e(t('nav.logout')) ?>"><?= icon('logout') ?></button>
        </form>
      </div>
    </div>
  </aside>
  <div class="sidebar-scrim" data-nav-close hidden></div>

  <div class="main-col">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" data-nav-toggle aria-controls="sidebar" aria-expanded="false" aria-label="باز کردن منو"><?= icon('menu') ?></button>
      <h1 class="page-title"><?= e($title ?? '') ?></h1>
      <p class="today"><span><?= e($weekday) ?></span> <?= e(fa($todayJ)) ?></p>
    </header>
    <main id="main" class="content" tabindex="-1">
      <?php foreach (take_flashes() as $f): ?>
      <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['msg']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
    <footer class="app-foot">نسخه <?= efa(APP_VERSION) ?></footer>
  </div>
</div>
</body>
</html>
