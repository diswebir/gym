<?php
/** پروفایل کاربر */
?>
<div class="page-head">
    <div>
        <h2>پروفایل من</h2>
        <div class="sub">مشخصات حساب کاربری خود را ویرایش کنید</div>
    </div>
</div>

<div class="card" style="max-width:720px">
    <div class="card-body">
        <div class="d-flex align-center gap-12" style="margin-bottom:18px">
            <div class="avatar" style="width:56px;height:56px;font-size:20px"><?php echo e(initials($user['full_name'])); ?></div>
            <div>
                <div class="bold" style="font-size:16px"><?php echo e($user['full_name']); ?></div>
                <div class="muted small"><?php echo e(role_label($user['role'])); ?> · نام کاربری: <?php echo e($user['username']); ?></div>
            </div>
        </div>

        <form method="post" action="<?php echo e(url('profile')); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-grid">
                <div class="form-row">
                    <label>نام و نام خانوادگی</label>
                    <input type="text" name="full_name" value="<?php echo e($user['full_name']); ?>" required maxlength="150">
                </div>
                <div class="form-row">
                    <label>ایمیل</label>
                    <input type="email" name="email" value="<?php echo e($user['email']); ?>" dir="ltr">
                </div>
            </div>
            <div class="form-row">
                <label>تلفن</label>
                <input type="tel" name="phone" value="<?php echo e($user['phone']); ?>" dir="ltr">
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

            <button type="submit" class="btn btn-primary">ذخیره تغییرات</button>
        </form>
    </div>
</div>
