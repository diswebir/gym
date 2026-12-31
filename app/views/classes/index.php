<?php
/** فهرست کلاس‌ها */
?>
<div class="page-head">
    <div>
        <h2>کلاس‌ها</h2>
        <div class="sub">برنامه کلاس‌های باشگاه، ظرفیت‌ها و ثبت‌نام‌ها</div>
    </div>
    <div class="actions no-print">
        <?php if (is_admin()): ?>
            <a class="btn btn-primary" href="<?php echo e(url('class_form')); ?>">➕ تعریف کلاس جدید</a>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?php echo e(url('attendance')); ?>">✅ حضور و غیاب</a>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>فهرست کلاس‌ها (<?php echo fmt_int($pg['total']); ?>)</h3>
        <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
            <input type="hidden" name="r" value="classes">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="عنوان، سالن...">
            <select name="sport">
                <option value="0">همه رشته‌ها</option>
                <?php foreach ($sports as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $sportId === (int) $s['id'] ? 'selected' : ''; ?>><?php echo e($s['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <?php if (is_admin()): ?>
            <select name="coach">
                <option value="0">همه مربیان</option>
                <?php foreach ($coaches as $co): ?>
                    <option value="<?php echo (int) $co['id']; ?>" <?php echo $coachId === (int) $co['id'] ? 'selected' : ''; ?>><?php echo e(full_name($co['first_name'], $co['last_name'])); ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <select name="status">
                <option value="">همه وضعیت‌ها</option>
                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>در حال برگزاری</option>
                <option value="planned" <?php echo $status === 'planned' ? 'selected' : ''; ?>>در حال برنامه‌ریزی</option>
                <option value="finished" <?php echo $status === 'finished' ? 'selected' : ''; ?>>پایان‌یافته</option>
                <option value="cancelled" <?php echo $status === 'cancelled' ? 'selected' : ''; ?>>لغو شده</option>
            </select>
            <select name="day">
                <option value="">همه روزها</option>
                <?php foreach (week_days() as $d => $dn): ?>
                    <option value="<?php echo $d; ?>" <?php echo $day === (string) $d ? 'selected' : ''; ?>><?php echo e($dn); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            <?php if ($search !== '' || $sportId > 0 || $coachId > 0 || $status !== '' || $day !== ''): ?>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(url('classes')); ?>">حذف فیلترها</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p0">
        <?php if (!$classes): ?>
            <div class="empty-state">
                <div class="big">📅</div>
                <h4>کلاسی یافت نشد</h4>
                <p class="muted">
                    <?php echo ($search !== '' || $sportId > 0 || $status !== '' || $day !== '') ? 'با این فیلترها کلاسی پیدا نشد.' : 'هنوز کلاسی تعریف نشده است.'; ?>
                </p>
                <?php if (is_admin() && $search === '' && $sportId === 0 && $status === '' && $day === ''): ?>
                    <a class="btn btn-primary" href="<?php echo e(url('class_form')); ?>">➕ تعریف کلاس جدید</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>عنوان کلاس</th>
                    <th>رشته</th>
                    <th>مربی</th>
                    <th>روزهای هفته</th>
                    <th>ساعت</th>
                    <th>ظرفیت</th>
                    <th>شهریه</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($classes as $c):
                    $cap = (int) $c['capacity'];
                    $en = (int) $c['enrolled_count'];
                    $pct = $cap > 0 ? min(100, (int) round($en / $cap * 100)) : 0;
                    ?>
                    <tr>
                        <td>
                            <div class="bold"><a href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>"><?php echo e($c['title']); ?></a></div>
                            <div class="small muted">
                                <span class="badge <?php echo badge_class($c['level']); ?>"><?php echo e(level_label($c['level'])); ?></span>
                                <?php if (!empty($c['room'])): ?> · <?php echo e($c['room']); ?><?php endif; ?>
                            </div>
                        </td>
                        <td><?php echo e($c['sport_name'] ?: '—'); ?></td>
                        <td><?php echo e(trim($c['coach_name_full']) ?: '—'); ?></td>
                        <td class="small"><?php echo e(format_days($c['days_of_week'])); ?></td>
                        <td class="num nowrap"><?php echo fmt_time($c['start_time']); ?> - <?php echo fmt_time($c['end_time']); ?></td>
                        <td style="min-width:120px">
                            <div class="small muted" style="margin-bottom:3px"><?php echo fmt_int($en); ?> از <?php echo fmt_int($cap); ?> نفر</div>
                            <div class="progress-bar" style="height:6px"><div class="fill <?php echo $pct >= 100 ? 'danger' : ($pct >= 85 ? 'warn' : ''); ?>" style="width: <?php echo $pct; ?>%"></div></div>
                        </td>
                        <td class="num nowrap small"><?php echo fmt_money($c['fee']); ?></td>
                        <td><span class="badge <?php echo badge_class($c['status']); ?>"><?php echo e(class_status_label($c['status'])); ?></span></td>
                        <td>
                            <div class="actions-cell">
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>">مدیریت</a>
                                <?php if (is_admin()): ?>
                                    <a class="btn btn-outline btn-sm" href="<?php echo e(url('class_form', array('id' => $c['id']))); ?>">ویرایش</a>
                                <?php endif; ?>
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('attendance', array('class_id' => $c['id']))); ?>">حضور</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php include APP_ROOT . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</div>
