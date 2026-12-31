<?php
/** مرحله ۳ نصب: حساب مدیر */
$steps = array(1 => 'بررسی پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'حساب مدیر', 4 => 'پایان');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب سامانه مدیریت باشگاه — مرحله ۳</title>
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
                <div class="step <?php echo $n <= 2 ? 'done' : ($n === 3 ? 'active' : ''); ?>">
                    <span class="step-num"><?php echo $n <= 2 ? '✔' : fa_num($n); ?></span>
                    <span><?php echo e($label); ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-head"><h3>مرحله ۳: اطلاعات باشگاه و حساب مدیر</h3></div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><span class="alert-icon">✖</span><div><?php echo e($error); ?></div></div>
                <?php endif; ?>

                <div class="alert alert-success">
                    <span class="alert-icon">✔</span>
                    <div>اتصال به پایگاه داده برقرار شد و جداول ساخته شدند. اکنون حساب مدیر اصلی را بسازید.</div>
                </div>

                <form method="post" action="<?php echo e(url('install_admin')); ?>">
                    <?php echo csrf_field(); ?>

                    <div class="form-row">
                        <label>نام باشگاه <span class="req">*</span></label>
                        <input type="text" name="club_name" value="<?php echo e(old('club_name', 'باشگاه ورزشی من')); ?>" required>
                        <div class="field-hint">این نام در بالای سامانه و گزارش‌ها نمایش داده می‌شود.</div>
                    </div>

                    <div class="form-grid">
                        <div class="form-row">
                            <label>نام و نام خانوادگی مدیر <span class="req">*</span></label>
                            <input type="text" name="full_name" value="<?php echo e(old('full_name', '')); ?>" required>
                        </div>
                        <div class="form-row">
                            <label>ایمیل (اختیاری)</label>
                            <input type="email" name="email" value="<?php echo e(old('email', '')); ?>" dir="ltr" placeholder="name@example.com">
                        </div>
                    </div>

                    <div class="form-row">
                        <label>نام کاربری <span class="req">*</span></label>
                        <input type="text" name="username" value="<?php echo e(old('username', 'admin')); ?>" dir="ltr" required pattern="[a-zA-Z0-9_.\-]{3,40}">
                        <div class="field-hint">فقط حروف انگلیسی، عدد و _ . - (۳ تا ۴۰ کاراکتر).</div>
                    </div>

                    <div class="form-grid">
                        <div class="form-row">
                            <label>رمز عبور <span class="req">*</span></label>
                            <input type="password" name="password" minlength="6" required dir="ltr" autocomplete="new-password">
                            <div class="field-hint">حداقل ۶ کاراکتر. رمزی قوی و غیرقابل حدس انتخاب کنید.</div>
                        </div>
                        <div class="form-row">
                            <label>تکرار رمز عبور <span class="req">*</span></label>
                            <input type="password" name="password2" minlength="6" required dir="ltr" autocomplete="new-password">
                        </div>
                    </div>

                    <div class="form-row">
                        <label class="inline-check">
                            <input type="checkbox" name="demo_data" value="1" checked>
                            چند نمونه اولیه (رشته، مربی، ورزشکار، کلاس و گزارش) برای آشنایی با سامانه ثبت شود
                        </label>
                        <div class="field-hint">این نمونه‌ها بعداً از داخل سامانه قابل حذف هستند.</div>
                    </div>

                    <div class="d-flex justify-between align-center" style="margin-top:16px">
                        <a class="btn btn-outline" href="<?php echo e(url('install_database')); ?>">→ مرحله قبل</a>
                        <button type="submit" class="btn btn-primary btn-lg">تکمیل نصب ←</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
