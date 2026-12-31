<?php
/** تنظیمات سامانه */
?>
<div class="page-head">
    <div>
        <h2>تنظیمات</h2>
        <div class="sub">تنظیمات کلی سامانه و اطلاعات فنی</div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h3>تنظیمات عمومی</h3></div>
        <div class="card-body">
            <form method="post" action="<?php echo e(url('settings_save')); ?>">
                <?php echo csrf_field(); ?>
                <div class="form-row">
                    <label>نام باشگاه</label>
                    <input type="text" name="club_name" value="<?php echo e(setting('club_name', 'باشگاه ورزشی')); ?>" maxlength="150">
                    <div class="field-hint">در بالای سامانه، صفحه ورود و گزارش‌ها نمایش داده می‌شود.</div>
                </div>
                <div class="form-row">
                    <label>واحد پول</label>
                    <input type="text" name="currency" value="<?php echo e(setting('currency', 'تومان')); ?>" maxlength="30">
                    <div class="field-hint">مثلاً: تومان، ریال</div>
                </div>
                <hr style="border:none; border-top:1px solid var(--border); margin:16px 0">
                <h3 style="font-size:14px">تغییر رمز عبور (اختیاری)</h3>
                <div class="form-row">
                    <label>رمز عبور فعلی</label>
                    <input type="password" name="current_password" dir="ltr" autocomplete="current-password">
                </div>
                <div class="form-grid">
                    <div class="form-row">
                        <label>رمز عبور جدید</label>
                        <input type="password" name="new_password" dir="ltr" autocomplete="new-password" minlength="6">
                    </div>
                    <div class="form-row">
                        <label>تکرار رمز عبور جدید</label>
                        <input type="password" name="new_password2" dir="ltr" autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">ذخیره تنظیمات</button>
            </form>
        </div>
    </div>

    <div class="grid" style="gap:16px; align-content:start">
        <div class="card" style="margin-bottom:0">
            <div class="card-head"><h3>اطلاعات فنی سامانه</h3></div>
            <div class="card-body">
                <div class="meta-list" style="grid-template-columns:1fr">
                    <div class="meta-item"><span class="m-label">نسخه سامانه</span><span class="m-value"><?php echo fa_num(APP_VERSION); ?></span></div>
                    <div class="meta-item"><span class="m-label">پایگاه داده</span><span class="m-value"><?php echo e($dbInfo['driver']); ?><?php echo !empty($dbInfo['server']) ? ' — ' . e($dbInfo['server']) : ''; ?></span></div>
                    <div class="meta-item"><span class="m-label">نام پایگاه داده</span><span class="m-value num"><?php echo e($dbInfo['database']); ?></span></div>
                    <div class="meta-item"><span class="m-label">نسخه PHP</span><span class="m-value num"><?php echo e($dbInfo['php']); ?></span></div>
                    <div class="meta-item"><span class="m-label">منطقه زمانی</span><span class="m-value num"><?php echo e(date_default_timezone_get()); ?></span></div>
                    <div class="meta-item"><span class="m-label">تاریخ امروز</span><span class="m-value"><?php echo fmt_date(today_iso()); ?></span></div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:0">
            <div class="card-head"><h3>پشتیبان‌گیری</h3></div>
            <div class="card-body">
                <p class="muted small">
                    برای تهیه نسخه پشتیبان، از بخش <b>Backup</b> یا <b>File Manager</b> سی‌پنل، از پوشه سامانه و پایگاه داده نسخه پشتیبان بگیرید.
                    <?php if (Database::driver() === 'sqlite'): ?>
                        در حالت SQLite، کل داده‌ها در فایل <b>storage/gym.sqlite</b> قرار دارد؛ کافی است از همین فایل نسخه پشتیبان تهیه کنید.
                    <?php else: ?>
                        در حالت MySQL، از بخش <b>phpMyAdmin</b> سی‌پنل می‌توانید از پایگاه داده خروجی (Export) بگیرید.
                    <?php endif; ?>
                </p>
            </div>
        </div>
    </div>
</div>
