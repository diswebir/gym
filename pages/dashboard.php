<?php
/** داشبورد */
require_perm('view_dashboard');

$scope = athlete_scope_id();
$isAthlete = $scope > 0;
$todayIdx = today_day_index();

if ($isAthlete) {
    $myClasses = fetch_all(
        'SELECT c.*, d.name AS discipline_name, co.full_name AS coach_name
         FROM {prefix}class_enrollments e
         JOIN {prefix}classes c ON c.id = e.class_id
         LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
         LEFT JOIN {prefix}coaches co ON co.id = c.coach_id
         WHERE e.athlete_id = ? AND e.status = "active" ORDER BY c.start_time',
        [$scope]
    );
    $todayClasses = array_values(array_filter($myClasses, fn($c) => in_array($todayIdx, array_map('intval', explode(',', $c['days'])), true)));
    $myDiscs = fetch_all(
        'SELECT ad.*, d.name, d.color FROM {prefix}athlete_disciplines ad
         JOIN {prefix}disciplines d ON d.id = ad.discipline_id
         WHERE ad.athlete_id = ? AND ad.status = "active"',
        [$scope]
    );
    $progressRows = fetch_all('SELECT * FROM {prefix}progress_logs WHERE athlete_id = ? ORDER BY log_date DESC, id DESC LIMIT 6', [$scope]);
    $goals = fetch_all('SELECT * FROM {prefix}goals WHERE athlete_id = ? ORDER BY status, deadline LIMIT 5', [$scope]);
    $attTotal = (int) fetch_column('SELECT COUNT(*) FROM {prefix}attendance WHERE athlete_id = ?', [$scope]);
    $attPresent = (int) fetch_column('SELECT COUNT(*) FROM {prefix}attendance WHERE athlete_id = ? AND status IN ("present","late")', [$scope]);
    $attRate = $attTotal ? round($attPresent * 100 / $attTotal) : 0;
    $logCount = (int) fetch_column('SELECT COUNT(*) FROM {prefix}progress_logs WHERE athlete_id = ?', [$scope]);
    $athlete = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$scope]);

    layout_header('داشبورد', 'dashboard');
    page_heading('سلام، ' . ($athlete['full_name'] ?? 'ورزشکار عزیز'),
        'خلاصه کلاس‌ها، رشته‌ها و روند پیشرفت شما',
        '<a class="btn btn-primary" href="' . e(url('progress', ['tab' => 'chart', 'athlete_id' => $scope])) . '">نمودار پیشرفت من</a>');
    ?>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-icon teal"><?= nav_icon('classes') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(count($myClasses)) ?></div><div class="stat-label">کلاس‌های ثبت‌نامی</div></div></div>
        <div class="stat-card"><span class="stat-icon blue"><?= nav_icon('disciplines') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(count($myDiscs)) ?></div><div class="stat-label">رشته‌های ورزشی</div></div></div>
        <div class="stat-card"><span class="stat-icon purple"><?= nav_icon('progress') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($logCount) ?></div><div class="stat-label">سوابق پیشرفت</div></div></div>
        <div class="stat-card"><span class="stat-icon green"><?= nav_icon('enrollments') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($attRate) ?>٪</div><div class="stat-label">نرخ حضور</div></div></div>
    </div>

    <div class="grid-2">
        <div class="card">
            <div class="card-head"><h2>کلاس‌های امروز (<?= e(day_name($todayIdx)) ?>)</h2></div>
            <div class="card-body no-pad">
                <?php if (!$todayClasses): empty_state('امروز کلاسی برای شما برنامه‌ریزی نشده است.'); else: ?>
                <div class="table-wrap"><table class="data-table"><thead><tr><th>کلاس</th><th>مربی</th><th>زمان</th><th>مکان</th></tr></thead><tbody>
                <?php foreach ($todayClasses as $c): ?>
                    <tr><td class="cell-main"><?= e($c['title']) ?><span class="cell-sub"><?= e($c['discipline_name']) ?></span></td>
                    <td><?= e($c['coach_name'] ?: '—') ?></td><td><?= e($c['start_time'] . ' – ' . $c['end_time']) ?></td><td><?= e($c['room'] ?: '—') ?></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-head"><h2>آخرین روند پیشرفت</h2><a class="btn btn-sm btn-secondary" href="<?= e(url('progress')) ?>">همه سوابق</a></div>
            <div class="card-body">
                <?php if (!$progressRows): empty_state('هنوز گزارشی ثبت نشده است.'); else: ?>
                <div class="timeline">
                <?php foreach ($progressRows as $r): ?>
                    <div class="timeline-item">
                        <div class="timeline-meta"><?= e(persian_date($r['log_date'])) ?></div>
                        <div class="timeline-title"><?= e($r['title'] ?: 'ارزیابی پیشرفت') ?></div>
                        <div class="cell-sub"><?php
                            $bits = [];
                            if ($r['weight_kg'] !== null) $bits[] = 'وزن: ' . $r['weight_kg'] . ' کیلوگرم';
                            if ($r['strength_score'] !== null) $bits[] = 'قدرت: ' . $r['strength_score'];
                            if ($r['endurance_score'] !== null) $bits[] = 'استقامت: ' . $r['endurance_score'];
                            echo e(implode(' · ', $bits));
                        ?></div>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h2>اهداف من</h2></div>
        <div class="card-body no-pad">
            <?php if (!$goals): empty_state('هدفی تعریف نشده است.'); else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>هدف</th><th>پیشرفت</th><th>مهلت</th><th>وضعیت</th></tr></thead><tbody>
            <?php foreach ($goals as $g):
                $target = (float) ($g['target_value'] ?? 0);
                $current = (float) ($g['current_value'] ?? 0);
                $pct = $target > 0 ? min(100, max(0, (int) round($current * 100 / $target))) : 0;
            ?>
                <tr><td class="cell-main"><?= e($g['title']) ?></td>
                <td style="min-width:180px"><div class="progress-track"><div class="progress-fill<?= $pct >= 100 ? ' full' : '' ?>" style="width:<?= $pct ?>%"></div></div><small class="cell-sub"><?= e($current) ?> / <?= e($target) ?> <?= e($g['unit']) ?></small></td>
                <td><?= e(persian_date($g['deadline'])) ?></td>
                <td><?= status_badge($g['status']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    layout_footer();
    exit;
}

