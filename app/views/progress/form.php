<?php
/** فرم ثبت/ویرایش رکورد پیشرفت */
$isEdit = $record !== null;
?>
<div class="page-head">
    <div>
        <h2><?php echo $isEdit ? 'ویرایش رکورد پیشرفت' : 'ثبت پیشرفت ورزشکار'; ?></h2>
        <div class="sub"><?php echo $athlete ? 'برای ' . e(full_name($athlete['first_name'], $athlete['last_name'])) : 'ویدئو/اندازه‌گیری‌های پیشرفت را ثبت کنید'; ?></div>
    </div>
    <div class="actions">
        <?php if ($athlete): ?>
            <a class="btn btn-outline" href="<?php echo e(url('athlete_view', array('id' => $athlete['id']))); ?>">→ پرونده ورزشکار</a>
        <?php else: ?>
            <a class="btn btn-outline" href="<?php echo e(url('athletes')); ?>">→ فهرست ورزشکاران</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head"><h3>اطلاعات رکورد</h3></div>
    <div class="card-body">
        <form method="post" action="<?php echo e(url('progress_save')); ?>">
            <?php echo csrf_field(); ?>
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?php echo (int) $record['id']; ?>"><?php endif; ?>

            <div class="form-grid">
                <div class="form-row">
                    <label>ورزشکار <span class="req">*</span></label>
                    <?php if ($athlete): ?>
                        <input type="hidden" name="athlete_id" value="<?php echo (int) $athlete['id']; ?>">
                        <input type="text" value="<?php echo e(full_name($athlete['first_name'], $athlete['last_name'])); ?>" readonly>
                    <?php else: ?>
                        <select name="athlete_id" required>
                            <option value="">— انتخاب ورزشکار —</option>
                            <?php foreach ($athletes as $a): ?>
                                <option value="<?php echo (int) $a['id']; ?>" <?php echo $athleteId === (int) $a['id'] ? 'selected' : ''; ?>>
                                    <?php echo e(full_name($a['first_name'], $a['last_name'])); ?> (<?php echo e(level_label($a['level'])); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <label>تاریخ اندازه‌گیری (شمسی)</label>
                    <input type="text" name="recorded_at" value="<?php echo e($isEdit ? fa_date_input($record['recorded_at']) : fa_date_input(today_iso())); ?>" dir="ltr" inputmode="numeric">
                </div>
            </div>

            <div class="form-grid-3">
                <div class="form-row">
                    <label>وزن (کیلوگرم)</label>
                    <input type="number" name="weight" step="0.1" min="0" max="400" value="<?php echo e($isEdit && $record['weight'] !== null ? $record['weight'] : ''); ?>" placeholder="مثلاً 72.5">
                </div>
                <div class="form-row">
                    <label>قد (سانتی‌متر)</label>
                    <input type="number" name="height" step="0.1" min="0" max="300" value="<?php echo e($isEdit && $record['height'] !== null ? $record['height'] : ''); ?>" placeholder="مثلاً 175">
                </div>
                <div class="form-row">
                    <label>امتیاز عملکرد (۰ تا ۱۰۰)</label>
                    <input type="number" name="score" step="0.1" min="0" max="1000" value="<?php echo e($isEdit && $record['score'] !== null ? $record['score'] : ''); ?>" placeholder="مثلاً 78">
                </div>
            </div>

            <div class="form-grid">
                <div class="form-row">
                    <label>کلاس مرتبط (اختیاری)</label>
                    <select name="class_id">
                        <option value="0">— بدون کلاس —</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo ($isEdit && (int) $record['class_id'] === (int) $c['id']) ? 'selected' : ''; ?>><?php echo e($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>رشته ورزشی مرتبط (اختیاری)</label>
                    <select name="sport_id">
                        <option value="0">— بدون رشته —</option>
                        <?php foreach ($sports as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo ($isEdit && (int) $record['sport_id'] === (int) $s['id']) ? 'selected' : ''; ?>><?php echo e($s['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-grid">
                <div class="form-row">
                    <label>شاخص اندازه‌گیری‌شده (اختیاری)</label>
                    <input type="text" name="metric_name" value="<?php echo e($isEdit ? $record['metric_name'] : ''); ?>" placeholder="مثلاً: دور بازو، رکورد اسکوات، زمان دوی ۱۰۰ متر">
                </div>
                <div class="form-row">
                    <label>مقدار شاخص</label>
                    <input type="text" name="metric_value" value="<?php echo e($isEdit ? $record['metric_value'] : ''); ?>" placeholder="مثلاً: 38 سانتی‌متر">
                </div>
            </div>

            <div class="form-row">
                <label>یادداشت مربی</label>
                <textarea name="notes" placeholder="توضیح درباره وضعیت ورزشکار، نقاط قوت و توصیه‌ها..."><?php echo e($isEdit ? $record['notes'] : ''); ?></textarea>
            </div>

            <div class="d-flex justify-between align-center">
                <a class="btn btn-outline" href="<?php echo e($athlete ? url('athlete_view', array('id' => $athlete['id'])) : url('athletes')); ?>">لغو</a>
                <button type="submit" class="btn btn-primary btn-lg"><?php echo $isEdit ? 'ذخیره تغییرات' : 'ثبت رکورد پیشرفت'; ?></button>
            </div>
        </form>
    </div>
</div>
