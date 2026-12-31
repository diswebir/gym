<?php
/** پرونده ورزشکار */
$age = age_from_birth($athlete['birth_date']);
$attRate = ((int) $attStats['total'] > 0) ? (int) round(((int) $attStats['present'] / (int) $attStats['total']) * 100) : null;

// داده نمودار وزن (۱۰ رکورد آخر به ترتیب زمانی)
$weightPoints = array();
$scorePoints = array();
foreach (array_reverse($progress) as $pr) {
    if ($pr['weight'] !== null && $pr['weight'] !== '') {
        $weightPoints[] = array('label' => fmt_date($pr['recorded_at']), 'value' => (float) $pr['weight']);
    }
    if ($pr['score'] !== null && $pr['score'] !== '') {
        $scorePoints[] = array('label' => fmt_date($pr['recorded_at']), 'value' => (float) $pr['score']);
    }
}
$weightPoints = array_slice($weightPoints, -10);
$scorePoints = array_slice($scorePoints, -10);
$maxW = 1;
foreach ($weightPoints as $wp) { if ($wp['value'] > $maxW) { $maxW = $wp['value']; } }
$maxS = 100;
foreach ($scorePoints as $sp) { if ($sp['value'] > $maxS) { $maxS = $sp['value']; } }
?>

<div class="page-head">
    <div>
        <h2><?php echo e(full_name($athlete['first_name'], $athlete['last_name'])); ?></h2>
        <div class="sub">
            <span class="badge <?php echo badge_class($athlete['status']); ?>"><?php echo e(athlete_status_label($athlete['status'])); ?></span>
            <span class="badge <?php echo badge_class($athlete['gender']); ?>"><?php echo e(gender_label($athlete['gender'])); ?></span>
            <span class="badge <?php echo badge_class($athlete['level']); ?>"><?php echo e(level_label($athlete['level'])); ?></span>
        </div>
    </div>
    <div class="actions no-print">
        <a class="btn btn-outline" href="<?php echo e(url('athletes')); ?>">→ فهرست ورزشکاران</a>
        <a class="btn btn-outline" href="<?php echo e(url('athlete_form', array('id' => $athlete['id']))); ?>">✏️ ویرایش</a>
        <a class="btn btn-primary" href="<?php echo e(url('progress_form', array('athlete_id' => $athlete['id']))); ?>">➕ ثبت پیشرفت</a>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head"><h3>مشخصات ورزشکار</h3></div>
        <div class="card-body">
            <div class="d-flex align-center gap-12" style="margin-bottom:16px">
                <div class="avatar" style="width:62px;height:62px;font-size:22px"><?php echo e(initials($athlete['first_name'], $athlete['last_name'])); ?></div>
                <div>
                    <div style="font-size:17px; font-weight:700"><?php echo e(full_name($athlete['first_name'], $athlete['last_name'])); ?></div>
                    <div class="muted small">عضویت از <?php echo fmt_date($athlete['joined_at']); ?></div>
                </div>
            </div>
            <div class="meta-list">
                <div class="meta-item"><span class="m-label">تاریخ تولد</span><span class="m-value"><?php echo fmt_date($athlete['birth_date']); ?><?php echo $age !== null ? ' (' . fmt_int($age) . ' ساله)' : ''; ?></span></div>
                <div class="meta-item"><span class="m-label">شماره تماس</span><span class="m-value num"><?php echo e($athlete['phone'] ? fa_num($athlete['phone']) : '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">تماس همراه</span><span class="m-value num"><?php echo e($athlete['member_phone'] ? fa_num($athlete['member_phone']) : '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">ایمیل</span><span class="m-value num"><?php echo e($athlete['email'] ?: '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">تلفن اضطراری</span><span class="m-value"><?php echo e($athlete['emergency_contact'] ?: '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">آدرس</span><span class="m-value"><?php echo e($athlete['address'] ?: '—'); ?></span></div>
            </div>
            <?php if ($athlete['medical_notes']): ?>
                <div class="alert alert-warn" style="margin-top:14px; margin-bottom:0">
                    <span class="alert-icon">⚠</span>
                    <div><b>سابقه پزشکی:</b> <?php echo nl2br(e($athlete['medical_notes'])); ?></div>
                </div>
            <?php endif; ?>
            <?php if ($athlete['notes']): ?>
                <div style="margin-top:14px"><span class="m-label muted small">یادداشت مدیر:</span><div><?php echo nl2br(e($athlete['notes'])); ?></div></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid" style="gap:16px; align-content:start">
        <div class="card" style="margin-bottom:0">
            <div class="card-head"><h3>خلاصه فعالیت</h3></div>
            <div class="card-body">
                <div class="grid grid-2" style="gap:10px">
                    <div class="stat-card" style="box-shadow:none">
                        <div class="stat-icon blue">📅</div>
                        <div class="stat-body">
                            <div class="stat-value" style="font-size:20px"><?php echo fmt_int(count($enrollments)); ?></div>
                            <div class="stat-label">کلاس ثبت‌نام‌شده</div>
                        </div>
                    </div>
                    <div class="stat-card" style="box-shadow:none">
                        <div class="stat-icon green">✅</div>
                        <div class="stat-body">
                            <div class="stat-value" style="font-size:20px"><?php echo $attRate !== null ? fmt_int($attRate) . '٪' : '—'; ?></div>
                            <div class="stat-label">نرخ حضور (<?php echo fmt_int($attStats['present']); ?> از <?php echo fmt_int($attStats['total']); ?>)</div>
                        </div>
                    </div>
                    <div class="stat-card" style="box-shadow:none">
                        <div class="stat-icon purple">📈</div>
                        <div class="stat-body">
                            <div class="stat-value" style="font-size:20px"><?php echo fmt_int(count($progress)); ?></div>
                            <div class="stat-label">رکورد پیشرفت</div>
                        </div>
                    </div>
                    <div class="stat-card" style="box-shadow:none">
                        <div class="stat-icon amber">💳</div>
                        <div class="stat-body">
                            <div class="stat-value" style="font-size:17px"><?php echo fmt_money($totalPaid); ?></div>
                            <div class="stat-label">مجموع پرداخت‌ها</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:0">
            <div class="card-head"><h3>رشته‌های ورزشی</h3></div>
            <div class="card-body">
                <?php if (!$sports): ?>
                    <p class="muted small">هنوز رشته‌ای برای این ورزشکار ثبت نشده است.</p>
                <?php else: ?>
                    <table class="table">
                        <thead><tr><th>رشته</th><th>سطح</th><th>تاریخ ثبت</th><th class="no-print"></th></tr></thead>
                        <tbody>
                        <?php foreach ($sports as $sp): ?>
                            <tr>
                                <td class="bold"><?php echo e($sp['sport_name']); ?></td>
                                <td><span class="badge <?php echo badge_class($sp['level']); ?>"><?php echo e(level_label($sp['level'])); ?></span></td>
                                <td class="small muted"><?php echo fmt_date($sp['registered_at']); ?></td>
                                <td class="no-print">
                                    <form method="post" action="<?php echo e(url('athlete_sports_save')); ?>" onsubmit="return confirm('این رشته از پرونده حذف شود؟')">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="athlete_id" value="<?php echo (int) $athlete['id']; ?>">
                                        <input type="hidden" name="sport_id" value="<?php echo (int) $sp['sport_id']; ?>">
                                        <input type="hidden" name="action" value="remove">
                                        <button class="btn btn-ghost btn-sm" type="submit">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>

                <form method="post" action="<?php echo e(url('athlete_sports_save')); ?>" class="d-flex gap-8 align-center" style="margin-top:14px; flex-wrap:wrap">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="athlete_id" value="<?php echo (int) $athlete['id']; ?>">
                    <input type="hidden" name="action" value="add">
                    <select name="sport_id" style="width:auto; flex:1; min-width:160px" required>
                        <option value="">— انتخاب رشته —</option>
                        <?php foreach ($allSports as $sp): ?>
                            <option value="<?php echo (int) $sp['id']; ?>"><?php echo e($sp['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="level" style="width:auto">
                        <option value="beginner">مبتدی</option>
                        <option value="intermediate">متوسط</option>
                        <option value="advanced">پیشرفته</option>
                        <option value="pro">حرفه‌ای</option>
                    </select>
                    <button class="btn btn-primary btn-sm" type="submit">افزودن رشته</button>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>📅 کلاس‌های ثبت‌نام‌شده</h3>
        <a class="small no-print" href="<?php echo e(url('classes')); ?>">مدیریت کلاس‌ها ←</a>
    </div>
    <div class="card-body p0">
        <?php if (!$enrollments): ?>
            <div class="empty-state" style="padding:26px">
                <p class="muted mb-0">این ورزشکار در هیچ کلاسی ثبت‌نام نکرده است.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>کلاس</th><th>رشته</th><th>مربی</th><th>روزها</th><th>ساعت</th><th>تاریخ ثبت‌نام</th><th>وضعیت</th></tr></thead>
                <tbody>
                <?php foreach ($enrollments as $en): ?>
                    <tr>
                        <td class="bold"><a href="<?php echo e(url('class_view', array('id' => $en['class_id']))); ?>"><?php echo e($en['title']); ?></a></td>
                        <td><?php echo e($en['sport_name'] ?: '—'); ?></td>
                        <td><?php echo e(trim($en['coach_name_full']) ?: '—'); ?></td>
                        <td class="small"><?php echo e(format_days($en['days_of_week'])); ?></td>
                        <td class="num nowrap"><?php echo fmt_time($en['start_time']); ?> - <?php echo fmt_time($en['end_time']); ?></td>
                        <td class="small muted"><?php echo fmt_date($en['enrolled_at']); ?></td>
                        <td><span class="badge <?php echo badge_class($en['status']); ?>"><?php echo e(enroll_status_label($en['status'])); ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h3>📈 روند پیشرفت</h3>
            <a class="small no-print" href="<?php echo e(url('progress_form', array('athlete_id' => $athlete['id']))); ?>">ثبت رکورد جدید ←</a>
        </div>
        <div class="card-body">
            <?php if ($weightPoints): ?>
                <div class="small muted">نمودار وزن (کیلوگرم)</div>
                <div class="chart-bars">
                    <?php foreach ($weightPoints as $wp): ?>
                        <div class="chart-bar">
                            <span class="bar-value"><?php echo fmt_num($wp['value'], 1); ?></span>
                            <div class="bar" style="height: <?php echo max(6, (int) round($wp['value'] / $maxW * 110)); ?>px"></div>
                            <span class="bar-label"><?php echo e($wp['label']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($scorePoints): ?>
                <div class="small muted" style="margin-top:14px">نمودار امتیاز / عملکرد</div>
                <div class="chart-bars">
                    <?php foreach ($scorePoints as $sp): ?>
                        <div class="chart-bar">
                            <span class="bar-value"><?php echo fmt_num($sp['value'], 0); ?></span>
                            <div class="bar" style="height: <?php echo max(6, (int) round($sp['value'] / $maxS * 110)); ?>px; background: linear-gradient(180deg,#f59e0b,#d97706)"></div>
                            <span class="bar-label"><?php echo e($sp['label']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if (!$weightPoints && !$scorePoints): ?>
                <p class="muted mb-0">هنوز رکورد پیشرفتی با وزن یا امتیاز ثبت نشده است.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>✅ حضور و غیاب اخیر</h3></div>
        <div class="card-body">
            <?php if (!$attendance): ?>
                <p class="muted mb-0">هنوز حضور و غیابی برای این ورزشکار ثبت نشده است.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($attendance as $at): ?>
                        <li>
                            <div>
                                <div class="li-title"><?php echo e($at['class_title'] ?: '—'); ?></div>
                                <div class="li-sub"><?php echo fmt_date($at['session_date']); ?></div>
                            </div>
                            <?php
                            $attMap = array('present' => array('حاضر', 'badge-success'), 'absent' => array('غایب', 'badge-danger'), 'excused' => array('موجه', 'badge-warn'));
                            $attLabel = isset($attMap[$at['status']]) ? $attMap[$at['status']] : array('—', 'badge-muted');
                            ?>
                            <span class="badge <?php echo $attLabel[1]; ?>"><?php echo e($attLabel[0]); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head"><h3>📋 سوابق پیشرفت</h3></div>
    <div class="card-body p0">
        <?php if (!$progress): ?>
            <div class="empty-state" style="padding:26px">
                <p class="muted mb-0">هنوز رکورد پیشرفتی ثبت نشده است.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>تاریخ</th>
                    <th>کلاس / رشته</th>
                    <th>وزن (kg)</th>
                    <th>قد (cm)</th>
                    <th>امتیاز</th>
                    <th>شاخص</th>
                    <th>یادداشت</th>
                    <th class="no-print">عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($progress as $pr): ?>
                    <tr>
                        <td class="nowrap"><?php echo fmt_date($pr['recorded_at']); ?></td>
                        <td class="small">
                            <?php echo e($pr['class_title'] ?: '—'); ?>
                            <?php if ($pr['sport_name']): ?><span class="muted"> / <?php echo e($pr['sport_name']); ?></span><?php endif; ?>
                        </td>
                        <td class="num"><?php echo $pr['weight'] !== null && $pr['weight'] !== '' ? fmt_num($pr['weight'], 1) : '—'; ?></td>
                        <td class="num"><?php echo $pr['height'] !== null && $pr['height'] !== '' ? fmt_num($pr['height'], 0) : '—'; ?></td>
                        <td class="num"><?php echo $pr['score'] !== null && $pr['score'] !== '' ? fmt_num($pr['score'], 1) : '—'; ?></td>
                        <td class="small">
                            <?php if ($pr['metric_name']): ?>
                                <?php echo e($pr['metric_name']); ?>: <?php echo e($pr['metric_value']); ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="small muted"><?php echo e($pr['notes'] ?: '—'); ?></td>
                        <td class="no-print">
                            <div class="actions-cell">
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('progress_form', array('id' => $pr['id'], 'athlete_id' => $athlete['id']))); ?>">ویرایش</a>
                                <form method="post" action="<?php echo e(url('progress_delete')); ?>" style="display:inline" onsubmit="return confirm('این رکورد حذف شود؟')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $pr['id']; ?>">
                                    <input type="hidden" name="athlete_id" value="<?php echo (int) $athlete['id']; ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">حذف</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>💳 پرداخت‌ها</h3>
        <a class="small no-print" href="<?php echo e(url('payments', array('athlete_id' => $athlete['id']))); ?>">مدیریت پرداخت‌ها ←</a>
    </div>
    <div class="card-body p0">
        <?php if (!$payments): ?>
            <div class="empty-state" style="padding:26px"><p class="muted mb-0">پرداختی برای این ورزشکار ثبت نشده است.</p></div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>تاریخ</th><th>مبلغ</th><th>بابت کلاس</th><th>روش پرداخت</th><th>توضیحات</th></tr></thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td class="nowrap"><?php echo fmt_date($p['paid_at']); ?></td>
                        <td class="bold nowrap"><?php echo fmt_money($p['amount']); ?></td>
                        <td><?php echo e($p['class_title'] ?: '—'); ?></td>
                        <td class="small"><?php echo e(payment_method_label($p['method'])); ?></td>
                        <td class="small muted"><?php echo e($p['notes'] ?: '—'); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (is_admin()): ?>
<div class="card no-print">
    <div class="card-head"><h3>حذف ورزشکار</h3></div>
    <div class="card-body">
        <p class="muted small">با حذف ورزشکار، تمام ثبت‌نام‌ها، پیشرفت‌ها، حضور و غیاب و پرداخت‌های او نیز حذف می‌شود. این عمل قابل بازگشت نیست.</p>
        <form method="post" action="<?php echo e(url('athlete_delete')); ?>" onsubmit="return confirm('آیا از حذف کامل این ورزشکار مطمئن هستید؟')">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $athlete['id']; ?>">
            <button class="btn btn-danger" type="submit">حذف کامل ورزشکار</button>
        </form>
    </div>
</div>
<?php endif; ?>
