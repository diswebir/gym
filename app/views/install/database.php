<?php
/** مرحله ۲ نصب: اتصال به پایگاه داده */
$steps = array(1 => 'بررسی پیش‌نیازها', 2 => 'پایگاه داده', 3 => 'حساب مدیر', 4 => 'پایان');
$driver = old('driver', $mysqlAvailable ? 'mysql' : 'sqlite');
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>نصب سامانه مدیریت باشگاه — مرحله ۲</title>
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
                <div class="step <?php echo $n === 1 ? 'done' : ($n === 2 ? 'active' : ''); ?>">
                    <span class="step-num"><?php echo $n === 1 ? '✔' : fa_num($n); ?></span>
                    <span><?php echo e($label); ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="card">
            <div class="card-head"><h3>مرحله ۲: اتصال به پایگاه داده</h3></div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><span class="alert-icon">✖</span><div><?php echo e($error); ?></div></div>
                <?php endif; ?>

                <div class="alert alert-info">
                    <span class="alert-icon">ℹ</span>
                    <div>
                        اگر این سامانه را روی هاست سی‌پنل نصب می‌کنید، ابتدا از بخش <b>MySQL Databases</b> سی‌پنل
                        یک پایگاه داده و یک کاربر بسازید و کاربر را به پایگاه داده اضافه کنید (با دسترسی ALL PRIVILEGES).
                        سپس اطلاعات آن را در این فرم وارد کنید. سرور در بیشتر هاست‌های سی‌پنل <b>localhost</b> است.
                    </div>
                </div>

                <form method="post" action="<?php echo e(url('install_database')); ?>" id="dbForm">
                    <?php echo csrf_field(); ?>

                    <div class="form-row">
                        <label>نوع پایگاه داده <span class="req">*</span></label>
                        <div class="checkbox-group" style="gap:10px">
                            <label class="chk">
                                <input type="radio" name="driver" value="mysql" <?php echo $driver === 'mysql' ? 'checked' : ''; ?> <?php echo $mysqlAvailable ? '' : 'disabled'; ?>>
                                MySQL / MariaDB <?php echo $mysqlAvailable ? '' : '(غیرفعال)'; ?>
                            </label>
                            <label class="chk">
                                <input type="radio" name="driver" value="sqlite" <?php echo $driver === 'sqlite' ? 'checked' : ''; ?> <?php echo $sqliteAvailable ? '' : 'disabled'; ?>>
                                SQLite (بدون نیاز به ساخت دیتابیس) <?php echo $sqliteAvailable ? '' : '(غیرفعال)'; ?>
                            </label>
                        </div>
                        <div class="field-hint">برای هاست سی‌پنل، MySQL توصیه می‌شود. SQLite برای نصب سریع و آزمایشی مناسب است.</div>
                    </div>

                    <div id="mysqlFields">
                        <div class="form-grid">
                            <div class="form-row">
                                <label>سرور (Host) <span class="req">*</span></label>
                                <input type="text" name="host" value="<?php echo e(old('host', 'localhost')); ?>" placeholder="localhost">
                            </div>
                            <div class="form-row">
                                <label>پورت</label>
                                <input type="number" name="port" value="<?php echo e(old('port', '3306')); ?>">
                            </div>
                        </div>
                        <div class="form-row">
                            <label>نام پایگاه داده <span class="req">*</span></label>
                            <input type="text" name="database" value="<?php echo e(old('database', '')); ?>" placeholder="مثلاً cpuser_gym" dir="ltr">
                            <div class="field-hint">در سی‌پنل معمولاً به شکل <b>نام‌کاربری_نام‌دیتابیس</b> است.</div>
                        </div>
                        <div class="form-grid">
                            <div class="form-row">
                                <label>نام کاربری <span class="req">*</span></label>
                                <input type="text" name="username" value="<?php echo e(old('username', '')); ?>" placeholder="cpuser_gymuser" dir="ltr" autocomplete="off">
                            </div>
                            <div class="form-row">
                                <label>رمز عبور</label>
                                <input type="password" name="password" value="" placeholder="رمز عبور کاربر پایگاه داده" dir="ltr" autocomplete="new-password">
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-warn" id="sqliteNote" style="display:none">
                        <span class="alert-icon">⚠</span>
                        <div>
                            در حالت SQLite، اطلاعات در فایل <b>storage/gym.sqlite</b> ذخیره می‌شود.
                            مطمئن شوید پوشه storage قابل نوشتن است. برای باشگاه واقعی، MySQL توصیه می‌شود.
                        </div>
                    </div>

                    <?php if ($lockExists): ?>
                        <div class="alert alert-warn">
                            <span class="alert-icon">⚠</span>
                            <div>فایل قفل نصب (storage/installed.lock) وجود دارد. با ادامه، جداول موجود بازنویسی نمی‌شوند اما تنظیمات اتصال به‌روزرسانی می‌شود.</div>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-between align-center" style="margin-top:16px">
                        <a class="btn btn-outline" href="<?php echo e(url('install')); ?>">→ مرحله قبل</a>
                        <button type="submit" class="btn btn-primary btn-lg">اتصال و ساخت جداول ←</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var radios = document.querySelectorAll('input[name="driver"]');
    var mysqlFields = document.getElementById('mysqlFields');
    var sqliteNote = document.getElementById('sqliteNote');
    function sync() {
        var isSqlite = document.querySelector('input[name="driver"]:checked').value === 'sqlite';
        mysqlFields.style.display = isSqlite ? 'none' : 'block';
        sqliteNote.style.display = isSqlite ? 'flex' : 'none';
    }
    for (var i = 0; i < radios.length; i++) { radios[i].addEventListener('change', sync); }
    sync();
})();
</script>
</body>
</html>
