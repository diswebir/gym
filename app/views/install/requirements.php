<?php
/** مرحله ۱ نصب: بررسی پیش‌نیازها */
$steps = array(1 => 'بررسی پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'حساب مدیر', 4 => 'پایان');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب سامانه مدیریت باشگاه — مرحله ۱</title>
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
                <div class="step <?php echo $n === 1 ? 'active' : ''; ?>">
                    <span class="step-num"><?php echo fa_num($n); ?></span>
                    <span><?php echo e($label); ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-head"><h3>مرحله ۱: بررسی پیش‌نیازهای هاست</h3></div>
            <div class="card-body">
                <ul class="check-list">
                    <?php foreach ($checks as $c): ?>
                        <li>
                            <div>
                                <div class="c-label"><?php echo e($c['label']); ?></div>
                                <div class="c-detail"><?php echo e($c['detail']); ?></div>
                            </div>
                            <?php if (!empty($c['ok'])): ?>
                                <span class="check-ok">✔ تأیید شد</span>
                            <?php elseif (!empty($c['optional'])): ?>
                                <span class="check-warn">⚠ اختیاری</span>
                            <?php else: ?>
                                <span class="check-no">✖ نیازمند اصلاح</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <?php if ($ok): ?>
                    <div class="alert alert-success" style="margin-top:16px">
                        <span class="alert-icon">✔</span>
                        <div>همه پیش‌نیازهای لازم فراهم است. می‌توانید نصب را شروع کنید.</div>
                    </div>
                    <div class="d-flex justify-between align-center" style="margin-top:12px">
                        <span class="muted small">پیشنهاد: قبل از شروع، از فایل‌های هاست نسخه پشتیبان تهیه کنید.</span>
                        <a class="btn btn-primary btn-lg" href="<?php echo e(url('install_database')); ?>">شروع نصب ←</a>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger" style="margin-top:16px">
                        <span class="alert-icon">✖</span>
                        <div>
                            برخی پیش‌نیازهای ضروری فراهم نیست. لطفاً موارد مشخص‌شده را در سی‌پنل خود اصلاح کنید
                            (مثلاً نسخه PHP را در بخش <b>Select PHP Version</b> به ۷٫۴ یا بالاتر تغییر دهید و افزونه‌های
                            <b>pdo_mysql</b> یا <b>pdo_sqlite</b> را فعال کنید)، سپس این صفحه را دوباره بارگذاری کنید.
                        </div>
                    </div>
                    <a class="btn btn-outline" href="<?php echo e(url('install')); ?>">بررسی مجدد</a>
                <?php endif; ?>
            </div>
        </div>

        <p class="text-center muted small">
            در صورت بروز مشکل، دسترسی پوشه‌های <b>app</b> و <b>storage</b> را روی ۷۵۵ قرار دهید.
        </p>
    </div>
</div>
</body>
</html>
