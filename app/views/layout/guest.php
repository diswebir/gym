<?php $flashes = take_flashes(); ?><!doctype html>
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
<?php if (defined('BASE_URL')): ?><link rel="manifest" href="<?= e(url('pwa/manifest', ['app' => !empty($portalPitch) ? 'portal' : 'staff'])) ?>">
<meta name="theme-color" content="#0b2a21"><?php endif; ?>
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="guest"<?= defined('BASE_URL') ? ' data-sw="' . e(BASE_URL . 'sw.js') . '"' : '' ?>>
<?php if (!empty($authLayout)): ?>
<div class="auth-layout">
  <aside class="auth-aside" aria-hidden="true">
    <div class="auth-brand"><span class="brand-mark brand-mark-lg"><?= e(initials(APP_NAME)) ?></span><strong><?= e(APP_NAME) ?></strong></div>
    <?php if (!empty($portalPitch)): ?>
    <div class="auth-pitch">
      <h2>باشگاه، <em>در جیب شما</em>.</h2>
      <p>برنامه کلاس‌ها، حضور و غیاب، نمودار پیشرفت و وضعیت شهریه‌تان را هر وقت خواستید ببینید.</p>
    </div>
    <ul class="auth-facts">
      <li><strong>برنامه هفتگی</strong><span>و خبر جلسه‌های تعطیل</span></li>
      <li><strong>پیشرفت من</strong><span>وزن، امتیاز و رکوردها</span></li>
      <li><strong>رسیدها</strong><span>قابل چاپ، همیشه در دسترس</span></li>
    </ul>
    <?php else: ?>
    <div class="auth-pitch">
      <h2>باشگاه‌تان را <em>یک‌جا</em> اداره کنید.</h2>
      <p>کلاس‌ها، ورزشکاران، حضور و غیاب، پیشرفت و شهریه؛ همه در یک پنل فارسی و سریع.</p>
    </div>
    <ul class="auth-facts">
      <li><strong>حضور و غیاب</strong><span>با یک لمس برای هر جلسه</span></li>
      <li><strong>شهریه خودکار</strong><span>صورتحساب، رسید و بدهی</span></li>
      <li><strong>روند پیشرفت</strong><span>نمودار برای هر ورزشکار</span></li>
    </ul>
    <?php endif; ?>
  </aside>
  <main id="main" class="auth-main">
    <?php foreach ($flashes as $f): ?>
    <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['msg']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
  </main>
</div>
<?php else: ?>
<main id="main" class="guest-wrap">
  <div class="stack guest-stack">
  <?php foreach ($flashes as $f): ?>
  <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['msg']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
  </div>
</main>
<?php endif; ?>
</body>
</html>
