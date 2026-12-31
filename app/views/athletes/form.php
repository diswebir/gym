<?php
/** فرم ثبت/ویرایش ورزشکار */
$isEdit = $athlete !== null;
$a = $athlete;
?>
<div class="page-head">
    <div>
        <h2><?php echo $isEdit ? 'ویرایش ورزشکار' : 'ثبت ورزشکار جدید'; ?></h2>
        <div class="sub"><?php echo $isEdit ? 'ویرایش اطلاعات ' . e(full_name($a['first_name'], $a['last_name'])) : 'اطلاعات ورزشکار را وارد کنید'; ?></div>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="<?php echo e(url('athletes')); ?>">→ بازگشت به فهرست</a>
        <?php if ($isEdit): ?>
            <a class="btn btn-outline" href="<?php echo e(url('athlete_view', array('id' => $a['id']))); ?>">مشاهده پرونده</a>
        <?php endif; ?>
    </div>
</div>

<form method="post" action="<?php echo e(url('athlete_save')); ?>">
    <?php echo csrf_field(); ?>
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>"><?php endif; ?>

    <div class="card">
        <div class="card-head"><h3>اطلاعات هویتی</h3></div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-row">
                    <label>نام <span class="req">*</span></label>
                    <input type="text" name="first_name" value="<?php echo e($isEdit ? $a['first_name'] : old('first_name', '')); ?>" required maxlength="80">
                </div>
                <div class="form-row">
                    <label>نام خانوادگی <span class="req">*</span></label>
                    <input type="text" name="last_name" value="<?php echo e($isEdit ? $a['last_name'] : old('last_name', '')); ?>" required maxlength="80">
                </div>
                <div class="form-row">
                    <label>جنسیت</label>
                    <select name="gender">
                        <option value="male" <?php echo ($isEdit && $a['gender'] === 'male') ? 'selected' : ''; ?>>آقا</option>
                        <option value="female" <?php echo ($isEdit && $a['gender'] === 'female') ? 'selected' : ''; ?>>خانم</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>تاریخ تولد (شمسی)</label>
                    <input type="text" name="birth_date" value="<?php echo e($isEdit ? fa_date_input($a['birth_date']) : old('birth_date', '')); ?>" placeholder="مثلاً 1375/04/23" dir="ltr" inputmode="numeric">
                    <div class="field-hint">می‌توانید میلادی هم وارد کنید؛ مثلاً 1996-07-13</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>اطلاعات تماس</h3></div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-row">
                    <label>شماره تماس ورزشکار</label>
                    <input type="tel" name="phone" value="<?php echo e($isEdit ? $a['phone'] : ''); ?>" dir="ltr" placeholder="09123456789">
                </div>
                <div class="form-row">
                    <label>شماره تماس والدین / همراه</label>
                    <input type="tel" name="member_phone" value="<?php echo e($isEdit ? $a['member_phone'] : ''); ?>" dir="ltr">
                </div>
                <div class="form-row">
                    <label>ایمیل</label>
                    <input type="email" name="email" value="<?php echo e($isEdit ? $a['email'] : ''); ?>" dir="ltr">
                </div>
                <div class="form-row">
                    <label>تلفن اضطراری</label>
                    <input type="text" name="emergency_contact" value="<?php echo e($isEdit ? $a['emergency_contact'] : ''); ?>" placeholder="نام و شماره تماس اضطراری">
                </div>
            </div>
            <div class="form-row">
                <label>آدرس</label>
                <input type="text" name="address" value="<?php echo e($isEdit ? $a['address'] : ''); ?>" maxlength="255">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>وضعیت ورزشی</h3></div>
        <div class="card-body">
            <div class="form-grid-3">
                <div class="form-row">
                    <label>سطح کلی ورزشکار</label>
                    <select name="level">
                        <option value="beginner" <?php echo ($isEdit && $a['level'] === 'beginner') ? 'selected' : ''; ?>>مبتدی</option>
                        <option value="intermediate" <?php echo ($isEdit && $a['level'] === 'intermediate') ? 'selected' : ''; ?>>متوسط</option>
                        <option value="advanced" <?php echo ($isEdit && $a['level'] === 'advanced') ? 'selected' : ''; ?>>پیشرفته</option>
                        <option value="pro" <?php echo ($isEdit && $a['level'] === 'pro') ? 'selected' : ''; ?>>حرفه‌ای</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>وضعیت عضویت</label>
                    <select name="status">
                        <option value="active" <?php echo (!$isEdit || $a['status'] === 'active') ? 'selected' : ''; ?>>فعال</option>
                        <option value="inactive" <?php echo ($isEdit && $a['status'] === 'inactive') ? 'selected' : ''; ?>>غیرفعال</option>
                        <option value="archived" <?php echo ($isEdit && $a['status'] === 'archived') ? 'selected' : ''; ?>>بایگانی</option>
                    </select>
                </div>
                <div class="form-row">
                    <label>تاریخ عضویت (شمسی)</label>
                    <input type="text" name="joined_at" value="<?php echo e($isEdit ? fa_date_input($a['joined_at']) : fa_date_input(today_iso())); ?>" dir="ltr" inputmode="numeric">
                </div>
            </div>
            <div class="form-grid">
                <div class="form-row">
                    <label>سابقه پزشکی / نکات مهم</label>
                    <textarea name="medical_notes" placeholder="بیماری خاص، مصدومیت، حساسیت و ..."><?php echo e($isEdit ? $a['medical_notes'] : ''); ?></textarea>
                </div>
                <div class="form-row">
                    <label>یادداشت مدیر</label>
                    <textarea name="notes"><?php echo e($isEdit ? $a['notes'] : ''); ?></textarea>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>رشته‌های ورزشی</h3></div>
        <div class="card-body">
            <?php if (!$sports): ?>
                <p class="muted mb-0">هنوز رشته ورزشی ثبت نشده است. ابتدا از بخش «رشته‌های ورزشی» رشته‌ها را ثبت کنید.</p>
            <?php else: ?>
                <p class="muted small">رشته‌هایی که این ورزشکار در آن‌ها فعالیت می‌کند را انتخاب کنید:</p>
                <div class="grid grid-2" style="gap:10px">
                    <?php foreach ($sports as $sp): $sid = (int) $sp['id']; $checked = isset($athleteSports[$sid]); ?>
                        <div class="d-flex align-center justify-between" style="border:1px solid var(--border); border-radius:10px; padding:8px 12px">
                            <label class="inline-check" style="margin:0">
                                <input type="checkbox" name="sports[]" value="<?php echo $sid; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                <span class="bold"><?php echo e($sp['name']); ?></span>
                                <?php if ((int) $sp['is_active'] !== 1): ?><span class="badge badge-muted">غیرفعال</span><?php endif; ?>
                            </label>
                            <select name="sport_level[<?php echo $sid; ?>]" style="width:auto; padding:4px 8px; font-size:12px" <?php echo $checked ? '' : 'disabled'; ?>>
                                <?php $cur = $checked && !empty($athleteSports[$sid]['level']) ? $athleteSports[$sid]['level'] : 'beginner'; ?>
                                <option value="beginner" <?php echo $cur === 'beginner' ? 'selected' : ''; ?>>مبتدی</option>
                                <option value="intermediate" <?php echo $cur === 'intermediate' ? 'selected' : ''; ?>>متوسط</option>
                                <option value="advanced" <?php echo $cur === 'advanced' ? 'selected' : ''; ?>>پیشرفته</option>
                                <option value="pro" <?php echo $cur === 'pro' ? 'selected' : ''; ?>>حرفه‌ای</option>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!is_coach_only()): ?>
    <div class="card">
        <div class="card-head"><h3>ثبت‌نام در کلاس‌ها</h3></div>
        <div class="card-body">
            <?php if (!$classes): ?>
                <p class="muted mb-0">هنوز کلاس فعالی ثبت نشده است. از بخش «کلاس‌ها» کلاس ایجاد کنید.</p>
            <?php else: ?>
                <p class="muted small">کلاس‌هایی که ورزشکار در آن‌ها ثبت‌نام شود:</p>
                <div class="checkbox-group">
                    <?php foreach ($classes as $c): $cid = (int) $c['id']; ?>
                        <label class="chk">
                            <input type="checkbox" name="classes[]" value="<?php echo $cid; ?>" <?php echo isset($athleteClassIds[$cid]) ? 'checked' : ''; ?>>
                            <?php echo e($c['title']); ?>
                            <span class="muted small">(<?php echo e($c['sport_name']); ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="d-flex justify-between align-center" style="margin-bottom:20px">
        <a class="btn btn-outline" href="<?php echo e($isEdit ? url('athlete_view', array('id' => $a['id'])) : url('athletes')); ?>">لغو</a>
        <button type="submit" class="btn btn-primary btn-lg"><?php echo $isEdit ? 'ذخیره تغییرات' : 'ثبت ورزشکار'; ?></button>
    </div>
</form>

<script>
(function () {
    // فعال/غیرفعال کردن انتخاب سطح هر رشته با تیک خوردن آن
    var boxes = document.querySelectorAll('input[name="sports[]"]');
    for (var i = 0; i < boxes.length; i++) {
        boxes[i].addEventListener('change', function () {
            var sel = this.closest('div').querySelector('select');
            if (sel) { sel.disabled = !this.checked; }
        });
    }
})();
</script>
