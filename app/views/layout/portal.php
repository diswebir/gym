<?php
/** Athlete portal shell: top bar + bottom nav on phones. @var string $content @var array $me */
$pnav = $pnav ?? '';
$items = [['home', 'portal', 'خانه', 'dashboard'], ['schedule', 'portal/schedule', 'برنامه', 'schedule'], ['attendance', 'portal/attendance', 'حضور', 'attendance'],
    ['progress', 'portal/progress', 'پیشرفت', 'chart'], ['finance', 'portal/finance', 'شهریه', 'wallet']];
$flashes = take_flashes();
$icons = ['success' => 'check', 'error' => 'alert', 'info' => 'info'];
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= e(($title ?? '') . ' · ' . APP_NAME) ?></title>
<link rel="preload" href="<?= e(asset('fonts/Vazirmatn-Bold.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="manifest" href="<?= e(url('pwa/manifest', ['app' => 'portal'])) ?>">
<link rel="apple-touch-icon" href="<?= e(asset('img/icon-192.png')) ?>">
<meta name="theme-color" content="#0b2a21">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="portal-body" data-sw="<?= e(BASE_URL . 'sw.js') ?>">
<div class="loadbar" aria-hidden="true"></div>
<a class="skip-link" href="#main">پرش به محتوای اصلی</a>
<header class="portal-top">
  <div class="portal-top-in">
    <a class="portal-brand" href="<?= e(url('portal')) ?>"><span class="brand-mark" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span><span><strong><?= e(APP_NAME) ?></strong><small>پنل ورزشکار</small></span></a>
    <nav class="portal-nav" aria-label="بخش‌های پنل">
      <?php foreach ($items as [$key, $route, $label, $ic]): ?>
      <a href="<?= e(url($route)) ?>"<?= $pnav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
      <?php endforeach; ?>
    </nav>
    <div class="portal-me">
      <a class="portal-me-link" href="<?= e(url('portal/password')) ?>" title="حساب من"<?= $pnav === 'password' ? ' aria-current="page"' : '' ?>>
        <?php if (!empty($me['photo'])): ?><img class="avatar avatar-sm" src="<?= e(url('portal/photo')) ?>" alt="" width="32" height="32"><?php else: ?><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($me['first_name'] ?? '')) ?></span><?php endif; ?>
        <span class="hide-sm"><?= e(($me['first_name'] ?? '') . ' ' . ($me['last_name'] ?? '')) ?></span>
      </a>
      <button type="button" class="icon-btn" data-theme-toggle aria-label="تغییر حالت روشن و تیره" title="حالت روشن / تیره"><?= icon('theme') ?></button>
      <form method="post" action="<?= e(url('portal/logout')) ?>"><?= csrf_field() ?><button type="submit" class="icon-btn" aria-label="خروج" title="خروج"><?= icon('logout') ?></button></form>
    </div>
  </div>
</header>
<main id="main" class="portal-main" tabindex="-1">
  <h1 class="portal-title"><?= e($title ?? '') ?></h1>
  <?= $content ?>
</main>
<footer class="app-foot portal-foot"><span><?= e(APP_NAME) ?></span><span>اطلاعات این پنل فقط برای خود شماست؛ برای تغییر، با باشگاه تماس بگیرید.</span></footer>
<nav class="bottom-nav portal-bottom" aria-label="ناوبری پنل">
  <?php foreach ($items as [$key, $route, $label, $ic]): ?>
  <a href="<?= e(url($route)) ?>"<?= $pnav === $key ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><span><?= e($label) ?></span></a>
  <?php endforeach; ?>
</nav>
<div class="toast-region" aria-live="polite">
  <?php foreach ($flashes as $f): $type = in_array($f['type'], ['success', 'error', 'info'], true) ? $f['type'] : 'info'; ?>
  <div class="toast flash flash-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>" data-toast="<?= e($type) ?>">
    <span class="toast-icon" aria-hidden="true"><?= icon($icons[$type]) ?></span><span><?= e($f['msg']) ?></span>
    <button type="button" class="toast-close" aria-label="بستن پیام" data-toast-close><?= icon('x') ?></button>
  </div>
  <?php endforeach; ?>
</div>
</body>
</html>
