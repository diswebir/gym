<?php
/**
 * گزارش‌های مدیریتی
 */
require_login();
require_cap('finance');

$preset = (string) get('range', 'month');
$fromInput = trim((string) get('from'));
$toInput = trim((string) get('to'));

$today = today_iso();
switch ($preset) {
    case 'last_month':
        $from = date('Y-m-01', strtotime('-1 month'));
        $to = date('Y-m-t', strtotime('-1 month'));
        break;
    case 'quarter':
        $from = date('Y-m-d', strtotime('-3 months'));
        $to = $today;
        break;
    case 'year':
        [$jy] = gregorian_to_jalali((int) date('Y'), (int) date('n'), (int) date('j'));
        [$gy, $gm, $gd] = jalali_to_gregorian($jy, 1, 1);
        $from = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
        $to = $today;
        break;
    case 'custom':
        $parsedFrom = parse_date_input($fromInput);
        $parsedTo = parse_date_input($toInput);
        $from = $parsedFrom ?: date('Y-m-01');
        $to = $parsedTo ?: $today;
        break;
    default:
        $from = date('Y-m-01');
        $to = $today;
}

if ($to < $from) {
    [$from, $to] = [$to, $from];
}

$income = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at BETWEEN ? AND ?', [$from, $to]);
$paymentsCount = (int) db_val('SELECT COUNT(*) FROM payments WHERE paid_at BETWEEN ? AND ?', [$from, $to]);
$newAthletes = (int) db_val('SELECT COUNT(*) FROM athletes WHERE (join_date BETWEEN ? AND ?) OR (join_date IS NULL AND DATE(created_at) BETWEEN ? AND ?)', [$from, $to, $from, $to]);
$newEnrollments = (int) db_val('SELECT COUNT(*) FROM enrollments WHERE DATE(created_at) BETWEEN ? AND ?', [$from, $to]);
$attendance = db_one(
    "SELECT COUNT(*) AS total, SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present
     FROM attendance WHERE session_date BETWEEN ? AND ?",
    [$from, $to]
);
$attRate = $attendance && (int) $attendance['total'] > 0 ? ((float) $attendance['present'] / (float) $attendance['total']) * 100 : 0;
$canceled = (int) db_val('SELECT COUNT(*) FROM enrollments WHERE status = ? AND DATE(created_at) BETWEEN ? AND ?', ['cancelled', $from, $to]);

// درآمد به تفکیک نوع
$incomeByType = [];
foreach (db_all('SELECT ptype, COALESCE(SUM(amount),0) AS total FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY ptype ORDER BY total DESC', [$from, $to]) as $row) {
    $incomeByType[] = ['label' => payment_types()[$row['ptype']] ?? $row['ptype'], 'value' => (float) $row['total']];
}

