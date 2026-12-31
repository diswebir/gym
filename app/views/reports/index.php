<?php
/** گزارش‌ها */
$tabs = array(
    'overview' => '📊 نمای کلی',
    'athletes' => '🏃 ورزشکاران',
    'classes' => '📅 کلاس‌ها',
    'attendance' => '✅ حضور و غیاب',
    'financial' => '💳 مالی',
);
$exportUrl = url('reports_export', array('tab' => $tab));
?>
<div class="page-head">
    <div>
        <h2>گزارش‌ها</h2>
        <div class="sub">گزارش‌های آماری و خروجی اکسل (CSV)</div>
    </div>
    <div class="actions no-print">
        <a class="btn btn-outline" href="<?php echo e($exportUrl); ?>">⬇️ خروجی CSV</a>
        <button class="btn btn-outline" type="button" onclick="window.print()">🖨️ چاپ</button>
    </div>
</div>

<div class="tabs no-print">
    <?php foreach ($tabs as $key => $label): ?>
        <a class="tab <?php echo $tab === $key ? 'active' : ''; ?>" href="<?php echo e(url('reports', array('tab' => $key))); ?>"><?php echo $label; ?></a>
    <?php endforeach; ?>
</div>

<?php if ($tab === 'overview'): ?>
    <div class="grid grid-4" style="margin-bottom:16px">
        <div class="stat-card"><div class="stat-icon teal">🏃</div><div class="stat-body"><div class="stat-value"><?php echo fmt_int($totals['active_athletes']); ?></div><div class="stat-label">ورزشکار فعال از <?php echo fmt_int($totals['athletes']); ?> نفر</div></div></div>
        <div class="stat-card"><div class="stat-icon blue">📅</div><div class="stat-body"><div class="stat-value"><?php echo fmt_int($totals['classes']); ?></div><div class="stat-label">کلاس</div></div></div>
        <div class="stat-card"><div class="stat-icon amber">👨‍🏫</div><div class="stat-body"><div class="stat-value"><?php echo fmt_int($totals['coaches']); ?></div><div class="stat-label">مربی</div></div></div>
        <div class="stat-card"><div class="stat-icon green">💳</div><div class="stat-body"><div class="stat-value" style="font-size:18px"><?php echo fmt_money($totals['income']); ?></div><div class="stat-label">مجموع درآمد ثبت‌شده</div></div></div>
    </div>

    <div class="grid grid-2">
        <div class="card">
            <div class="card-head"><h3>آمار رشته‌های ورزشی</h3></div>
            <div class="card-body p0">
                <?php if (!$sportsReport): ?>
                    <div class="empty-state" style="padding:24px"><p class="muted mb-0">رشته‌ای ثبت نشده است.</p></div>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>رشته</th><th>ورزشکاران</th><th>کلاس‌ها</th><th>ثبت‌نام فعال</th></tr></thead>
                        <tbody>
                        <?php foreach ($sportsReport as $s): ?>
                            <tr>
                                <td class="bold"><?php echo e($s['name']); ?></td>
                                <td><?php echo fmt_int($s['athletes_count']); ?></td>
                                <td><?php echo fmt_int($s['classes_count']); ?></td>
                                <td><?php echo fmt_int($s['enrollments_count']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><h3>عملکرد مربیان</h3></div>
            <div class="card-body p0">
                <?php if (!$coachesReport): ?>
                    <div class="empty-state" style="padding:24px"><p class="muted mb-0">مربی‌ای ثبت نشده است.</p></div>
                <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>مربی</th><th>تخصص</th><th>کلاس‌ها</th><th>ورزشکاران فعال</th></tr></thead>
                        <tbody>
                        <?php foreach ($coachesReport as $c): ?>
                            <tr>
                                <td class="bold"><?php echo e(full_name($c['first_name'], $c['last_name'])); ?></td>
                                <td class="small muted"><?php echo e($c['specialty'] ?: '—'); ?></td>
                                <td><?php echo fmt_int($c['classes_count']); ?></td>
                                <td><?php echo fmt_int($c['athletes_count']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>درآمد ۶ ماه اخیر</h3></div>
        <div class="card-body">
            <?php
            $maxVal = 1;
            foreach ($monthlyBuckets as $v) { if ($v > $maxVal) { $maxVal = $v; } }
            $monthNames = array(1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور', 7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند');
            ?>
            <div class="chart-bars">
                <?php foreach ($monthlyBuckets as $key => $val):
                    $parts = explode('-', $key);
                    list($jy, $jm, $jd) = gregorian_to_jalali((int) $parts[0], (int) $parts[1], 1);
                    ?>
                    <div class="chart-bar">
                        <span class="bar-value"><?php echo fmt_int($val); ?></span>
                        <div class="bar" style="height: <?php echo max(6, (int) round($val / $maxVal * 110)); ?>px"></div>
                        <span class="bar-label"><?php echo e($monthNames[$jm]); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

<?php elseif ($tab === 'athletes'): ?>
    <div class="card">
        <div class="card-head">
            <h3>گزارش ورزشکاران (<?php echo fmt_int(count($rows)); ?>)</h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
                <input type="hidden" name="r" value="reports">
                <input type="hidden" name="tab" value="athletes">
                <select name="sport">
                    <option value="0">همه رشته‌ها</option>
                    <?php foreach ($sports as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $sportId === (int) $s['id'] ? 'selected' : ''; ?>><?php echo e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status">
                    <option value="">همه وضعیت‌ها</option>
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>فعال</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>غیرفعال</option>
                    <option value="archived" <?php echo $status === 'archived' ? 'selected' : ''; ?>>بایگانی</option>
                </select>
                <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            </form>
        </div>
        <div class="card-body p0">
            <?php if (!$rows): ?>
                <div class="empty-state" style="padding:24px"><p class="muted mb-0">داده‌ای برای نمایش نیست.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>ورزشکار</th><th>جنسیت</th><th>سن</th><th>تلفن</th><th>سطح</th><th>وضعیت</th><th>کلاس فعال</th><th>رکورد پیشرفت</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): $age = age_from_birth($r['birth_date']); ?>
                        <tr>
                            <td class="bold"><a href="<?php echo e(url('athlete_view', array('id' => $r['id']))); ?>"><?php echo e(full_name($r['first_name'], $r['last_name'])); ?></a></td>
                            <td><?php echo e(gender_label($r['gender'])); ?></td>
                            <td><?php echo $age !== null ? fmt_int($age) : '—'; ?></td>
                            <td class="num"><?php echo e($r['phone'] ? fa_num($r['phone']) : '—'); ?></td>
                            <td><span class="badge <?php echo badge_class($r['level']); ?>"><?php echo e(level_label($r['level'])); ?></span></td>
                            <td><span class="badge <?php echo badge_class($r['status']); ?>"><?php echo e(athlete_status_label($r['status'])); ?></span></td>
                            <td><?php echo fmt_int($r['active_classes']); ?></td>
                            <td><?php echo fmt_int($r['progress_count']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($tab === 'classes'): ?>
    <div class="card">
        <div class="card-head">
            <h3>گزارش کلاس‌ها (<?php echo fmt_int(count($rows)); ?>)</h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
                <input type="hidden" name="r" value="reports">
                <input type="hidden" name="tab" value="classes">
                <select name="sport">
                    <option value="0">همه رشته‌ها</option>
                    <?php foreach ($sports as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $sportId === (int) $s['id'] ? 'selected' : ''; ?>><?php echo e($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            </form>
        </div>
        <div class="card-body p0">
            <?php if (!$rows): ?>
                <div class="empty-state" style="padding:24px"><p class="muted mb-0">داده‌ای برای نمایش نیست.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>کلاس</th><th>رشته</th><th>مربی</th><th>روزها</th><th>ساعت</th><th>ظرفیت</th><th>ثبت‌نام</th><th>تکمیل</th><th>شهریه</th><th>درآمد</th><th>وضعیت</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $c): $pct = (int) $c['capacity'] > 0 ? (int) round($c['enrolled_count'] / $c['capacity'] * 100) : 0; ?>
                        <tr>
                            <td class="bold"><a href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>"><?php echo e($c['title']); ?></a></td>
                            <td><?php echo e($c['sport_name'] ?: '—'); ?></td>
                            <td><?php echo e(trim($c['coach_name_full']) ?: '—'); ?></td>
                            <td class="small"><?php echo e(format_days($c['days_of_week'])); ?></td>
                            <td class="num nowrap"><?php echo fmt_time($c['start_time']); ?>-<?php echo fmt_time($c['end_time']); ?></td>
                            <td><?php echo fmt_int($c['capacity']); ?></td>
                            <td><?php echo fmt_int($c['enrolled_count']); ?></td>
                            <td><span class="badge <?php echo $pct >= 100 ? 'badge-danger' : ($pct >= 85 ? 'badge-warn' : 'badge-success'); ?>"><?php echo fmt_int($pct); ?>٪</span></td>
                            <td class="num"><?php echo fmt_money($c['fee']); ?></td>
                            <td class="num"><?php echo fmt_money($c['income']); ?></td>
                            <td><span class="badge <?php echo badge_class($c['status']); ?>"><?php echo e(class_status_label($c['status'])); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

<?php elseif ($tab === 'attendance'): ?>
    <div class="card">
        <div class="card-head">
            <h3>گزارش حضور و غیاب</h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
                <input type="hidden" name="r" value="reports">
                <input type="hidden" name="tab" value="attendance">
                <select name="class_id">
                    <option value="0">همه کلاس‌ها</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $classId === (int) $c['id'] ? 'selected' : ''; ?>><?php echo e($c['title']); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            </form>
        </div>
        <div class="card-body p0">
            <?php if (!$rows): ?>
                <div class="empty-state" style="padding:24px"><p class="muted mb-0">هنوز حضور و غیابی ثبت نشده است.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>ورزشکار</th><th>کل جلسات</th><th>حاضر</th><th>غایب</th><th>موجه</th><th>نرخ حضور</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $r): $rate = (int) $r['total'] > 0 ? (int) round($r['present'] / $r['total'] * 100) : 0; ?>
                        <tr>
                            <td class="bold"><a href="<?php echo e(url('athlete_view', array('id' => $r['id']))); ?>"><?php echo e(full_name($r['first_name'], $r['last_name'])); ?></a></td>
                            <td><?php echo fmt_int($r['total']); ?></td>
                            <td><?php echo fmt_int($r['present']); ?></td>
                            <td><?php echo fmt_int($r['absent']); ?></td>
                            <td><?php echo fmt_int($r['excused']); ?></td>
                            <td style="min-width:130px">
                                <div class="small" style="margin-bottom:3px"><?php echo fmt_int($rate); ?>٪</div>
                                <div class="progress-bar" style="height:6px"><div class="fill <?php echo $rate < 60 ? 'danger' : ($rate < 80 ? 'warn' : ''); ?>" style="width: <?php echo $rate; ?>%"></div></div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <div class="card">
        <div class="card-head">
            <h3>گزارش مالی — مجموع: <?php echo fmt_money($totalAmount); ?></h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
                <input type="hidden" name="r" value="reports">
                <input type="hidden" name="tab" value="financial">
                <input type="text" name="from" value="<?php echo e($from); ?>" placeholder="از تاریخ 1404/01/01" dir="ltr" style="width:130px">
                <input type="text" name="to" value="<?php echo e($to); ?>" placeholder="تا تاریخ" dir="ltr" style="width:110px">
                <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            </form>
        </div>
        <div class="card-body">
            <?php if ($byMethod): ?>
                <div class="grid grid-4" style="margin-bottom:14px">
                    <?php foreach ($byMethod as $m => $amount): ?>
                        <div class="stat-card" style="box-shadow:none">
                            <div class="stat-body">
                                <div class="stat-value" style="font-size:17px"><?php echo fmt_money($amount); ?></div>
                                <div class="stat-label"><?php echo e(payment_method_label($m)); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body p0" style="border-top:1px solid var(--border)">
            <?php if (!$rows): ?>
                <div class="empty-state" style="padding:24px"><p class="muted mb-0">پرداختی در این بازه ثبت نشده است.</p></div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>تاریخ</th><th>ورزشکار</th><th>بابت کلاس</th><th>مبلغ</th><th>روش</th><th>توضیحات</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $p): ?>
                        <tr>
                            <td class="nowrap"><?php echo fmt_date($p['paid_at']); ?></td>
                            <td class="bold"><?php echo e(full_name($p['first_name'], $p['last_name'])); ?></td>
                            <td><?php echo e($p['class_title'] ?: '—'); ?></td>
                            <td class="bold nowrap"><?php echo fmt_money($p['amount']); ?></td>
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
<?php endif; ?>
