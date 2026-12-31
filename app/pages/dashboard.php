<?php
/**
 * داشبورد مدیریتی
 */
$scope = coach_scope();
$isCoach = $scope !== null;

$pageActions = '<a class="btn btn-primary btn-sm" href="' . e(url('athlete_new')) . '">' . icon('plus') . ' ورزشکار جدید</a>'
    . '<a class="btn btn-outline btn-sm" href="' . e(url('class_new')) . '">' . icon('classes') . ' کلاس جدید</a>';

/* ------------------------------ آمار کلی ------------------------------ */
if ($isCoach) {
    $totalAthletes = (int) db_val(
        'SELECT COUNT(DISTINCT e.athlete_id) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE c.coach_id = ?',
        [$scope]
    );
    $totalClasses = (int) db_val('SELECT COUNT(*) FROM classes WHERE coach_id = ? AND active = 1', [$scope]);
} else {
    $totalAthletes = db_count('athletes', 'status = ?', ['active']);
    $totalClasses = db_count('classes', 'active = 1');
}
$totalCoaches = db_count('coaches', 'active = 1');
$totalSports = db_count('sports', 'active = 1');
$totalEnrollments = $isCoach
    ? (int) db_val('SELECT COUNT(*) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE c.coach_id = ? AND e.status = ?', [$scope, 'active'])
    : db_count('enrollments', 'status = ?', ['active']);