// روند ماهانه (۶ ماه اخیر)
$monthlyIncome = [];
$monthlyEnroll = [];
foreach (last_jalali_months(6) as $m) {
    $monthlyIncome[] = ['label' => $m['label'], 'value' => (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at BETWEEN ? AND ?', [$m['start'], $m['end']])];
    $monthlyEnroll[] = ['label' => $m['label'], 'value' => (int) db_val('SELECT COUNT(*) FROM enrollments WHERE DATE(created_at) BETWEEN ? AND ?', [$m['start'], $m['end']])];
}

// ترکیب رشته‌ها
$sportColors = ['#0fa968', '#2563eb', '#f59e0b', '#7c3aed', '#e11d48', '#0891b2', '#65a30d', '#db2777'];
$sportData = [];
foreach (db_all('SELECT s.name, COUNT(x.id) AS c FROM sports s LEFT JOIN athlete_sports x ON x.sport_id = s.id GROUP BY s.id, s.name ORDER BY c DESC LIMIT 8') as $i => $row) {
    $sportData[] = ['label' => $row['name'], 'value' => (int) $row['c'], 'color' => $sportColors[$i % count($sportColors)]];
}

// نرخ حضور کلاس‌ها
$classAttendance = db_all(
    "SELECT c.name, COUNT(a.id) AS total,
            SUM(CASE WHEN a.status IN ('present','late') THEN 1 ELSE 0 END) AS present
     FROM classes c INNER JOIN attendance a ON a.class_id = c.id
     WHERE a.session_date BETWEEN ? AND ?
     GROUP BY c.id, c.name HAVING COUNT(a.id) > 0
     ORDER BY (SUM(CASE WHEN a.status IN ('present','late') THEN 1 ELSE 0 END) * 1.0 / COUNT(a.id)) DESC
     LIMIT 8",
    [$from, $to]
);

// مربیان
$coachStats = db_all(
    'SELECT co.id, co.first_name, co.last_name,
            (SELECT COUNT(*) FROM classes c WHERE c.coach_id = co.id) AS classes_count,
            (SELECT COUNT(DISTINCT e.athlete_id) FROM classes c INNER JOIN enrollments e ON e.class_id = c.id WHERE c.coach_id = co.id AND e.status = ?) AS athletes_count,
            (SELECT COUNT(*) FROM progress p WHERE p.coach_id = co.id) AS progress_count
     FROM coaches co WHERE co.active = 1 ORDER BY athletes_count DESC LIMIT 8',
    ['active']
);

// بدهکاران
$debtors = db_all(
    'SELECT a.id, a.first_name, a.last_name, a.photo, a.phone,
            SUM(CASE WHEN e.fee - e.discount - e.paid > 0 THEN e.fee - e.discount - e.paid ELSE 0 END) AS debt
     FROM athletes a INNER JOIN enrollments e ON e.athlete_id = a.id
     WHERE e.status = ? GROUP BY a.id, a.first_name, a.last_name, a.photo, a.phone
     HAVING SUM(CASE WHEN e.fee - e.discount - e.paid > 0 THEN e.fee - e.discount - e.paid ELSE 0 END) > 0
     ORDER BY debt DESC LIMIT 10',
    ['active']
);

// پرداخت‌ها به تفکیک روش
$methodStats = [];
foreach (db_all('SELECT method, COUNT(*) AS c, COALESCE(SUM(amount),0) AS total FROM payments WHERE paid_at BETWEEN ? AND ? GROUP BY method', [$from, $to]) as $row) {
    $methodStats[] = ['label' => payment_methods()[$row['method']] ?? $row['method'], 'value' => (float) $row['total']];
}

$pageTitle = 'گزارش‌ها';
$pageSubtitle = 'تحلیل عملکرد باشگاه در بازه ' . jdate_long($from) . ' تا ' . jdate_long($to);
$pageActions = '<button class="btn btn-outline btn-sm" type="button" data-print>' . icon('printer') . ' چاپ گزارش</button>';
?>

<div class="card mb-2">
    <form class="filter-bar" method="get" action="index.php" style="border-radius:var(--radius)">
        <input type="hidden" name="page" value="reports">
        <div class="field">
            <span class="field-label">بازه زمانی</span>
            <select name="range" data-auto-submit>
                <option value="month"<?= selected($preset, 'month') ?>>ماه جاری</option>
                <option value="last_month"<?= selected($preset, 'last_month') ?>>ماه گذشته</option>
                <option value="quarter"<?= selected($preset, 'quarter') ?>>سه ماه اخیر</option>
                <option value="year"<?= selected($preset, 'year') ?>>سال جاری شمسی</option>
                <option value="custom"<?= selected($preset, 'custom') ?>>بازه دلخواه</option>
            </select>
        </div>
        <div class="field" style="max-width:140px">
            <span class="field-label">از تاریخ</span>
            <input type="text" name="from" data-jalali value="<?= e($fromInput ?: jdate_input($from)) ?>">
        </div>
        <div class="field" style="max-width:140px">
            <span class="field-label">تا تاریخ</span>
            <input type="text" name="to" data-jalali value="<?= e($toInput ?: jdate_input($to)) ?>">
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال بازه</button>
        <a class="btn btn-outline btn-sm" href="<?= e(url('reports')) ?>">بازنشانی</a>
    </form>
</div>

<div class="stat-grid">
    <div class="stat stat-emerald">
        <span class="stat-icon"><?= icon('payments') ?></span>
        <span class="stat-label">مجموع درآمد</span>
        <span class="stat-value"><?= money($income, false) ?></span>
        <span class="stat-meta"><?= fa_num($paymentsCount) ?> تراکنش</span>
    </div>
    <div class="stat stat-blue">
        <span class="stat-icon"><?= icon('athletes') ?></span>
        <span class="stat-label">ورزشکاران جدید</span>
        <span class="stat-value"><?= fa_num($newAthletes) ?></span>
        <span class="stat-meta"><?= icon('enroll') ?> <?= fa_num($newEnrollments) ?> ثبت‌نام جدید</span>
    </div>
    <div class="stat stat-violet">
        <span class="stat-icon"><?= icon('attendance') ?></span>
        <span class="stat-label">نرخ حضور</span>
        <span class="stat-value"><?= fa_num($attRate, 0) ?>٪</span>
        <span class="stat-meta"><?= fa_num((int) ($attendance['total'] ?? 0)) ?> ثبت حضور</span>
    </div>
    <div class="stat stat-amber">
        <span class="stat-icon"><?= icon('close') ?></span>
        <span class="stat-label">ثبت‌نام لغوشده</span>
        <span class="stat-value"><?= fa_num($canceled) ?></span>
        <span class="stat-meta">در بازه انتخابی</span>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('payments') ?> درآمد ۶ ماه اخیر</h2>
        </div>
        <div class="card-body"><?= chart_line($monthlyIncome, ['color' => '#0fa968']) ?></div>
    </div>
    <div class="card">
        <div class="card-head">
            <h2><?= icon('enroll') ?> ثبت‌نام‌های ۶ ماه اخیر</h2>
        </div>
        <div class="card-body"><?= chart_bars($monthlyEnroll, ['color' => '#2563eb']) ?></div>
    </div>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('sports') ?> توزیع ورزشکاران در رشته‌ها</h2>
        </div>
        <div class="card-body">
            <div class="donut-wrap">
                <?= chart_donut($sportData) ?>
                <?= chart_legend($sportData) ?>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-head">
            <h2><?= icon('payments') ?> درآمد به تفکیک نوع و روش</h2>
        </div>
        <div class="card-body">
            <div class="form-section-title"><?= icon('wallet') ?> نوع پرداخت</div>
            <?php if (!$incomeByType): ?>
                <div class="chart-empty">داده‌ای در این بازه وجود ندارد.</div>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($incomeByType as $item): ?>
                        <?php $share = $income > 0 ? ($item['value'] / $income) * 100 : 0; ?>
                        <div class="progress-row">
                            <div class="between"><span><?= e($item['label']) ?></span><strong><?= money($item['value']) ?></strong></div>
                            <div class="progress-bar"><span style="width:<?= (int) $share ?>%"></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="divider"></div>
            <div class="chips">
                <?php foreach ($methodStats as $m): ?>
                    <span class="chip"><?= e($m['label']) ?>: <strong><?= money($m['value'], false) ?></strong></span>
                <?php endforeach; ?>
                <?php if (!$methodStats): ?><span class="muted small">—</span><?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2 mt-3">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('attendance') ?> نرخ حضور کلاس‌ها</h2>
        </div>
        <div class="card-body">
            <?php if (!$classAttendance): ?>
                <div class="chart-empty">حضوری در این بازه ثبت نشده است.</div>
            <?php else: ?>
                <div class="stack">
                    <?php foreach ($classAttendance as $c): ?>
                        <?php $rate = (int) $c['total'] > 0 ? ((int) $c['present'] / (int) $c['total']) * 100 : 0; ?>
                        <div class="progress-row">
                            <div class="between">
                                <span><?= e($c['name']) ?> <small class="muted">(<?= fa_num($c['present']) ?>/<?= fa_num($c['total']) ?>)</small></span>
                                <strong><?= fa_num($rate) ?>٪</strong>
                            </div>
                            <div class="progress-bar"><span style="width:<?= (int) $rate ?>%;background:<?= $rate >= 70 ? 'linear-gradient(90deg,#0fa968,#34d399)' : ($rate >= 40 ? 'linear-gradient(90deg,#f59e0b,#fbbf24)' : 'linear-gradient(90deg,#e11d48,#fb7185)') ?>"></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon('coach') ?> عملکرد مربیان</h2>
        </div>
        <div class="card-body tight">
            <?php if (!$coachStats): ?>
                <div class="empty-state"><p>مربی ثبت نشده است.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead><tr><th>مربی</th><th>کلاس</th><th>ورزشکار</th><th>رکورد پیشرفت</th></tr></thead>
                        <tbody>
                        <?php foreach ($coachStats as $co): ?>
                            <tr>
                                <td><a href="<?= e(url('coach_view', ['id' => $co['id']])) ?>"><?= e(trim($co['first_name'] . ' ' . $co['last_name'])) ?></a></td>
                                <td class="num"><?= fa_num($co['classes_count']) ?></td>
                                <td class="num"><?= fa_num($co['athletes_count']) ?></td>
                                <td class="num"><?= fa_num($co['progress_count']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head">
        <h2><?= icon('alert') ?> ورزشکاران دارای بدهی</h2>
        <div class="spacer"></div>
        <a class="btn btn-outline btn-sm" href="<?= e(url('enrollments', ['filter' => 'debt'])) ?>">مدیریت ثبت‌نام‌ها</a>
    </div>
    <?php if (!$debtors): ?>
        <div class="empty-state">
            <?= icon('check', 'icon-xl') ?>
            <p>هیچ ورزشکار بدهکاری وجود ندارد. همه شهریه‌ها تسویه شده است.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>ورزشکار</th><th>تلفن</th><th>مبلغ بدهی</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($debtors as $d): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <?= avatar($d, 'sm') ?>
                                <a class="name" href="<?= e(url('athlete_view', ['id' => $d['id'], 'tab' => 'payments'])) ?>"><?= e(full_name($d)) ?></a>
                            </div>
                        </td>
                        <td class="num"><?= e(fa_digits($d['phone'] ?: '—')) ?></td>
                        <td class="num" style="color:var(--danger);font-weight:700"><?= money($d['debt']) ?></td>
                        <td class="actions">
                            <a class="btn btn-outline btn-sm" href="<?= e(url('athlete_view', ['id' => $d['id'], 'tab' => 'payments'])) ?>">ثبت پرداخت</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card mt-3 no-print">
    <div class="card-head"><h2><?= icon('download') ?> خروجی داده‌ها</h2></div>
    <div class="card-body">
        <div class="btn-row">
            <a class="btn btn-outline btn-sm" href="<?= e(url('athletes', ['view' => 'export'])) ?>"><?= icon('athletes') ?> فهرست ورزشکاران</a>
            <a class="btn btn-outline btn-sm" href="<?= e(url('enrollments', ['view' => 'export'])) ?>"><?= icon('enroll') ?> ثبت‌نام‌ها</a>
            <a class="btn btn-outline btn-sm" href="<?= e(url('payments', ['view' => 'export', 'from' => jdate_input($from), 'to' => jdate_input($to)])) ?>"><?= icon('payments') ?> پرداخت‌های این بازه</a>
            <a class="btn btn-outline btn-sm" href="<?= e(url('progress', ['view' => 'export'])) ?>"><?= icon('progress') ?> رکوردهای پیشرفت</a>
        </div>
    </div>
</div>
