<?php
/**
 * جزئیات کلاس و لیست ثبت‌نام‌شدگان
 */
require_login();

$id = int_get('id');
$class = db_one(
    'SELECT c.*, s.name AS sport_name, s.color AS sport_color, co.first_name AS coach_first, co.last_name AS coach_last
     FROM classes c LEFT JOIN sports s ON s.id = c.sport_id LEFT JOIN coaches co ON co.id = c.coach_id
     WHERE c.id = ?',
    [$id]
);
if (!$class) {
    flash_error('کلاس مورد نظر پیدا نشد.');
    redirect(url('classes'));
}
if (!can_access_class($id)) {
    deny('این کلاس به شما اختصاص داده نشده است.');
}

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'enroll') {
        require_cap('edit');
        $athleteId = int_post('athlete_id');
        if ($athleteId <= 0) {
            flash_error('ورزشکار را انتخاب کنید.');
            redirect(url('class_view', ['id' => $id]));
        }
        if (db_val('SELECT id FROM enrollments WHERE athlete_id = ? AND class_id = ?', [$athleteId, $id])) {
            flash_error('این ورزشکار قبلاً در این کلاس ثبت‌نام شده است.');
            redirect(url('class_view', ['id' => $id]));
        }
        $enrolled = (int) db_val('SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status = ?', [$id, 'active']);
        if ($enrolled >= (int) $class['capacity']) {
            flash_error('ظرفیت کلاس تکمیل است. ابتدا ظرفیت را افزایش دهید.');
            redirect(url('class_view', ['id' => $id]));
        }
        $fee = num_or_null(post('fee'));
        $startDate = parse_date_input(post('start_date'));
        if ($startDate === false || $startDate === null) {
            $startDate = date('Y-m-d');
        }
        $endDate = parse_date_input(post('end_date'));
        if ($endDate === false || $endDate === null) {
            $endDate = date('Y-m-d', strtotime($startDate . ' +1 month'));
        }
        db_insert('enrollments', [
            'athlete_id' => $athleteId,
            'class_id' => $id,
            'status' => 'active',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'fee' => $fee !== null ? $fee : (float) $class['fee'],
            'discount' => num_or_null(post('discount')) ?: 0,
            'paid' => 0,
            'created_at' => now_iso(),
        ]);
        if ((int) $class['sport_id'] > 0 && !db_val('SELECT id FROM athlete_sports WHERE athlete_id = ? AND sport_id = ?', [$athleteId, $class['sport_id']])) {
            db_insert('athlete_sports', ['athlete_id' => $athleteId, 'sport_id' => (int) $class['sport_id'], 'level' => 'مبتدی', 'started_at' => date('Y-m-d')]);
        }
        flash_success('ورزشکار در کلاس ثبت‌نام شد.');
        redirect(url('class_view', ['id' => $id]));
    }

    if ($action === 'remove') {
        require_cap('edit');
        $enrollmentId = int_post('enrollment_id');
        db_update('enrollments', ['status' => 'cancelled'], 'id = ? AND class_id = ?', [$enrollmentId, $id]);
        flash_success('ثبت‌نام لغو شد.');
        redirect(url('class_view', ['id' => $id]));
    }
}