// --------------------------------------------------------------------------
// داشبورد مدیر / مربی
// --------------------------------------------------------------------------
$athletesCount = (int) fetch_column('SELECT COUNT(*) FROM {prefix}athletes WHERE status = "active"');
$coachesCount  = (int) fetch_column('SELECT COUNT(*) FROM {prefix}coaches WHERE status = "active"');
$discCount     = (int) fetch_column('SELECT COUNT(*) FROM {prefix}disciplines WHERE status = "active"');
$classesCount  = (int) fetch_column('SELECT COUNT(*) FROM {prefix}classes WHERE status = "active"');
$enrollCount   = (int) fetch_column('SELECT COUNT(*) FROM {prefix}class_enrollments e JOIN {prefix}classes c ON c.id = e.class_id WHERE e.status = "active" AND c.status = "active"');
$logCount      = (int) fetch_column('SELECT COUNT(*) FROM {prefix}progress_logs');

$attRows = fetch_all('SELECT status, COUNT(*) AS cnt FROM {prefix}attendance WHERE session_date >= ? GROUP BY status', [date('Y-m-d', strtotime('-30 days'))]);
$attMap = [];
foreach ($attRows as $r) { $attMap[$r['status']] = (int) $r['cnt']; }
$attTotal = array_sum($attMap);
$attRate = $attTotal ? round((($attMap['present'] ?? 0) + ($attMap['late'] ?? 0)) * 100 / $attTotal) : 0;

