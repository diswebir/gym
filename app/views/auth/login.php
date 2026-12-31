<?php
/** صفحه ورود */
$error = isset($error) ? $error : null;
$clubName = isset($clubName) ? $clubName : 'سامانه مدیریت باشگاه';
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود | <?php echo e($clubName); ?></title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
</head>
<body>
<div class="auth-wrap">
    <div class="auth-card">
        <div class="brand">
            <div class="logo">🏋️</div>
            <h1><?php echo e($clubName); ?></h1>
            <p>سامانه مدیریت کلاس‌ها و ورزشکاران</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger"><span class="alert-icon">✖</span><div><?php echo e($error); ?></div></div>
        <?php endif; ?>

        <form method="post" action="<?php echo e(url('login')); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-row">
                <label>نام کاربری یا ایمیل</label>
                <input type="text" name="username" value="<?php echo e(old('username', '')); ?>" dir="ltr" autofocus autocomplete="username" required>
            </div>
            <div class="form-row">
                <label>رمز عبور</label>
                <input type="password" name="password" dir="ltr" autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn btn-primary btn-block btn-lg" style="margin-top:6px">ورود به سامانه</button>
        </form>

        <p class="text-center muted small" style="margin-top:18px; margin-bottom:0">
            دسترسی خود را فراموش کرده‌اید؟ با مدیر باشگاه تماس بگیرید.
        </p>
    </div>
</div>
</body>
</html>
