<?php
/**
 * حضور و غیاب کلاس‌ها
 */
require_login();
$scope = coach_scope();

$classId = int_get('class_id');
$dateInput = trim((string) get('date'));
$date = parse_date_input($dateInput);
if ($date === false || $date === null) {
    $date = today_iso();
}

if ($classId > 0 && !can_access_class($classId)) {
    deny('این کلاس به شما اختصاص داده نشده است.');
}

$class = $classId > 0 ? db_one(
    'SELECT c.*, s.name AS sport_name, co.first_name AS coach_first, co.last_name AS coach_last
     FROM classes c LEFT JOIN sports s ON s.id = c.sport_id LEFT JOIN coaches co ON co.id = c.coach_id WHERE c.id = ?',
    [$classId]
) : null;

$statuses = ['present' => 'حاضر', 'absent' => 'غایب', 'late' => 'تأخیر', 'excused' => 'مرخصی'];

/* ------------------------------ ذخیره ------------------------------ */
if (is_post()) {
    csrf_check();
    require_cap('attendance');
    $classId = int_post('class_id');
    $date = parse_date_input(post('date'));
    if ($date === false || $date === null) {
        $date = today_iso();
    }
    if (!can_access_class($classId)) {
        deny('این کلاس به شما اختصاص داده نشده است.');
    }
    $posted = (array) post('status', []);
    $saved = 0;
    foreach ($posted as $athleteId => $status) {
        $athleteId = (int) $athleteId;
        if (!in_array($status, array_keys($statuses), true)) {
            continue;
        }
        if (!db_val('SELECT id FROM enrollments WHERE athlete_id = ? AND class_id = ? AND status = ?', [$athleteId, $classId, 'active'])) {
            continue;
        }
        $existing = db_one('SELECT id FROM attendance WHERE class_id = ? AND athlete_id = ? AND session_date = ?', [$classId, $athleteId, $date]);
        if ($existing) {
            db_update('attendance', ['status' => $status], 'id = ?', [$existing['id']]);
        } else {
            db_insert('attendance', [
                'class_id' => $classId,
                'athlete_id' => $athleteId,
                'session_date' => $date,
                'status' => $status,
                'created_at' => now_iso(),
            ]);
        }
        $saved++;
    }
    flash_success('حضور و غیاب ' . fa_num($saved) . ' ورزشکار برای ' . jdate_long($date) . ' ثبت شد.');
    redirect(url('attendance', ['class_id' => $classId, 'date' => jdate_input($date)]));
}

/* ------------------------------ داده‌ها ------------------------------ */
$classesList = db_all(
    'SELECT c.*, s.name AS sport_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = ?) AS enrolled
     FROM classes c LEFT JOIN sports s ON s.id = c.sport_id
     WHERE c.active = 1' . ($scope !== null ? ' AND c.coach_id = ?' : '') . '
     ORDER BY c.start_time',
    array_merge(['active'], $scope !== null ? [$scope] : [])
);