$enrollments = db_all(
    'SELECT e.*, a.first_name, a.last_name, a.photo, a.phone, a.national_id,
            (SELECT COUNT(*) FROM attendance at WHERE at.class_id = e.class_id AND at.athlete_id = e.athlete_id) AS att_total,
            (SELECT COUNT(*) FROM attendance at WHERE at.class_id = e.class_id AND at.athlete_id = e.athlete_id AND at.status IN (\'present\',\'late\')) AS att_present
     FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id
     WHERE e.class_id = ? ORDER BY (e.status = \'active\') DESC, a.last_name',
    [$id]
);
$activeEnrollments = array_values(array_filter($enrollments, static function ($e) {
    return $e['status'] === 'active';
}));
$enrolledIds = array_map(static function ($e) {
    return (int) $e['athlete_id'];
}, $enrollments);

$availableAthletes = db_all('SELECT * FROM athletes WHERE status IN (\'active\',\'trial\') ORDER BY last_name');

$sessions = db_all(
    'SELECT session_date, COUNT(*) AS total,
            SUM(CASE WHEN status = \'present\' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN status = \'absent\' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN status = \'late\' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN status = \'excused\' THEN 1 ELSE 0 END) AS excused
     FROM attendance WHERE class_id = ? GROUP BY session_date ORDER BY session_date DESC LIMIT 10',
    [$id]
);
$progressRows = db_all(
    'SELECT p.*, a.first_name, a.last_name, a.photo FROM progress p INNER JOIN athletes a ON a.id = p.athlete_id
     WHERE p.class_id = ? ORDER BY p.pdate DESC, p.id DESC LIMIT 10',
    [$id]
);

$totalFee = 0.0;
$totalPaid = 0.0;
foreach ($activeEnrollments as $e) {
    $totalFee += (float) $e['fee'] - (float) $e['discount'];
    $totalPaid += (float) $e['paid'];
}

$capacity = max(1, (int) $class['capacity']);
$fillPercent = min(100, (count($activeEnrollments) / $capacity) * 100);

$pageTitle = 'کلاس: ' . $class['name'];
$pageSubtitle = ($class['sport_name'] ? $class['sport_name'] . ' · ' : '') . format_days($class['days']) . ' · ' . time_range($class['start_time'], $class['end_time']);
$pageActions = has_cap('edit')
    ? '<a class="btn btn-outline btn-sm" href="' . e(url('class_edit', ['id' => $id])) . '">' . icon('edit') . ' ویرایش</a>'
    : '';
$pageActions .= '<button class="btn btn-outline btn-sm" type="button" data-print>' . icon('printer') . ' چاپ لیست</button>';
?>

<div class="profile-hero mb-2">
    <span class="stat-icon" style="width:64px;height:64px;border-radius:20px;background:<?= e($class['sport_color'] ?: '#0fa968') ?>1f;color:<?= e($class['sport_color'] ?: '#0fa968') ?>;display:grid;place-items:center;flex:0 0 auto">
        <?= icon('classes') ?>
    </span>
    <div class="profile-main">
        <h2><?= e($class['name']) ?></h2>
        <div class="profile-meta">
            <?= (int) $class['active'] === 1 ? badge('فعال', 'success') : badge('غیرفعال', 'muted') ?>
            <?php if ($class['sport_name']): ?>
                <span class="chip"><span class="dot" style="background:<?= e($class['sport_color'] ?: '#0fa968') ?>"></span><?= e($class['sport_name']) ?></span>
            <?php endif; ?>
            <?php if ($class['level']): ?><span class="chip"><?= icon('award') ?> <?= e($class['level']) ?></span><?php endif; ?>
            <?php if ($class['room']): ?><span class="chip"><?= icon('grid') ?> <?= e($class['room']) ?></span><?php endif; ?>
            <?php if ($class['coach_first']): ?>
                <a class="chip" href="<?= e(url('coach_view', ['id' => $class['coach_id']])) ?>"><?= icon('coach') ?> <?= e(trim($class['coach_first'] . ' ' . $class['coach_last'])) ?></a>
            <?php endif; ?>
            <span class="chip"><?= icon('calendar') ?> <?= e(format_days($class['days'])) ?></span>
            <span class="chip"><?= icon('clock') ?> <?= e(time_range($class['start_time'], $class['end_time'])) ?></span>
        </div>
    </div>
    <div class="profile-actions">
        <a class="btn btn-primary btn-sm" href="<?= e(url('attendance', ['class_id' => $id])) ?>"><?= icon('attendance') ?> ثبت حضور</a>
    </div>
</div>

<div class="mini-stats mb-2">
    <div class="mini-stat"><strong><?= fa_num(count($activeEnrollments)) ?>/<?= fa_num($class['capacity']) ?></strong><span>ظرفیت کلاس</span></div>
    <div class="mini-stat"><strong><?= fa_num(count($sessions)) ?></strong><span>جلسه ثبت‌شده</span></div>
    <div class="mini-stat"><strong><?= money($class['fee'], false) ?></strong><span>شهریه ماهانه</span></div>
    <div class="mini-stat"><strong><?= money($totalPaid, false) ?></strong><span>دریافتی</span></div>
    <div class="mini-stat"><strong style="color:var(--danger)"><?= money(max(0, $totalFee - $totalPaid), false) ?></strong><span>مانده شهریه</span></div>
</div>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('athletes') ?> ورزشکاران کلاس</h2>
            <div class="spacer"></div>
            <span class="badge badge-muted"><?= fa_num(count($activeEnrollments)) ?> ثبت‌نام فعال</span>
        </div>

        <?php if (has_cap('edit')): ?>
            <form method="post" class="filter-bar" style="align-items:flex-end">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="enroll">
                <div class="field search-field">
                    <span class="field-label">افزودن ورزشکار به کلاس</span>
                    <select name="athlete_id" required>
                        <option value="">انتخاب ورزشکار...</option>
                        <?php foreach ($availableAthletes as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"<?= in_array((int) $a['id'], $enrolledIds, true) ? ' disabled' : '' ?>>
                                <?= e(full_name($a)) ?><?= in_array((int) $a['id'], $enrolledIds, true) ? ' (ثبت‌نام‌شده)' : '' ?><?= $a['phone'] ? ' — ' . e(fa_digits($a['phone'])) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field" style="max-width:150px">
                    <span class="field-label">شهریه</span>
                    <input type="text" name="fee" value="<?= e((string) (float) $class['fee']) ?>" inputmode="numeric">
                </div>
                <div class="field" style="max-width:150px">
                    <span class="field-label">شروع</span>
                    <input type="text" name="start_date" data-jalali value="<?= e(jdate_input(date('Y-m-d'))) ?>">
                </div>
                <div class="field" style="max-width:150px">
                    <span class="field-label">پایان</span>
                    <input type="text" name="end_date" data-jalali value="<?= e(jdate_input(date('Y-m-d', strtotime('+1 month')))) ?>">
                </div>
                <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus') ?> افزودن</button>
            </form>
        <?php endif; ?>

        <?php if (!$enrollments): ?>
            <div class="empty-state">
                <?= icon('athletes', 'icon-xl') ?>
                <h3>هنوز ورزشکاری در این کلاس ثبت‌نام نشده است</h3>
                <p>از فرم بالا یا صفحه ثبت‌نام‌ها، ورزشکاران را به این کلاس اضافه کنید.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>ورزشکار</th>
                        <th class="hide-sm">تلفن</th>
                        <th>حضور</th>
                        <th>شهریه</th>
                        <th>وضعیت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($enrollments as $e): ?>
                        <?php
                        $attRate = (int) $e['att_total'] > 0 ? ((int) $e['att_present'] / (int) $e['att_total']) * 100 : null;
                        $remain = max(0, (float) $e['fee'] - (float) $e['discount'] - (float) $e['paid']);
                        ?>
                        <tr>
                            <td>
                                <div class="cell-person">
                                    <?= avatar($e, 'sm') ?>
                                    <span>
                                        <a class="name" href="<?= e(url('athlete_view', ['id' => $e['athlete_id']])) ?>"><?= e(full_name($e)) ?></a>
                                        <span class="sub"><?= $e['national_id'] ? e(fa_digits($e['national_id'])) : 'بدون کد ملی' ?></span>
                                    </span>
                                </div>
                            </td>
                            <td class="num hide-sm"><?= e(fa_digits($e['phone'] ?: '—')) ?></td>
                            <td>
                                <?php if ($attRate === null): ?>
                                    <span class="muted small">ثبت نشده</span>
                                <?php else: ?>
                                    <span class="small" style="color:<?= $attRate >= 70 ? 'var(--emerald-dark)' : ($attRate >= 40 ? '#b45309' : 'var(--danger)') ?>">
                                        <?= fa_num($attRate) ?>٪ (<?= fa_num((int) $e['att_present']) ?>/<?= fa_num((int) $e['att_total']) ?>)
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="num small">
                                <?= money($e['fee'], false) ?>
                                <?php if ($remain > 0): ?>
                                    <br><span style="color:var(--danger)">مانده: <?= money($remain, false) ?></span>
                                <?php else: ?>
                                    <br><span style="color:var(--emerald-dark)">تسویه</span>
                                <?php endif; ?>
                            </td>
                            <td><?= enrollment_status_badge($e['status']) ?></td>
                            <td>
                                <div class="actions">
                                    <a class="btn-icon" href="<?= e(url('attendance', ['class_id' => $id, 'athlete_id' => $e['athlete_id']])) ?>" title="حضور و غیاب"><?= icon('attendance') ?></a>
                                    <?php if (has_cap('edit') && $e['status'] === 'active'): ?>
                                        <form method="post" data-confirm="ثبت‌نام این ورزشکار در کلاس لغو شود؟">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="enrollment_id" value="<?= (int) $e['id'] ?>">
                                            <button class="btn-icon danger" type="submit" title="لغو ثبت‌نام"><?= icon('close') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-head">
                <h2><?= icon('attendance') ?> جلسات اخیر</h2>
            </div>
            <div class="card-body tight">
                <?php if (!$sessions): ?>
                    <div class="empty-state">
                        <?= icon('calendar', 'icon-xl') ?>
                        <p>حضور و غیابی برای این کلاس ثبت نشده است.</p>
                        <a class="btn btn-soft btn-sm" href="<?= e(url('attendance', ['class_id' => $id])) ?>">ثبت حضور جلسه امروز</a>
                    </div>
                <?php else: ?>
                    <div class="session-list">
                        <?php foreach ($sessions as $s): ?>
                            <?php $rate = (int) $s['total'] > 0 ? ((int) $s['present'] + (int) $s['late']) / (int) $s['total'] * 100 : 0; ?>
                            <div class="session-item">
                                <div class="session-time" style="width:auto;padding:6px 10px">
                                    <?= e(jdate($s['session_date'], false)) ?>
                                </div>
                                <div class="session-body">
                                    <strong><?= fa_num($rate, 0) ?>٪ حضور</strong>
                                    <small>حاضر: <?= fa_num($s['present']) ?> · غایب: <?= fa_num($s['absent']) ?> · تأخیر: <?= fa_num($s['late']) ?> · مرخصی: <?= fa_num($s['excused']) ?></small>
                                </div>
                                <a class="btn-icon" href="<?= e(url('attendance', ['class_id' => $id, 'date' => jdate_input($s['session_date'])])) ?>" title="مشاهده"><?= icon('eye') ?></a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2><?= icon('progress') ?> پیشرفت‌های اخیر</h2>
            </div>
            <div class="card-body tight">
                <?php if (!$progressRows): ?>
                    <div class="empty-state"><p>رکورد پیشرفتی برای این کلاس ثبت نشده است.</p></div>
                <?php else: ?>
                    <div class="session-list">
                        <?php foreach ($progressRows as $p): ?>
                            <div class="session-item">
                                <?= avatar($p, 'sm') ?>
                                <div class="session-body">
                                    <strong><?= e(full_name($p)) ?></strong>
                                    <small><?= e(jdate_long($p['pdate'])) ?><?= $p['score'] !== null ? ' · امتیاز ' . fa_num($p['score']) : '' ?><?= $p['weight'] !== null ? ' · ' . fa_num($p['weight'], 1) . ' کیلوگرم' : '' ?></small>
                                </div>
                                <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $p['athlete_id'], 'tab' => 'progress'])) ?>" title="پرونده"><?= icon('eye') ?></a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($class['notes']): ?>
            <div class="card">
                <div class="card-head"><h2><?= icon('file') ?> یادداشت کلاس</h2></div>
                <div class="card-body">
                    <p class="small"><?= nl2br(e($class['notes'])) ?></p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
