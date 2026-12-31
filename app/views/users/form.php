<?php
/** فرم ایجاد/ویرایش کاربر */
$isEdit = $editRow !== null;
$u = $editRow;
?>
<div class="page-head">
    <div>
        <h2><?php echo $isEdit ? 'ویرایش کاربر' : 'ایجاد کاربر جدید'; ?></h2>
        <div class="sub"><?php echo $isEdit ? e($u['full_name']) : 'مشخصات حساب کاربری و نقش را تعیین کنید'; ?></div>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="<?php echo e(url('users')); ?>">→ فهرست کاربران</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <form method="post" action="<?php echo e(url('user_save')); ?>">
            <?php echo csrf_field(); ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>"><?php endif; ?>

            <div class="form-grid">
                <div class="form-row">
                    <label>نام و نام خانوادگی <span class="req">*</span></label>
                    <input type="text" name="full_name" value="<?php echo e($isEdit ? $u['full_name'] : ''); ?>" required maxlength="150">
                </div>
                <div class="form-row">
                    <label>نام کاربری <span class="req">*</span></label>
                    <input type="text" name="username" value="<?php echo e($isEdit ? $u['username'] : ''); ?>" required dir="ltr" pattern="[a-zA-Z0-9_.\-]{3,40}">
                    <div class="field-hint">حروف انگلیسی، عدد و _ . - (۳ تا ۴۰ کاراکتر)</div>
                </div>
                <div class="form-row">
                    <label>ایمیل (اختیاری)</label>
                    <input type="email" name="email" value="<?php echo e($isEdit ? $u['email'] : ''); ?>" dir="ltr">
                </div>
                <div class="form-row">
                    <label>تلفن (اختیاری)</label>
                    <input type="tel" name="phone" value="<?php echo e($isEdit ? $u['phone'] : ''); ?>" dir="ltr">
                </div>
            </div>

            <div class="form-grid">
                <div class="form-row">
                    <label>نقش کاربر</label>
                    <select name="role" id="roleSelect">
                        <option value="admin" <?php echo ($isEdit && $u['role'] === 'admin') ? 'selected' : ''; ?>>مدیر سامانه (دسترسی کامل + مدیریت کاربران)</option>
                        <option value="manager" <?php echo ((!$isEdit) || $u['role'] === 'manager') ? 'selected' : ''; ?>>مدیر باشگاه (مدیریت کامل باشگاه)</option>
                        <option value="coach" <?php echo ($isEdit && $u['role'] === 'coach') ? 'selected' : ''; ?>>مربی (فقط کلاس‌های خودش)</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>وضعیت حساب</label>
                    <select name="is_active">
                        <option value="1" <?php echo (!$isEdit || (int) $u['is_active'] === 1) ? 'selected' : ''; ?>>فعال</option>
                        <option value="0" <?php echo ($isEdit && (int) $u['is_active'] === 0) ? 'selected' : ''; ?>>غیرفعال</option>
                    </select>
                </div>
            </div>

            <div class="form-row" id="coachRow">
                <label>مربی مرتبط (برای نقش «مربی»)</label>
                <select name="coach_id">
                    <option value="0">— انتخاب مربی —</option>
                    <?php foreach ($coaches as $co): ?>
                        <option value="<?php echo (int) $co['id']; ?>" <?php echo ($isEdit && (int) $u['coach_id'] === (int) $co['id']) ? 'selected' : ''; ?>>
                            <?php echo e(full_name($co['first_name'], $co['last_name'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="field-hint">با انتخاب مربی، این کاربر فقط کلاس‌ها و ورزشکاران همان مربی را مشاهده می‌کند. اگر مربی در فهرست نیست، ابتدا از بخش «مربیان» او را ثبت کنید.</div>
            </div>

            <div class="card" style="box-shadow:none; background:var(--surface-2); margin-top:8px">
                <div class="card-body" style="padding:14px 16px">
                    <h3 style="font-size:14px"><?php echo $isEdit ? 'تغییر رمز عبور (اختیاری)' : 'رمز عبور'; ?></h3>
                    <?php if ($isEdit): ?><p class="muted small">در صورت خالی گذاشتن، رمز عبور فعلی تغییر نمی‌کند.</p><?php endif; ?>
                    <div class="form-grid">
                        <div class="form-row mb-0">
                            <label>رمز عبور <?php echo $isEdit ? '' : '<span class="req">*</span>'; ?></label>
                            <input type="password" name="password" dir="ltr" autocomplete="new-password" <?php echo $isEdit ? '' : 'required'; ?> minlength="6">
                            <div class="field-hint">حداقل ۶ کاراکتر</div>
                        </div>
                        <div class="form-row mb-0">
                            <label>تکرار رمز عبور</label>
                            <input type="password" name="password2" dir="ltr" autocomplete="new-password">
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-between align-center" style="margin-top:16px">
                <a class="btn btn-outline" href="<?php echo e(url('users')); ?>">لغو</a>
                <button type="submit" class="btn btn-primary btn-lg"><?php echo $isEdit ? 'ذخیره تغییرات' : 'ایجاد کاربر'; ?></button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var roleSelect = document.getElementById('roleSelect');
    var coachRow = document.getElementById('coachRow');
    function sync() {
        coachRow.style.display = (roleSelect.value === 'coach') ? 'block' : 'none';
    }
    roleSelect.addEventListener('change', sync);
    sync();
})();
</script>
