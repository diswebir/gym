<?php
/** فرم تعریف/ویرایش کلاس */
$isEdit = $class !== null;
$c = $class;
$curDays = $isEdit ? normalize_days($c['days_of_week']) : array();
?>
<div class="page-head">
    <div>
        <h2><?php echo $isEdit ? 'ویرایش کلاس' : 'تعریف کلاس جدید'; ?></h2>
        <div class="sub"><?php echo $isEdit ? e($c['title']) : 'مشخصات کلاس را وارد کنید'; ?></div>
    </div>
    <div class="actions">
        <a class="btn btn-outline" href="<?php echo e(url('classes')); ?>">→ بازگشت به کلاس‌ها</a>
        <?php if ($isEdit): ?><a class="btn btn-outline" href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>">مدیریت کلاس</a><?php endif; ?>
    </div>
</div>

<?php if (!$sports): ?>
    <div class="alert alert-warn">
        <span class="alert-icon">⚠</span>
        <div>هنوز رشته ورزشی ثبت نشده است. ابتدا از بخش <a href="<?php echo e(url('sports')); ?>">رشته‌های ورزشی</a> یک رشته ایجاد کنید.</div>
    </div>
<?php endif; ?>

<form method="post" action="<?php echo e(url('class_save')); ?>">
    <?php echo csrf_field(); ?>
    <?php if ($isEdit): ?><input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>"><?php endif; ?>

    <div class="card">
        <div class="card-head"><h3>اطلاعات اصلی</h3></div>
        <div class="card-body">
            <div class="form-grid">
                <div class="form-row">
                    <label>عنوان کلاس <span class="req">*</span></label>
                    <input type="text" name="title" value="<?php echo e($isEdit ? $c['title'] : old('title', '')); ?>" required maxlength="150" placeholder="مثلاً بدنسازی صبحگاهی">
                </div>
                <div class="form-row">
                    <label>رشته ورزشی <span class="req">*</span></label>
                    <select name="sport_id" required>
                        <option value="0">— انتخاب رشته —</option>
                        <?php foreach ($sports as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo ($isEdit && (int) $c['sport_id'] === (int) $s['id']) ? 'selected' : ''; ?>>
                                <?php echo e($s['name']); ?><?php echo (int) $s['is_active'] === 1 ? '' : ' (غیرفعال)'; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>مربی</label>
                    <select name="coach_id">
                        <option value="0">— بدون مربی —</option>
                        <?php foreach ($coaches as $co): ?>
                            <option value="<?php echo (int) $co['id']; ?>" <?php echo ($isEdit && (int) $c['coach_id'] === (int) $co['id']) ? 'selected' : ''; ?>>
                                <?php echo e(full_name($co['first_name'], $co['last_name'])); ?><?php echo $co['specialty'] ? ' — ' . e($co['specialty']) : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>سطح کلاس</label>
                    <select name="level">
                        <option value="beginner" <?php echo ($isEdit && $c['level'] === 'beginner') ? 'selected' : ''; ?>>مبتدی</option>
                        <option value="intermediate" <?php echo ($isEdit && $c['level'] === 'intermediate') ? 'selected' : ''; ?>>متوسط</option>
                        <option value="advanced" <?php echo ($isEdit && $c['level'] === 'advanced') ? 'selected' : ''; ?>>پیشرفته</option>
                        <option value="pro" <?php echo ($isEdit && $c['level'] === 'pro') ? 'selected' : ''; ?>>حرفه‌ای</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>زمان‌بندی و ظرفیت</h3></div>
        <div class="card-body">
            <div class="form-row">
                <label>روزهای برگزاری <span class="req">*</span></label>
                <div class="checkbox-group">
                    <?php foreach (week_days() as $d => $dn): ?>
                        <label class="chk">
                            <input type="checkbox" name="days_of_week[]" value="<?php echo $d; ?>" <?php echo in_array($d, $curDays, true) ? 'checked' : ''; ?>>
                            <?php echo e($dn); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="form-grid-3">
                <div class="form-row">
                    <label>ساعت شروع</label>
                    <input type="time" name="start_time" value="<?php echo e($isEdit ? substr((string) $c['start_time'], 0, 5) : ''); ?>">
                </div>
                <div class="form-row">
                    <label>ساعت پایان</label>
                    <input type="time" name="end_time" value="<?php echo e($isEdit ? substr((string) $c['end_time'], 0, 5) : ''); ?>">
                </div>
                <div class="form-row">
                    <label>ظرفیت (نفر) <span class="req">*</span></label>
                    <input type="number" name="capacity" min="1" max="500" value="<?php echo e($isEdit ? $c['capacity'] : '20'); ?>" required>
                </div>
            </div>
            <div class="form-grid-3">
                <div class="form-row">
                    <label>سالن / محل برگزاری</label>
                    <input type="text" name="room" value="<?php echo e($isEdit ? $c['room'] : ''); ?>" placeholder="مثلاً سالن وزنه">
                </div>
                <div class="form-row">
                    <label>شهریه دوره (<?php echo e(setting('currency', 'تومان')); ?>)</label>
                    <input type="number" name="fee" min="0" step="1000" value="<?php echo e($isEdit ? (int) $c['fee'] : '0'); ?>">
                </div>
                <div class="form-row">
                    <label>وضعیت کلاس</label>
                    <select name="status">
                        <option value="active" <?php echo (!$isEdit || $c['status'] === 'active') ? 'selected' : ''; ?>>در حال برگزاری</option>
                        <option value="planned" <?php echo ($isEdit && $c['status'] === 'planned') ? 'selected' : ''; ?>>در حال برنامه‌ریزی</option>
                        <option value="finished" <?php echo ($isEdit && $c['status'] === 'finished') ? 'selected' : ''; ?>>پایان‌یافته</option>
                        <option value="cancelled" <?php echo ($isEdit && $c['status'] === 'cancelled') ? 'selected' : ''; ?>>لغو شده</option>
                    </select>
                </div>
            </div>
            <div class="form-grid">
                <div class="form-row">
                    <label>تاریخ شروع دوره (شمسی)</label>
                    <input type="text" name="start_date" value="<?php echo e($isEdit ? fa_date_input($c['start_date']) : fa_date_input(today_iso())); ?>" dir="ltr" inputmode="numeric" placeholder="1404/10/10">
                </div>
                <div class="form-row">
                    <label>تاریخ پایان دوره (شمسی)</label>
                    <input type="text" name="end_date" value="<?php echo e($isEdit ? fa_date_input($c['end_date']) : ''); ?>" dir="ltr" inputmode="numeric">
                </div>
            </div>
            <div class="form-row">
                <label>توضیحات</label>
                <textarea name="description" placeholder="توضیح کلاس، وسایل موردنیاز، نکات مهم..."><?php echo e($isEdit ? $c['description'] : ''); ?></textarea>
            </div>
        </div>
    </div>

    <div class="d-flex justify-between align-center" style="margin-bottom:20px">
        <a class="btn btn-outline" href="<?php echo e($isEdit ? url('class_view', array('id' => $c['id'])) : url('classes')); ?>">لغو</a>
        <button type="submit" class="btn btn-primary btn-lg"><?php echo $isEdit ? 'ذخیره تغییرات' : 'ثبت کلاس'; ?></button>
    </div>
</form>
