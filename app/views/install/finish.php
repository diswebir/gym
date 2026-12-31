<?php
/** مرحله ۴ نصب: پایان */
$steps = array(1 => 'بررسی پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'حساب مدیر', 4 => 'پایان');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب سامانه مدیریت باشگاه — پایان</title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
</head>
<body>
<div class="install-wrap">
    <div class="install-container">
        <div class="install-head">
            <div class="logo">🏋️</div>
            <h1>نصب سامانه مدیریت باشگاه</h1>
            <p>در چهار مرحله ساده سامانه را روی هاست خود راه‌اندازی کنید</p>
        </div>

        <div class="steps">
            <?php foreach ($steps as $n => $label): ?>
                <div class="step <?php echo $n < 4 ? 'done' : 'active'; ?>">
                    <span class="step-num"><?php echo $n < 4 ? '✔' : '۴'; ?></span>
                    <span><?php echo e($label); ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-body text-center" style="padding:36px 24px">
                <div style="font-size:52px; margin-bottom:8px">🎉</div>
                <h2 style="margin-bottom:6px">نصب با موفقیت به پایان رسید!</h2>
                <p class="muted">سامانه مدیریت باشگاه آماده استفاده است.</p>

                <div class="alert alert-warn" style="text-align:right; margin-top:20px">
                    <span class="alert-icon">⚠</span>
                    <div>
                        <b>نکته امنیتی مهم:</b> اکنون که نصب کامل شده، بهتر است پوشه <b>app/views/install</b> و فایل
                        <b>app/installer.php</b> را از هاست حذف کنید (یا دسترسی آن‌ها را محدود کنید). همچنین فایل
                        <b>app/config.php</b> را برای دیگران قابل خواندن نگذارید (دسترسی ۶۴۴ کافی است).
                    </div>
                </div>

                <div class="alert alert-info" style="text-align:right">
                    <span class="alert-icon">ℹ</span>
                    <div>
                        ویزارد نصب به صورت خودکار غیرفعال شده است. برای ورود مجدد به ویزارد، کافی است فایل
                        <b>storage/installed.lock</b> را حذف کنید.
                    </div>
                </div>

                <a class="btn btn-primary btn-lg" href="<?php echo e(url('login')); ?>" style="margin-top:10px">ورود به سامانه ←</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
