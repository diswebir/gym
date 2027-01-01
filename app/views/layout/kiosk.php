<?php
/** Full-screen kiosk shell for a staff-signed-in tablet at the door. @var string $content */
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
<link rel="manifest" href="<?= e(url('pwa/manifest', ['app' => 'staff'])) ?>">
<meta name="theme-color" content="#0b2a21">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<script src="<?= e(asset('js/kiosk.js')) ?>" defer></script>
</head>
<body class="kiosk-body" data-sw="<?= e(BASE_URL . 'sw.js') ?>" data-notify="<?= e(url('notifications/count')) ?>">
<header class="kiosk-top">
  <div class="kiosk-brand"><span class="brand-mark" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span><span><strong><?= e(APP_NAME) ?></strong><small>کیوسک ورود</small></span></div>
  <p class="kiosk-clock num" aria-live="off"><strong data-clock><?= e(time_fa(date('H:i:s'))) ?></strong><small><?= e(t('day.' . Jdate::weekdayIndex(today_sql()))) ?> <?= e(jdate_long(today_sql())) ?></small></p>
  <div class="kiosk-tools">
    <button type="button" class="icon-btn" data-sound-toggle aria-pressed="true" aria-label="صدای بازخورد" title="صدا"><?= icon('volume') ?></button>
    <button type="button" class="icon-btn" data-fullscreen aria-label="تمام‌صفحه" title="تمام‌صفحه"><?= icon('expand') ?></button>
    <button type="button" class="icon-btn" data-theme-toggle aria-label="تغییر حالت روشن و تیره" title="حالت روشن / تیره"><?= icon('theme') ?></button>
    <a class="icon-btn" href="<?= e(url('dashboard')) ?>" aria-label="خروج از کیوسک" title="خروج از کیوسک"><?= icon('exit') ?></a>
  </div>
</header>
<main id="main" class="kiosk-main" tabindex="-1">
  <h1 class="sr-only"><?= e($title ?? '') ?></h1>
  <?= $content ?>
</main>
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
