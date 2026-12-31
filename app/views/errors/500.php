<?php
/** صفحه خطا */
$title = 'خطای سامانه';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title); ?></title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
</head>
<body>
<div class="auth-wrap">
    <div class="auth-card text-center">
        <div style="font-size:48px">⚠️</div>
        <h1>خطایی رخ داد</h1>
        <p class="muted"><?php echo e(isset($message) ? $message : 'خطای غیرمنتظره‌ای رخ داده است.'); ?></p>
        <a class="btn btn-primary" href="<?php echo e(url('dashboard')); ?>">بازگشت</a>
    </div>
</div>
</body>
</html>