$allClasses = fetch_all('SELECT c.*, d.name AS discipline_name, co.full_name AS coach_name,
    (SELECT COUNT(*) FROM {prefix}class_enrollments e WHERE e.class_id = c.id AND e.status = "active") AS enrolled
    FROM {prefix}classes c
    LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
    LEFT JOIN {prefix}coaches co ON co.id = c.coach_id
    WHERE c.status = "active" ORDER BY c.start_time');
$todayClasses = array_values(array_filter($allClasses, fn($c) => in_array($todayIdx, array_map('intval', explode(',', $c['days'])), true)));

$recentLogs = fetch_all('SELECT p.*, a.full_name AS athlete_name, d.name AS discipline_name
    FROM {prefix}progress_logs p
    JOIN {prefix}athletes a ON a.id = p.athlete_id
    LEFT JOIN {prefix}disciplines d ON d.id = p.discipline_id
    ORDER BY p.log_date DESC, p.id DESC LIMIT 6');

$newAthletes = fetch_all('SELECT * FROM {prefix}athletes ORDER BY join_date DESC, id DESC LIMIT 6');

$monthLabels = []; $monthValues = [];
$faMonths = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
for ($i = 5; $i >= 0; $i--) {
    $start = date('Y-m-01', strtotime("-$i months"));
    $end = date('Y-m-01', strtotime('-' . ($i - 1) . ' months'));
    $monthValues[] = (int) fetch_column('SELECT COUNT(*) FROM {prefix}athletes WHERE join_date >= ? AND join_date < ?', [$start, $end]);
    [$jy, $jm] = jalali_from_gregorian((int) date('Y', strtotime($start)), (int) date('n', strtotime($start)), 15);
    $monthLabels[] = $faMonths[$jm - 1] . ' ' . persian_digits($jy % 100);
}

layout_header('داشبورد', 'dashboard');
page_heading('داشبورد باشگاه', setting('club_subtitle', 'نمای کلی از وضعیت باشگاه'),
    '<a class="btn btn-primary" href="' . e(url('classes', ['action' => 'create'])) . '">+ کلاس جدید</a>'
    . '<a class="btn btn-secondary" href="' . e(url('athletes', ['action' => 'create'])) . '">+ ورزشکار جدید</a>'
    . '<button class="btn btn-secondary" type="button" data-print>چاپ</button>');
?>
<div class="stats-grid">
    <div class="stat-card"><span class="stat-icon teal"><?= nav_icon('athletes') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($athletesCount) ?></div><div class="stat-label">ورزشکاران فعال</div></div></div>
    <div class="stat-card"><span class="stat-icon blue"><?= nav_icon('classes') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($classesCount) ?></div><div class="stat-label">کلاس‌های فعال</div></div></div>
    <div class="stat-card"><span class="stat-icon orange"><?= nav_icon('enrollments') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($enrollCount) ?></div><div class="stat-label">ثبت‌نام‌های فعال</div></div></div>
    <div class="stat-card"><span class="stat-icon purple"><?= nav_icon('disciplines') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($discCount) ?></div><div class="stat-label">رشته‌های ورزشی</div></div></div>
    <div class="stat-card"><span class="stat-icon green"><?= nav_icon('coaches') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($coachesCount) ?></div><div class="stat-label">مربیان فعال</div></div></div>
    <div class="stat-card"><span class="stat-icon teal"><?= nav_icon('progress') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($attRate) ?>٪</div><div class="stat-label">نرخ حضور (۳۰ روز)</div><div class="stat-hint"><?= persian_digits($logCount) ?> سابقه پیشرفت</div></div></div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-head"><h2>ثبت‌نام ورزشکاران (۶ ماه اخیر)</h2><small>بر اساس تاریخ عضویت</small></div>
        <div class="card-body"><?= svg_bar_chart($monthLabels, $monthValues) ?></div>
    </div>
    <div class="card">
        <div class="card-head"><h2>کلاس‌های امروز (<?= e(day_name($todayIdx)) ?>)</h2><a class="btn btn-sm btn-secondary" href="<?= e(url('classes')) ?>">همه کلاس‌ها</a></div>
        <div class="card-body no-pad">
            <?php if (!$todayClasses): empty_state('امروز برنامه کلاسی وجود ندارد.'); else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>کلاس</th><th>مربی</th><th>زمان</th><th>ظرفیت</th></tr></thead><tbody>
            <?php foreach ($todayClasses as $c):
                $pct = $c['capacity'] > 0 ? min(100, (int) round($c['enrolled'] * 100 / $c['capacity'])) : 0;
            ?>
                <tr><td class="cell-main"><a href="<?= e(url('classes', ['action' => 'view', 'id' => $c['id']])) ?>"><?= e($c['title']) ?></a><span class="cell-sub"><?= e($c['discipline_name'] . ' · ' . $c['room']) ?></span></td>
                <td><?= e($c['coach_name'] ?: '—') ?></td>
                <td class="num"><?= e($c['start_time']) ?></td>
                <td style="min-width:110px"><div class="progress-track"><div class="progress-fill<?= $pct >= 90 ? ' warn' : '' ?>" style="width:<?= $pct ?>%"></div></div><small class="cell-sub"><?= persian_digits($c['enrolled'] . ' / ' . $c['capacity']) ?></small></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-head"><h2>آخرین روندهای پیشرفت</h2><a class="btn btn-sm btn-secondary" href="<?= e(url('progress')) ?>">مدیریت پیشرفت</a></div>
        <div class="card-body">
            <?php if (!$recentLogs): empty_state('هنوز گزارشی ثبت نشده است.'); else: ?>
            <div class="timeline">
            <?php foreach ($recentLogs as $r): ?>
                <div class="timeline-item">
                    <div class="timeline-meta"><?= e(persian_date($r['log_date'])) ?> · <?= e($r['discipline_name'] ?: 'عمومی') ?></div>
                    <div class="timeline-title"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $r['athlete_id']])) ?>"><?= e($r['athlete_name']) ?></a> — <?= e($r['title'] ?: 'ارزیابی') ?></div>
                    <div class="cell-sub"><?php
                        $b = [];
                        if ($r['weight_kg'] !== null) $b[] = 'وزن ' . $r['weight_kg'] . ' کیلوگرم';
                        if ($r['strength_score'] !== null) $b[] = 'قدرت ' . $r['strength_score'];
                        if ($r['endurance_score'] !== null) $b[] = 'استقامت ' . $r['endurance_score'];
                        if ($r['rating']) $b[] = str_repeat('★', (int) $r['rating']);
                        echo e(implode(' · ', $b));
                    ?></div>
                </div>
            <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h2>جدیدترین ورزشکاران</h2><a class="btn btn-sm btn-secondary" href="<?= e(url('athletes')) ?>">همه ورزشکاران</a></div>
        <div class="card-body no-pad">
            <?php if (!$newAthletes): empty_state('ورزشکاری ثبت نشده است.'); else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>نام</th><th>تلفن</th><th>عضویت</th><th>وضعیت</th></tr></thead><tbody>
            <?php foreach ($newAthletes as $a): ?>
                <tr><td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $a['id']])) ?>"><?= e($a['full_name']) ?></a></td>
                <td dir="ltr" style="text-align:right"><?= e($a['phone']) ?></td>
                <td><?= e(persian_date($a['join_date'])) ?></td>
                <td><?= status_badge($a['status']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php layout_footer(); ?>