$roster = [];
if ($class) {
    $roster = db_all(
        'SELECT e.*, a.first_name, a.last_name, a.photo, a.phone,
                (SELECT at.status FROM attendance at WHERE at.class_id = e.class_id AND at.athlete_id = e.athlete_id AND at.session_date = ?) AS att_status,
                (SELECT COUNT(*) FROM attendance at WHERE at.class_id = e.class_id AND at.athlete_id = e.athlete_id AND at.status IN (\'present\',\'late\')) AS att_present,
                (SELECT COUNT(*) FROM attendance at WHERE at.class_id = e.class_id AND at.athlete_id = e.athlete_id) AS att_total
         FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id
         WHERE e.class_id = ? AND e.status = \'active\'
         ORDER BY a.last_name, a.first_name',
        [$date, $classId]
    );
}

$sessionStats = $class ? db_one(
    'SELECT COUNT(*) AS total,
            SUM(CASE WHEN status = \'present\' THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN status = \'absent\' THEN 1 ELSE 0 END) AS absent,
            SUM(CASE WHEN status = \'late\' THEN 1 ELSE 0 END) AS late,
            SUM(CASE WHEN status = \'excused\' THEN 1 ELSE 0 END) AS excused
     FROM attendance WHERE class_id = ? AND session_date = ?',
    [$classId, $date]
) : null;

$recentSessions = $class ? db_all(
    'SELECT session_date, COUNT(*) AS total,
            SUM(CASE WHEN status IN (\'present\',\'late\') THEN 1 ELSE 0 END) AS present
     FROM attendance WHERE class_id = ? GROUP BY session_date ORDER BY session_date DESC LIMIT 8',
    [$classId]
) : [];

$recordedCount = 0;
foreach ($roster as $r) {
    if ($r['att_status']) {
        $recordedCount++;
    }
}

$pageTitle = 'حضور و غیاب';
$pageSubtitle = $class ? $class['name'] . ' · ' . jdate_long($date, true) : 'کلاس مورد نظر را انتخاب کنید';
$pageActions = $class && has_cap('attendance') && $roster
    ? '<button class="btn btn-primary btn-sm" type="button" onclick="document.getElementById(\'attendanceForm\').requestSubmit()">' . icon('check') . ' ذخیره حضور</button>'
    : '';
?>

<div class="card mb-2">
    <form class="filter-bar" method="get" action="index.php" style="border-radius:var(--radius)">
        <input type="hidden" name="page" value="attendance">
        <div class="field search-field">
            <span class="field-label">کلاس</span>
            <select name="class_id" data-auto-submit>
                <option value="">— انتخاب کلاس —</option>
                <?php foreach ($classesList as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= selected($classId, $c['id']) ?>>
                        <?= e($c['name']) ?> · <?= e(format_days($c['days'])) ?> · <?= e(fa_digits(substr((string) $c['start_time'], 0, 5))) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <span class="field-label">تاریخ جلسه (شمسی)</span>
            <span class="input-wrap">
                <?= icon('calendar') ?>
                <input type="text" name="date" value="<?= e(jdate_input($date)) ?>" data-jalali placeholder="۱۴۰۴/۰۹/۱۰">
            </span>
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('refresh') ?> نمایش</button>
        <a class="btn btn-outline btn-sm" href="<?= e(url('attendance', ['class_id' => $classId ?: null, 'date' => jdate_input(today_iso())])) ?>">امروز</a>
    </form>
</div>

<?php if (!$class): ?>
    <div class="card">
        <div class="card-head">
            <h2><?= icon('attendance') ?> انتخاب کلاس برای ثبت حضور</h2>
        </div>
        <div class="card-body tight">
            <?php if (!$classesList): ?>
                <div class="empty-state">
                    <?= icon('classes', 'icon-xl') ?>
                    <h3>کلاس فعالی وجود ندارد</h3>
                    <p>ابتدا یک کلاس ایجاد کنید و ورزشکاران را در آن ثبت‌نام کنید.</p>
                    <?php if (has_cap('edit')): ?>
                        <a class="btn btn-primary" href="<?= e(url('class_new')) ?>"><?= icon('plus') ?> ساخت کلاس</a>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="session-list">
                    <?php foreach ($classesList as $c): ?>
                        <div class="session-item">
                            <div class="session-time"><?= e(fa_digits(substr((string) $c['start_time'], 0, 5))) ?><small><?= e(fa_digits(substr((string) $c['end_time'], 0, 5))) ?></small></div>
                            <div class="session-body">
                                <strong><?= e($c['name']) ?></strong>
                                <small><?= e($c['sport_name'] ?: 'بدون رشته') ?> · <?= e(format_days($c['days'])) ?> · <?= fa_num($c['enrolled']) ?> ورزشکار</small>
                            </div>
                            <a class="btn btn-sm btn-primary" href="<?= e(url('attendance', ['class_id' => $c['id'], 'date' => jdate_input(today_iso())])) ?>">ثبت حضور</a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (!$roster): ?>
    <div class="card">
        <div class="empty-state">
            <?= icon('athletes', 'icon-xl') ?>
            <h3>در این کلاس ورزشکار فعالی ثبت‌نام نکرده است</h3>
            <p>ابتدا از صفحه کلاس، ورزشکاران را به این کلاس اضافه کنید.</p>
            <a class="btn btn-primary" href="<?= e(url('class_view', ['id' => $classId])) ?>"><?= icon('plus') ?> افزودن ورزشکار</a>
        </div>
    </div>
<?php else: ?>
    <div class="grid grid-sidebar">
        <div class="card">
            <div class="card-head">
                <h2><?= icon('attendance') ?> لیست حضور — <?= e(jdate_long($date, true)) ?></h2>
                <div class="spacer"></div>
                <?php if (has_cap('attendance')): ?>
                    <div class="btn-row no-print">
                        <button type="button" class="btn btn-outline btn-sm" data-mark-all="present"><?= icon('check') ?> همه حاضر</button>
                        <button type="button" class="btn btn-outline btn-sm" data-mark-all="absent">همه غایب</button>
                    </div>
                <?php endif; ?>
            </div>

            <form method="post" id="attendanceForm">
                <?= csrf_field() ?>
                <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
                <input type="hidden" name="date" value="<?= e(jdate_input($date)) ?>">
                <div class="table-wrap">
                    <table class="table attendance-grid">
                        <thead>
                        <tr>
                            <th>ورزشکار</th>
                            <th class="hide-sm">سابقه</th>
                            <th>وضعیت</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($roster as $r): ?>
                            <?php $rate = (int) $r['att_total'] > 0 ? ((int) $r['att_present'] / (int) $r['att_total']) * 100 : null; ?>
                            <tr>
                                <td>
                                    <div class="cell-person">
                                        <?= avatar($r, 'sm') ?>
                                        <span>
                                            <a class="name" href="<?= e(url('athlete_view', ['id' => $r['athlete_id']])) ?>"><?= e(full_name($r)) ?></a>
                                            <span class="sub"><?= e(fa_digits($r['phone'] ?: '—')) ?></span>
                                        </span>
                                    </div>
                                </td>
                                <td class="hide-sm small">
                                    <?= $rate === null ? '<span class="muted">بدون سابقه</span>' : fa_num($rate) . '٪ (' . fa_num($r['att_present']) . '/' . fa_num($r['att_total']) . ')' ?>
                                </td>
                                <td>
                                    <div class="att-options">
                                        <?php foreach ($statuses as $key => $label): ?>
                                            <?php $checkedStatus = $r['att_status'] ?: 'present'; ?>
                                            <label class="<?= e($key) ?>">
                                                <input type="radio" name="status[<?= (int) $r['athlete_id'] ?>]" value="<?= e($key) ?>"<?= checked($checkedStatus === $key) ?>>
                                                <span><?= e($label) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php if (has_cap('attendance')): ?>
                    <div class="form-actions">
                        <span class="small muted"><?= $recordedCount > 0 ? fa_num($recordedCount) . ' مورد قبلاً ثبت شده است' : 'برای همه به‌صورت پیش‌فرض «حاضر» انتخاب شده است' ?></span>
                        <div class="spacer"></div>
                        <button class="btn btn-primary" type="submit"><?= icon('check') ?> ذخیره حضور و غیاب</button>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <div class="stack">
            <div class="card">
                <div class="card-head">
                    <h2><?= icon('reports') ?> خلاصه این جلسه</h2>
                </div>
                <div class="card-body">
                    <?php if (!$sessionStats || !(int) $sessionStats['total']): ?>
                        <div class="empty-state">
                            <?= icon('clock', 'icon-xl') ?>
                            <p>برای این تاریخ هنوز حضوری ثبت نشده است.</p>
                        </div>
                    <?php else: ?>
                        <div class="mini-stats">
                            <div class="mini-stat"><strong style="color:var(--emerald-dark)"><?= fa_num($sessionStats['present']) ?></strong><span>حاضر</span></div>
                            <div class="mini-stat"><strong style="color:var(--danger)"><?= fa_num($sessionStats['absent']) ?></strong><span>غایب</span></div>
                            <div class="mini-stat"><strong style="color:#b45309"><?= fa_num($sessionStats['late']) ?></strong><span>تأخیر</span></div>
                            <div class="mini-stat"><strong style="color:var(--info)"><?= fa_num($sessionStats['excused']) ?></strong><span>مرخصی</span></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2><?= icon('calendar') ?> جلسات اخیر این کلاس</h2>
                </div>
                <div class="card-body tight">
                    <?php if (!$recentSessions): ?>
                        <div class="empty-state"><p>جلسه‌ای ثبت نشده است.</p></div>
                    <?php else: ?>
                        <div class="session-list">
                            <?php foreach ($recentSessions as $s): ?>
                                <div class="session-item">
                                    <div class="session-time" style="width:auto;padding:6px 10px"><?= e(jdate($s['session_date'], false)) ?></div>
                                    <div class="session-body">
                                        <strong><?= fa_num((int) $s['present']) ?>/<?= fa_num((int) $s['total']) ?> حاضر</strong>
                                        <small><?= fa_num((int) $s['total']) > 0 ? fa_num(((int) $s['present'] / (int) $s['total']) * 100) . '٪ حضور' : '' ?></small>
                                    </div>
                                    <a class="btn-icon" href="<?= e(url('attendance', ['class_id' => $classId, 'date' => jdate_input($s['session_date'])])) ?>" title="بازکردن"><?= icon('eye') ?></a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card-foot">
                    <a class="btn btn-outline btn-sm" href="<?= e(url('class_view', ['id' => $classId])) ?>"><?= icon('classes') ?> صفحه کلاس</a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>
