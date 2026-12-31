<?php
/** حضور و غیاب */
$statusOptions = array('present' => 'حاضر', 'absent' => 'غایب', 'excused' => 'موجه');
?>
<div class="page-head">
    <div>
        <h2>حضور و غیاب</h2>
        <div class="sub">ثبت حضور و غیاب جلسات کلاس‌ها</div>
    </div>
    <div class="actions no-print">
        <a class="btn btn-outline" href="<?php echo e(url('classes')); ?>">فهرست کلاس‌ها</a>
    </div>
</div>

<?php if (!$classes): ?>
    <div class="card">
        <div class="card-body">
            <div class="empty-state">
                <div class="big">✅</div>
                <h4>کلاس فعالی وجود ندارد</h4>
                <p class="muted">برای ثبت حضور و غیاب، ابتدا یک کلاس تعریف کنید.</p>
                <?php if (is_admin()): ?><a class="btn btn-primary" href="<?php echo e(url('class_form')); ?>">➕ تعریف کلاس جدید</a><?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
<div class="card">
    <div class="card-body">
        <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="d-flex gap-12 align-center" style="flex-wrap:wrap">
            <input type="hidden" name="r" value="attendance">
            <div style="min-width:260px; flex:1">
                <label>انتخاب کلاس</label>
                <select name="class_id" onchange="this.form.submit()">
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) $c['id'] === $classId ? 'selected' : ''; ?>>
                            <?php echo e($c['title']); ?> — <?php echo e(format_days($c['days_of_week'])); ?> (<?php echo fmt_time($c['start_time']); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="width:160px">
                <label>تاریخ جلسه (شمسی)</label>
                <input type="text" name="date" value="<?php echo e(fa_date_input($sessionDate)); ?>" dir="ltr" inputmode="numeric" placeholder="1404/10/10">
            </div>
            <div style="padding-top:26px">
                <button class="btn btn-outline" type="submit">نمایش</button>
            </div>
        </form>
    </div>
</div>

<?php if ($class): ?>
<div class="grid" style="grid-template-columns: 1fr 300px; align-items:start">
    <div class="card">
        <div class="card-head">
            <div>
                <h3><?php echo e($class['title']); ?></h3>
                <div class="small muted">
                    <?php echo e($class['sport_name']); ?>
                    <?php if (!empty($class['coach_name_full'])): ?> · مربی: <?php echo e(trim($class['coach_name_full'])); ?><?php endif; ?>
                    · <?php echo e(format_days($class['days_of_week'])); ?>
                </div>
            </div>
            <span class="badge badge-info">جلسه <?php echo fmt_date($sessionDate); ?></span>
        </div>
        <div class="card-body p0">
            <?php if (!$students): ?>
                <div class="empty-state">
                    <div class="big">👥</div>
                    <h4>در این کلاس ورزشکاری ثبت‌نام نکرده است</h4>
                    <p class="muted">ابتدا از صفحه مدیریت کلاس، ورزشکاران را ثبت‌نام کنید.</p>
                    <a class="btn btn-primary" href="<?php echo e(url('class_view', array('id' => $classId))); ?>">مدیریت ثبت‌نام کلاس</a>
                </div>
            <?php else: ?>
            <form method="post" action="<?php echo e(url('attendance_save')); ?>">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="class_id" value="<?php echo (int) $classId; ?>">
                <input type="hidden" name="session_date" value="<?php echo e(fa_date_input($sessionDate)); ?>">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>#</th>
                            <th>ورزشکار</th>
                            <th>وضعیت</th>
                            <th>توضیح (اختیاری)</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($students as $i => $st):
                            $ex = isset($existing[(int) $st['id']]) ? $existing[(int) $st['id']] : null;
                            $cur = $ex ? $ex['status'] : 'present';
                            ?>
                            <tr>
                                <td class="muted"><?php echo fa_num($i + 1); ?></td>
                                <td>
                                    <div class="d-flex align-center gap-8">
                                        <div class="avatar"><?php echo e(initials($st['first_name'], $st['last_name'])); ?></div>
                                        <div>
                                            <a class="bold" href="<?php echo e(url('athlete_view', array('id' => $st['id']))); ?>"><?php echo e(full_name($st['first_name'], $st['last_name'])); ?></a>
                                            <div class="small muted"><?php echo e(level_label($st['level'])); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex gap-8" style="flex-wrap:wrap">
                                        <?php foreach ($statusOptions as $val => $label): ?>
                                            <label class="chk" style="cursor:pointer">
                                                <input type="radio" name="status[<?php echo (int) $st['id']; ?>]" value="<?php echo $val; ?>" <?php echo $cur === $val ? 'checked' : ''; ?>>
                                                <?php echo e($label); ?>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td>
                                    <input type="text" name="note[<?php echo (int) $st['id']; ?>]" value="<?php echo e($ex ? $ex['note'] : ''); ?>" maxlength="255" placeholder="مثلاً با اطلاع قبلی">
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div style="padding:14px 18px; border-top:1px solid var(--border)" class="d-flex justify-between align-center">
                    <span class="muted small">وضعیت همه به صورت پیش‌فرض «حاضر» است؛ در صورت نیاز تغییر دهید.</span>
                    <button class="btn btn-primary" type="submit">💾 ثبت حضور و غیاب جلسه</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>جلسات اخیر این کلاس</h3></div>
        <div class="card-body">
            <?php if (!$recentSessions): ?>
                <p class="muted small mb-0">هنوز جلسه‌ای ثبت نشده است.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($recentSessions as $rs): ?>
                        <li>
                            <div>
                                <div class="li-title"><a href="<?php echo e(url('attendance', array('class_id' => $classId, 'date' => fa_date_input($rs['session_date'])))); ?>"><?php echo fmt_date($rs['session_date']); ?></a></div>
                                <div class="li-sub"><?php echo fmt_int($rs['present_count']); ?> حاضر از <?php echo fmt_int($rs['total']); ?> نفر</div>
                            </div>
                            <span class="badge badge-info"><?php echo fmt_int($rs['total'] > 0 ? round($rs['present_count'] / $rs['total'] * 100) : 0); ?>٪</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>
<?php endif; ?>

<style>
@media (max-width: 900px) { .grid { grid-template-columns: 1fr !important; } }
</style>
