<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(($title ?? '') . ' · ' . APP_NAME) ?></title>
<link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<script src="<?= e(asset('js/theme.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="print-body">
<?php foreach (take_flashes() as $f): ?>
<p class="flash flash-<?= e($f['type']) ?> receipt-flash" role="status"><?= e($f['msg']) ?></p>
<?php endforeach; ?>
<?= $content ?>
</body>
</html>