$today = today_iso();
$monthStart = date('Y-m-01');
$incomeThisMonth = $isCoach ? 0 : (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at <= ?', [$monthStart, $today]);
$incomeLastMonth = $isCoach ? 0 : (float) db_val(
    'SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at < ?',
    [date('Y-m-01', strtotime('-1 month')), $monthStart]
);
$incomeDelta = $incomeLastMonth > 0 ? (($incomeThisMonth - $incomeLastMonth) / $incomeLastMonth) * 100 : 0;

$newAthletesMonth = (int) db_val(
    'SELECT COUNT(*) FROM athletes WHERE join_date >= ? OR (join_date IS NULL AND created_at >= ?)',
    [$monthStart, $monthStart . ' 00:00:00']
);

$unpaid = 0.0;
if (!$isCoach) {
    $unpaid = (float) db_val('SELECT COALESCE(SUM(CASE WHEN fee - discount - paid > 0 THEN fee - discount - paid ELSE 0 END),0) FROM enrollments WHERE status = ?', ['active']);
}

$attStats = $isCoach
    ? db_one(
        "SELECT COUNT(*) AS total, SUM(CASE WHEN a.status IN ('present','late') THEN 1 ELSE 0 END) AS present
         FROM attendance a INNER JOIN classes c ON c.id = a.class_id
         WHERE c.coach_id = ? AND a.session_date >= ?",
        [$scope, date('Y-m-d', strtotime('-30 days'))]
    )
    : db_one(
        "SELECT COUNT(*) AS total, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present
         FROM attendance WHERE session_date >= ?",
        [date('Y-m-d', strtotime('-30 days'))]
    );
$attRate = $attStats && (int) $attStats['total'] > 0 ? ((float) $attStats['present'] / (float) $attStats['total']) * 100 : 0;

/* ------------------------------ کلاس‌های امروز ------------------------------ */
$todayWeekday = weekday_index_from_date($today);
$classesToday = $isCoach
    ? db_all('SELECT c.*, s.name AS sport_name, co.first_name, co.last_name FROM classes c LEFT JOIN sports s ON s.id = c.sport_id LEFT JOIN coaches co ON co.id = c.coach_id WHERE c.active = 1 AND c.coach_id = ? ORDER BY c.start_time', [$scope])
    : db_all('SELECT c.*, s.name AS sport_name, co.first_name, co.last_name FROM classes c LEFT JOIN sports s ON s.id = c.sport_id LEFT JOIN coaches co ON co.id = c.coach_id WHERE c.active = 1 ORDER BY c.start_time');
$classesToday = array_values(array_filter($classesToday, static function ($c) use ($todayWeekday) {
    return in_array($todayWeekday, days_array($c['days']), true);
}));

// تعداد ثبت‌نامی هر کلاس
$classCounts = [];
foreach (db_all('SELECT class_id, COUNT(*) AS c FROM enrollments WHERE status = ? GROUP BY class_id', ['active']) as $row) {
    $classCounts[(int) $row['class_id']] = (int) $row['c'];
}

/* ------------------------------ نمودارها ------------------------------ */
$months = last_jalali_months(6);
$enrollSeries = [];
$incomeSeries = [];
foreach ($months as $m) {
    $enrollCount = $isCoach
        ? (int) db_val(
            'SELECT COUNT(*) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE c.coach_id = ? AND e.created_at >= ? AND e.created_at <= ?',
            [$scope, $m['start'] . ' 00:00:00', $m['end'] . ' 23:59:59']
        )
        : (int) db_val('SELECT COUNT(*) FROM enrollments WHERE created_at >= ? AND created_at <= ?', [$m['start'] . ' 00:00:00', $m['end'] . ' 23:59:59']);
    $enrollSeries[] = ['label' => $m['label'], 'value' => $enrollCount];
    if (!$isCoach) {
        $incomeSeries[] = ['label' => $m['label'], 'value' => (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at <= ?', [$m['start'], $m['end']])];
    }
}

$sportColors = ['#0fa968', '#2563eb', '#f59e0b', '#7c3aed', '#e11d48', '#0891b2', '#65a30d', '#db2777'];
$sportRows = db_all(
    'SELECT s.name, COUNT(a.id) AS c FROM sports s LEFT JOIN athlete_sports a ON a.sport_id = s.id GROUP BY s.id, s.name ORDER BY c DESC LIMIT 6'
);
$sportData = [];
foreach ($sportRows as $i => $row) {
    $sportData[] = ['label' => $row['name'], 'value' => (int) $row['c'], 'color' => $sportColors[$i % count($sportColors)]];
}

$recentAthletes = $isCoach
    ? db_all(
        'SELECT DISTINCT a.* FROM athletes a
         INNER JOIN enrollments e ON e.athlete_id = a.id
         INNER JOIN classes c ON c.id = e.class_id
         WHERE c.coach_id = ? ORDER BY a.id DESC LIMIT 5',
        [$scope]
    )
    : db_all('SELECT * FROM athletes ORDER BY id DESC LIMIT 5');

$expiring = $isCoach
    ? db_all(
        'SELECT e.*, a.first_name, a.last_name, a.photo, c.name AS class_name
         FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id
         WHERE e.status = ? AND e.end_date IS NOT NULL AND e.end_date BETWEEN ? AND ? AND c.coach_id = ?
         ORDER BY e.end_date LIMIT 6',
        ['active', $today, date('Y-m-d', strtotime('+10 days')), $scope]
    )
    : db_all(
        'SELECT e.*, a.first_name, a.last_name, a.photo, c.name AS class_name
         FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id
         WHERE e.status = ? AND e.end_date IS NOT NULL AND e.end_date BETWEEN ? AND ?
         ORDER BY e.end_date LIMIT 6',
        ['active', $today, date('Y-m-d', strtotime('+10 days'))]
    );

$pendingAttendance = [];
foreach ($classesToday as $c) {
    $recorded = (int) db_val('SELECT COUNT(*) FROM attendance WHERE class_id = ? AND session_date = ?', [$c['id'], $today]);
    if ($recorded === 0) {
        $pendingAttendance[] = $c;
    }
}
?>

<?php if ($isCoach): ?>
    <div class="note mb-2">
        <?= icon('info') ?>
        <span>شما با نقش <strong>مربی</strong> وارد شده‌اید؛ آمار این صفحه فقط مربوط به کلاس‌های شما است.</span>
    </div>
<?php endif; ?>

<div class="stat-grid">
    <div class="stat stat-emerald">
        <span class="stat-icon"><?= icon('athletes') ?></span>
        <span class="stat-label">ورزشکاران فعال</span>
        <span class="stat-value"><?= fa_num($totalAthletes) ?></span>
        <span class="stat-meta"><?= icon('plus') ?> <?= fa_num($newAthletesMonth) ?> نفر در ماه جاری</span>
    </div>
    <div class="stat stat-blue">
        <span class="stat-icon"><?= icon('classes') ?></span>
        <span class="stat-label">کلاس‌های فعال</span>
        <span class="stat-value"><?= fa_num($totalClasses) ?></span>
        <span class="stat-meta"><?= icon('enroll') ?> <?= fa_num($totalEnrollments) ?> ثبت‌نام فعال</span>
    </div>
    <div class="stat stat-violet">
        <span class="stat-icon"><?= icon('attendance') ?></span>
        <span class="stat-label">نرخ حضور (۳۰ روز)</span>
        <span class="stat-value"><?= fa_num($attRate, 0) ?>٪</span>
        <span class="stat-meta"><?= icon('check') ?> <?= fa_num((int) ($attStats['present'] ?? 0)) ?> حضور از <?= fa_num((int) ($attStats['total'] ?? 0)) ?> مورد</span>
    </div>
    <?php if ($isCoach): ?>
        <div class="stat stat-amber">
            <span class="stat-icon"><?= icon('coach') ?></span>
            <span class="stat-label">تعداد مربیان باشگاه</span>
            <span class="stat-value"><?= fa_num($totalCoaches) ?></span>
            <span class="stat-meta"><?= icon('sports') ?> <?= fa_num($totalSports) ?> رشته ورزشی</span>
        </div>
    <?php else: ?>
        <div class="stat stat-amber">
            <span class="stat-icon"><?= icon('payments') ?></span>
            <span class="stat-label">درآمد ماه جاری</span>
            <span class="stat-value"><?= money($incomeThisMonth) ?></span>
            <span class="stat-meta">
                <?php if ($incomeLastMonth <= 0): ?>
                    <span class="muted"><?= icon('payments') ?> ماه قبل دریافتی ثبت نشده</span>
                <?php elseif ($incomeDelta >= 0): ?>
                    <span class="up"><?= icon('progress') ?> <?= fa_num(abs($incomeDelta), 0) ?>٪ رشد</span> نسبت به ماه قبل
                <?php else: ?>
                    <span class="down"><?= icon('progress') ?> <?= fa_num(abs($incomeDelta), 0) ?>٪ کاهش</span> نسبت به ماه قبل
                <?php endif; ?>
            </span>
        </div>
        <div class="stat stat-rose">
            <span class="stat-icon"><?= icon('alert') ?></span>
            <span class="stat-label">شهریه معوق</span>
            <span class="stat-value"><?= money($unpaid) ?></span>
            <span class="stat-meta"><?= icon('enroll') ?> از ثبت‌نام‌های فعال</span>
        </div>
    <?php endif; ?>
</div>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('calendar') ?> کلاس‌های امروز <span class="badge badge-muted"><?= e(jdate_long($today, true)) ?></span></h2>
            <div class="spacer"></div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('classes')) ?>">همه کلاس‌ها</a>
        </div>
        <?php if (!$classesToday): ?>
            <div class="empty-state">
                <?= icon('calendar', 'icon-xl') ?>
                <h3>امروز کلاسی برگزار نمی‌شود</h3>
                <p>می‌توانید روزهای برگزاری کلاس‌ها را از بخش مدیریت کلاس‌ها تنظیم کنید.</p>
            </div>
        <?php else: ?>
            <div class="session-list">
                <?php foreach ($classesToday as $c): ?>
                    <?php $filled = $classCounts[(int) $c['id']] ?? 0; ?>
                    <div class="session-item">
                        <div class="session-time">
                            <?= e(fa_digits(substr((string) $c['start_time'], 0, 5))) ?>
                            <small><?= e(fa_digits(substr((string) $c['end_time'], 0, 5))) ?></small>
                        </div>
                        <div class="session-body">
                            <strong><?= e($c['name']) ?></strong>
                            <small>
                                <?= e($c['sport_name'] ?: 'بدون رشته') ?>
                                · <?= e(trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? '')) ?: 'مربی تعیین نشده') ?>
                                · <?= fa_num($filled) ?>/<?= fa_num($c['capacity']) ?> نفر
                                <?= $c['room'] ? ' · ' . e($c['room']) : '' ?>
                            </small>
                        </div>
                        <div class="session-actions">
                            <a class="btn btn-sm btn-soft" href="<?= e(url('attendance', ['class_id' => $c['id'], 'date' => jdate_input($today)])) ?>" title="ثبت حضور"><?= icon('attendance') ?> حضور</a>
                            <a class="btn-icon" href="<?= e(url('class_view', ['id' => $c['id']])) ?>" title="جزئیات کلاس"><?= icon('eye') ?></a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon('sports') ?> ترکیب رشته‌های ورزشی</h2>
        </div>
        <div class="card-body">
            <?php if (!$sportData): ?>
                <div class="chart-empty">هنوز رشته‌ای ثبت نشده است.</div>
            <?php else: ?>
                <div class="donut-wrap">
                    <?= chart_donut($sportData) ?>
                    <?= chart_legend($sportData) ?>
                </div>
                <div class="divider"></div>
                <a class="btn btn-outline btn-sm btn-block" href="<?= e(url('sports')) ?>"><?= icon('sports') ?> مدیریت رشته‌ها</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('enroll') ?> ثبت‌نام‌های ۶ ماه اخیر</h2>
            <div class="spacer"></div>
            <span class="badge badge-success"><?= fa_num(array_sum(array_column($enrollSeries, 'value'))) ?> ثبت‌نام</span>
        </div>
        <div class="card-body">
            <?= chart_bars($enrollSeries, ['color' => '#0fa968']) ?>
        </div>
    </div>

    <?php if ($isCoach): ?>
        <div class="card">
            <div class="card-head">
                <h2><?= icon('athlete') ?> ورزشکاران اخیر</h2>
            </div>
            <div class="card-body tight">
                <?php if (!$recentAthletes): ?>
                    <div class="empty-state"><p>هنوز ورزشکاری ثبت نشده است.</p></div>
                <?php else: ?>
                    <div class="session-list">
                        <?php foreach ($recentAthletes as $a): ?>
                            <div class="session-item">
                                <?= avatar($a, 'sm') ?>
                                <div class="session-body">
                                    <strong><?= e(full_name($a)) ?></strong>
                                    <small>عضو از <?= e(jdate_long($a['join_date'] ?: $a['created_at'])) ?></small>
                                </div>
                                <?= athlete_status_badge($a['status']) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="card">
            <div class="card-head">
                <h2><?= icon('payments') ?> درآمد ۶ ماه اخیر</h2>
                <div class="spacer"></div>
                <a class="btn btn-outline btn-sm" href="<?= e(url('payments')) ?>">جزئیات</a>
            </div>
            <div class="card-body">
                <?= chart_line($incomeSeries, ['color' => '#2563eb']) ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('alert') ?> شهریه‌های نزدیک به پایان</h2>
            <div class="spacer"></div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('enrollments', ['filter' => 'expiring'])) ?>">مشاهده همه</a>
        </div>
        <div class="card-body tight">
            <?php if (!$expiring): ?>
                <div class="empty-state">
                    <?= icon('check', 'icon-xl') ?>
                    <p>در ۱۰ روز آینده هیچ شهریه‌ای به پایان نمی‌رسد.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead>
                        <tr>
                            <th>ورزشکار</th>
                            <th>کلاس</th>
                            <th>پایان</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($expiring as $row): ?>
                            <?php $days = days_until($row['end_date']); ?>
                            <tr>
                                <td>
                                    <div class="cell-person">
                                        <?= avatar($row, 'sm') ?>
                                        <span class="name"><?= e(full_name($row)) ?></span>
                                    </div>
                                </td>
                                <td class="hide-sm"><?= e($row['class_name']) ?></td>
                                <td>
                                    <?= badge($days < 0 ? 'منقضی' : fa_num($days) . ' روز مانده', $days < 0 ? 'danger' : ($days <= 3 ? 'warning' : 'info')) ?>
                                </td>
                                <td class="actions">
                                    <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $row['athlete_id'], 'tab' => 'enrollments'])) ?>" title="پرونده"><?= icon('eye') ?></a>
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
            <h2><?= icon('attendance') ?> حضور و غیاب ثبت نشده امروز</h2>
        </div>
        <div class="card-body tight">
            <?php if (!$pendingAttendance): ?>
                <div class="empty-state">
                    <?= icon('check', 'icon-xl') ?>
                    <p>همه کلاس‌های امروز ثبت حضور شده‌اند. آفرین!</p>
                </div>
            <?php else: ?>
                <div class="session-list">
                    <?php foreach ($pendingAttendance as $c): ?>
                        <div class="session-item">
                            <div class="session-time"><?= e(fa_digits(substr((string) $c['start_time'], 0, 5))) ?><small>امروز</small></div>
                            <div class="session-body">
                                <strong><?= e($c['name']) ?></strong>
                                <small><?= e(trim(($c['first_name'] ?? '') . ' ' . ($c['last_name'] ?? ''))) ?: 'مربی تعیین نشده' ?></small>
                            </div>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('attendance', ['class_id' => $c['id']])) ?>">ثبت حضور</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-foot">
            <div class="quick-actions">
                <?php if (has_cap('edit')): ?>
                    <a class="btn btn-outline btn-sm" href="<?= e(url('enrollments')) ?>"><?= icon('enroll') ?> ثبت‌نام جدید</a>
                <?php endif; ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('progress')) ?>"><?= icon('progress') ?> ثبت پیشرفت</a>
            </div>
            <?php if (has_cap('finance')): ?>
                <a class="btn btn-soft btn-sm" href="<?= e(url('reports')) ?>"><?= icon('reports') ?> گزارش‌ها</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$isCoach && $recentAthletes): ?>
    <div class="card mt-3">
        <div class="card-head">
            <h2><?= icon('athletes') ?> آخرین ورزشکاران ثبت‌شده</h2>
            <div class="spacer"></div>
            <a class="btn btn-outline btn-sm" href="<?= e(url('athletes')) ?>">لیست کامل</a>
        </div>
        <div class="card-body tight">
            <div class="table-wrap">
                <table class="table table-compact">
                    <thead>
                    <tr>
                        <th>ورزشکار</th>
                        <th>تلفن</th>
                        <th>تاریخ عضویت</th>
                        <th>وضعیت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentAthletes as $a): ?>
                        <tr>
                            <td>
                                <div class="cell-person">
                                    <?= avatar($a, 'sm') ?>
                                    <span>
                                        <span class="name"><?= e(full_name($a)) ?></span>
                                        <span class="sub"><?= e(age_from_birth($a['birth_date'])) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td class="num"><?= e(fa_digits($a['phone'] ?: '—')) ?></td>
                            <td><?= e(jdate_long($a['join_date'] ?: $a['created_at'])) ?></td>
                            <td><?= athlete_status_badge($a['status']) ?></td>
                            <td class="actions">
                                <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $a['id']])) ?>" title="پرونده"><?= icon('eye') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
