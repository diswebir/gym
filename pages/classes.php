<?php
/** مدیریت کلاس‌ها، ثبت‌نام و حضور و غیاب */
require_perm('view_classes');

$action = (string) (get('action') !== '' ? get('action') : post('action'));
$id = get_int('id');

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('manage_classes');
    verify_csrf();
    $id = post_int('id');
    $c = fetch_one('SELECT * FROM {prefix}classes WHERE id = ?', [$id]);
    if (!$c) { flash('کلاس یافت نشد.', 'danger'); redirect(url('classes')); }
    db_transaction(function () use ($id) {
        db_delete('class_enrollments', 'class_id = :id', [':id' => $id]);
        db_delete('attendance', 'class_id = :id', [':id' => $id]);
        db_update('progress_logs', ['class_id' => null], 'class_id = :id', [':id' => $id]);
        db_delete('classes', 'id = :id', [':id' => $id]);
    });
    log_action('delete', 'classes', $id, $c['title']);
    flash('کلاس و ثبت‌نام‌های آن حذف شد.');
    redirect(url('classes'));
}

if ($action === 'attendance_save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('manage_attendance');
    verify_csrf();
    $classId = post_int('class_id');
    $date = clean(post('session_date'));
    if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        flash('تاریخ جلسه معتبر نیست.', 'danger');
        redirect(url('classes', ['action' => 'view', 'id' => $classId]));
    }
    $records = (array) post('att', []);
    $saved = 0;
    db_transaction(function () use ($records, $classId, $date, &$saved) {
        foreach ($records as $athleteId => $status) {
            $athleteId = (int) $athleteId;
            if ($athleteId <= 0 || !in_array($status, ['present','absent','late','excused','',], true)) continue;
            if ($status === '') continue;
            $exists = fetch_column('SELECT id FROM {prefix}attendance WHERE class_id = ? AND athlete_id = ? AND session_date = ?',
                [$classId, $athleteId, $date]);
            if ($exists) {
                db_update('attendance', ['status' => $status], 'id = :id', [':id' => $exists]);
            } else {
                db_insert('attendance', [
                    'class_id'     => $classId, 'athlete_id' => $athleteId,
                    'session_date' => $date, 'status' => $status,
                ]);
            }
            $saved++;
        }
    });
    log_action('attendance', 'classes', $classId, 'ثبت حضور ／ تاریخ ' . $date);
    flash('حضور و غیاب ' . persian_digits($saved) . ' ورزشکار ذخیره شد.');
    redirect(url('classes', ['action' => 'view', 'id' => $classId, 'date' => $date]));
}

if ($action === 'create' || $action === 'edit') {
    require_perm('manage_classes');
    $row = $action === 'edit' ? fetch_one('SELECT * FROM {prefix}classes WHERE id = ?', [$id]) : null;
    if ($action === 'edit' && !$row) { flash('کلاس یافت نشد.', 'danger'); redirect(url('classes')); }
    $errors = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $days = array_values(array_unique(array_filter(array_map('intval', (array) post('days', [])), fn($d) => $d >= 0 && $d <= 6)));
        sort($days);
        $data = [
            'title'         => clean(post('title')),
            'discipline_id' => post_int('discipline_id'),
            'coach_id'      => post_int('coach_id') ?: null,
            'room'          => clean(post('room')),
            'capacity'      => max(1, post_int('capacity', 15)),
            'days'          => implode(',', $days),
            'start_time'    => clean(post('start_time')),
            'end_time'      => clean(post('end_time')),
            'start_date'    => clean(post('start_date')) ?: null,
            'end_date'      => clean(post('end_date')) ?: null,
            'status'        => in_array(post('status'), ['active','scheduled','completed','cancelled'], true) ? post('status') : 'active',
            'description'   => clean(post('description')),
        ];
        if ($data['title'] === '') $errors[] = 'عنوان کلاس الزامی است.';
        if (!$data['discipline_id'] || !fetch_column('SELECT COUNT(*) FROM {prefix}disciplines WHERE id = ?', [$data['discipline_id']])) $errors[] = 'رشته ورزشی را انتخاب کنید.';
        if (!$days) $errors[] = 'حداقل یک روز هفته را انتخاب کنید.';
        if ($data['start_time'] === '' || $data['end_time'] === '') $errors[] = 'زمان شروع و پایان کلاس را وارد کنید.';
        elseif ($data['end_time'] <= $data['start_time']) $errors[] = 'زمان پایان باید پس از زمان شروع باشد.';
        if ($data['start_date'] && $data['end_date'] && $data['end_date'] < $data['start_date']) $errors[] = 'تاریخ پایان نباید قبل از تاریخ شروع باشد.';

        if (!$errors) {
            if ($row) {
                db_update('classes', $data, 'id = :id', [':id' => $row['id']]);
                $newId = $row['id'];
            } else {
                $newId = db_insert('classes', $data);
            }
            log_action($row ? 'update' : 'create', 'classes', (int) $newId, $data['title']);
            flash($row ? 'اطلاعات کلاس به‌روزرسانی شد.' : 'کلاس جدید ثبت شد.');
            redirect(url('classes', ['action' => 'view', 'id' => $newId]));
        }
        set_old($data);
    }

    $v = $_SESSION['old_input'] ?? ($row ?? ['capacity' => 15, 'days' => '0,2,4', 'start_time' => '18:00', 'end_time' => '19:00', 'status' => 'active']);
    $selectedDays = array_map('intval', explode(',', (string) ($v['days'] ?? '')));
    clear_old();
    $discs = disciplines_list();
    $coaches = coaches_list();

    layout_header($row ? 'ویرایش کلاس' : 'ثبت کلاس جدید', 'classes');
    page_heading($row ? 'ویرایش کلاس: ' . $row['title'] : 'ثبت کلاس جدید',
        'برنامه هفتگی، مربی، ظرفیت و مکان برگزاری',
        '<a class="btn btn-secondary" href="' . e(url('classes')) . '">بازگشت</a>');
    ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul style="margin:0;padding-right:18px"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="card"><div class="card-body"><div class="form-grid">
            <div class="field"><label>عنوان کلاس <span class="req">*</span></label><input type="text" name="title" required value="<?= e($v['title'] ?? '') ?>" placeholder="مثلاً: بدنسازی پیشرفته"></div>
            <div class="field"><label>رشته ورزشی <span class="req">*</span></label><select name="discipline_id" required><?= option_list($discs, $v['discipline_id'] ?? '', 'name', 'id', 'انتخاب رشته') ?></select></div>
            <div class="field"><label>مربی</label><select name="coach_id"><?= option_list($coaches, $v['coach_id'] ?? '', 'full_name', 'id', 'بدون مربی') ?></select></div>
            <div class="field"><label>مکان / سالن</label><input type="text" name="room" value="<?= e($v['room'] ?? '') ?>" placeholder="مثلاً: سالن اصلی"></div>
            <div class="field"><label>زمان شروع <span class="req">*</span></label><input type="time" name="start_time" required value="<?= e($v['start_time'] ?? '18:00') ?>"></div>
            <div class="field"><label>زمان پایان <span class="req">*</span></label><input type="time" name="end_time" required value="<?= e($v['end_time'] ?? '19:00') ?>"></div>
            <div class="field"><label>ظرفیت <span class="req">*</span></label><input type="number" name="capacity" min="1" max="200" required value="<?= e($v['capacity'] ?? 15) ?>"></div>
            <div class="field"><label>وضعیت</label><select name="status">
                <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','scheduled','completed','cancelled']), $v['status'] ?? 'active', 'name', 'id') ?>
            </select></div>
            <div class="field"><label>تاریخ شروع دوره</label><input type="date" name="start_date" value="<?= e($v['start_date'] ?? '') ?>"></div>
            <div class="field"><label>تاریخ پایان دوره</label><input type="date" name="end_date" value="<?= e($v['end_date'] ?? '') ?>"></div>
            <div class="field full"><label>روزهای برگزاری <span class="req">*</span></label>
                <div class="check-grid"><?php foreach (WEEK_DAYS as $num => $name): ?>
                    <label class="check-pill"><input type="checkbox" name="days[]" value="<?= (int) $num ?>"<?= in_array($num, $selectedDays, true) ? ' checked' : '' ?>><?= e($name) ?></label>
                <?php endforeach; ?></div>
            </div>
            <div class="field full"><label>توضیحات</label><textarea name="description"><?= e($v['description'] ?? '') ?></textarea></div>
        </div></div></div>
        <div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('classes')) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit"><?= $row ? 'ذخیره تغییرات' : 'ثبت کلاس' ?></button>
        </div>
    </form>
    <?php layout_footer(); exit;
}

/* ------------------------------- جزئیات کلاس ----------------------------- */
if ($action === 'view') {
    $c = fetch_one('SELECT c.*, d.name AS discipline_name, d.color, co.full_name AS coach_name
        FROM {prefix}classes c
        LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
        LEFT JOIN {prefix}coaches co ON co.id = c.coach_id
        WHERE c.id = ?', [$id]);
    if (!$c) { flash('کلاس یافت نشد.', 'danger'); redirect(url('classes')); }
    $enrolled = fetch_all('SELECT e.*, a.full_name, a.phone
        FROM {prefix}class_enrollments e JOIN {prefix}athletes a ON a.id = e.athlete_id
        WHERE e.class_id = ? ORDER BY a.full_name', [$id]);
    $sessionDate = clean((string) get('date')) ?: today();
    $dayAtt = [];
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $sessionDate)) {
        foreach (fetch_all('SELECT * FROM {prefix}attendance WHERE class_id = ? AND session_date = ?', [$id, $sessionDate]) as $r) {
            $dayAtt[$r['athlete_id']] = $r['status'];
        }
    }
    $history = fetch_all('SELECT session_date,
        SUM(CASE WHEN status="present" THEN 1 ELSE 0 END) AS present,
        SUM(CASE WHEN status="late" THEN 1 ELSE 0 END) AS late,
        SUM(CASE WHEN status="absent" THEN 1 ELSE 0 END) AS absent,
        SUM(CASE WHEN status="excused" THEN 1 ELSE 0 END) AS excused,
        COUNT(*) AS total
        FROM {prefix}attendance WHERE class_id = ? GROUP BY session_date ORDER BY session_date DESC LIMIT 20', [$id]);
    $activeCount = count(array_filter($enrolled, fn($e) => $e['status'] === 'active'));

    layout_header('کلاس: ' . $c['title'], 'classes');
    page_heading($c['title'], $c['discipline_name'] . ' · ' . days_label($c['days']) . ' · ' . $c['start_time'] . ' – ' . $c['end_time'],
        '<a class="btn btn-secondary" href="' . e(url('classes')) . '">فهرست کلاس‌ها</a>'
        . (has_perm('manage_classes') ? '<a class="btn btn-secondary" href="' . e(url('classes', ['action' => 'edit', 'id' => $id])) . '">ویرایش کلاس</a>' : '')
        . (has_perm('manage_enrollments') ? '<a class="btn btn-primary" href="' . e(url('enrollments', ['class_id' => $id])) . '">+ ثبت نام ورزشکار</a>' : ''));
    ?>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-icon teal"><?= nav_icon('athletes') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits($activeCount . ' / ' . $c['capacity']) ?></div><div class="stat-label">ورزشکاران ثبت‌نامی / ظرفیت</div></div></div>
        <div class="stat-card"><span class="stat-icon blue"><?= nav_icon('coaches') ?></span><div class="stat-info"><div class="stat-value" style="font-size:16px"><?= e($c['coach_name'] ?: 'تعیین نشده') ?></div><div class="stat-label">مربی کلاس</div></div></div>
        <div class="stat-card"><span class="stat-icon orange"><?= nav_icon('classes') ?></span><div class="stat-info"><div class="stat-value" style="font-size:16px"><?= e($c['room'] ?: '—') ?></div><div class="stat-label">مکان برگزاری</div></div></div>
        <div class="stat-card"><span class="stat-icon green"><?= nav_icon('enrollments') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(count($history)) ?></div><div class="stat-label">جلسات ثبت‌شده حضور</div></div></div>
    </div>

    <div class="card"><div class="card-head"><h2>ورزشکاران ثبت‌نامی</h2><small><?= e(status_badge($c['status'])) ?></small></div><div class="card-body no-pad">
        <?php if (!$enrolled): empty_state('هنوز ورزشکاری در این کلاس ثبت‌نام نکرده است.'); else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>ورزشکار</th><th>تلفن</th><th>تاریخ ثبت‌نام</th><th>وضعیت</th></tr></thead><tbody>
        <?php foreach ($enrolled as $e): ?>
            <tr><td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $e['athlete_id']])) ?>"><?= e($e['full_name']) ?></a></td>
            <td dir="ltr" style="text-align:right"><?= e($e['phone']) ?></td>
            <td><?= e(persian_date(substr($e['enrolled_at'], 0, 10))) ?></td>
            <td><?= status_badge($e['status']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div></div>

    <?php if (has_perm('manage_attendance')): ?>
    <div class="card"><div class="card-head"><h2>ثبت حضور و غیاب</h2>
        <form method="get" style="display:flex;gap:8px;align-items:center">
            <input type="hidden" name="page" value="classes"><input type="hidden" name="action" value="view"><input type="hidden" name="id" value="<?= (int) $id ?>">
            <label for="sessionDate" style="font-size:12px;color:var(--muted)">تاریخ جلسه:</label>
            <input id="sessionDate" type="date" name="date" value="<?= e($sessionDate) ?>" style="padding:6px 9px;border:1px solid #cbd5e1;border-radius:7px">
            <button class="btn btn-sm btn-secondary" type="submit">نمایش</button>
        </form>
    </div><div class="card-body">
        <?php if (!$enrolled): empty_state('برای ثبت حضور، ابتدا ورزشکارانی را در کلاس ثبت‌نام کنید.'); else: ?>
        <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="attendance_save">
            <input type="hidden" name="class_id" value="<?= (int) $id ?>">
            <input type="hidden" name="session_date" value="<?= e($sessionDate) ?>">
            <div class="table-wrap"><table class="data-table"><thead><tr><th>ورزشکار</th><th>وضعیت حضور</th></tr></thead><tbody>
            <?php foreach ($enrolled as $e): $cur = $dayAtt[$e['athlete_id']] ?? 'present'; ?>
                <tr><td class="cell-main"><?= e($e['full_name']) ?></td>
                <td><div class="check-grid">
                    <?php foreach (['present'=>'حاضر','late'=>'دیرآمد','absent'=>'غایب','excused'=>'موجه'] as $st => $lbl): ?>
                        <label class="check-pill"><input type="radio" name="att[<?= (int) $e['athlete_id'] ?>]" value="<?= $st ?>"<?= $cur === $st ? ' checked' : '' ?>><?= e($lbl) ?></label>
                    <?php endforeach; ?>
                </div></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره حضور و غیاب</button></div>
        </form>
        <?php endif; ?>
    </div></div>
    <?php endif; ?>

    <div class="card"><div class="card-head"><h2>تاریخچه جلسات</h2></div><div class="card-body no-pad">
        <?php if (!$history): empty_state('هنوز حضور و غیابی ثبت نشده است.'); else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>تاریخ جلسه</th><th>حاضر</th><th>دیرآمد</th><th>غایب</th><th>موجه</th><th>مجموع</th></tr></thead><tbody>
        <?php foreach ($history as $h): ?>
            <tr><td class="cell-main"><?= e(persian_date($h['session_date'])) ?></td>
            <td class="num"><?= persian_digits($h['present']) ?></td><td class="num"><?= persian_digits($h['late']) ?></td>
            <td class="num"><?= persian_digits($h['absent']) ?></td><td class="num"><?= persian_digits($h['excused']) ?></td>
            <td class="num"><?= persian_digits($h['total']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div></div>
    <?php layout_footer(); exit;
}

/* -------------------------------- فهرست کلاس‌ها -------------------------- */
$q = clean((string) get('q'));
$discFilter = get_int('discipline_id');
$coachFilter = get_int('coach_id');
$statusFilter = clean((string) get('status'));

$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(c.title LIKE :q OR c.room LIKE :q)'; $params[':q'] = '%' . $q . '%'; }
if ($discFilter) { $where[] = 'c.discipline_id = :did'; $params[':did'] = $discFilter; }
if ($coachFilter) { $where[] = 'c.coach_id = :cid'; $params[':cid'] = $coachFilter; }
if (in_array($statusFilter, ['active','scheduled','completed','cancelled'], true)) { $where[] = 'c.status = :st'; $params[':st'] = $statusFilter; }

$rows = fetch_all('SELECT c.*, d.name AS discipline_name, d.color, co.full_name AS coach_name,
    (SELECT COUNT(*) FROM {prefix}class_enrollments e WHERE e.class_id = c.id AND e.status = "active") AS enrolled
    FROM {prefix}classes c
    LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
    LEFT JOIN {prefix}coaches co ON co.id = c.coach_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY c.id DESC LIMIT 200', $params);

layout_header('کلاس‌ها', 'classes');
page_heading('کلاس‌های باشگاه', 'برنامه‌ریزی، ظرفیت و مدیریت جلسات کلاس‌ها',
    has_perm('manage_classes') ? '<a class="btn btn-primary" href="' . e(url('classes', ['action' => 'create'])) . '">+ ثبت کلاس</a>' : '');
?>
<form class="filter-bar" method="get">
    <input type="hidden" name="page" value="classes">
    <div class="field"><label>جستجو</label><input type="text" name="q" value="<?= e($q) ?>" placeholder="عنوان یا مکان کلاس"></div>
    <div class="field"><label>رشته</label><select name="discipline_id"><?= option_list(disciplines_list(), $discFilter, 'name', 'id', 'همه رشته‌ها') ?></select></div>
    <div class="field"><label>مربی</label><select name="coach_id"><?= option_list(coaches_list(), $coachFilter, 'full_name', 'id', 'همه مربیان') ?></select></div>
    <div class="field" style="max-width:160px"><label>وضعیت</label><select name="status">
        <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','scheduled','completed','cancelled']), $statusFilter, 'name', 'id', 'همه وضعیت‌ها') ?>
    </select></div>
    <button class="btn btn-primary" type="submit">فیلتر</button>
    <a class="btn btn-secondary" href="<?= e(url('classes')) ?>">پاک کردن</a>
</form>

<div class="card"><div class="card-head"><h2>فهرست کلاس‌ها</h2><small><?= persian_digits(count($rows)) ?> کلاس</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('کلاسی یافت نشد.',
    has_perm('manage_classes') ? '<a class="btn btn-primary btn-sm" href="' . e(url('classes', ['action' => 'create'])) . '">ثبت اولین کلاس</a>' : '');
else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>کلاس</th><th>رشته</th><th>مربی</th><th>روزها و زمان</th><th>ظرفیت</th><th>وضعیت</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c):
        $pct = $c['capacity'] > 0 ? min(100, (int) round($c['enrolled'] * 100 / $c['capacity'])) : 0;
    ?>
        <tr><td class="cell-main"><a href="<?= e(url('classes', ['action' => 'view', 'id' => $c['id']])) ?>"><?= e($c['title']) ?></a><span class="cell-sub"><?= e($c['room'] ?: '—') ?></span></td>
        <td><span class="color-dot" style="background:<?= e($c['color'] ?: '#0d9488') ?>"></span><?= e($c['discipline_name'] ?: '—') ?></td>
        <td><?= e($c['coach_name'] ?: '—') ?></td>
        <td><?= e(days_label($c['days'])) ?><span class="cell-sub" dir="ltr"><?= e($c['start_time'] . ' – ' . $c['end_time']) ?></span></td>
        <td style="min-width:115px"><div class="progress-track"><div class="progress-fill<?= $pct >= 90 ? ' warn' : '' ?>" style="width:<?= $pct ?>%"></div></div><small class="cell-sub"><?= persian_digits($c['enrolled'] . ' / ' . $c['capacity']) ?></small></td>
        <td><?= status_badge($c['status']) ?></td>
        <td><div class="table-actions">
            <a class="btn btn-sm btn-secondary" href="<?= e(url('classes', ['action' => 'view', 'id' => $c['id']])) ?>">جزئیات</a>
            <?php if (has_perm('manage_classes')): ?>
                <a class="btn btn-sm btn-secondary" href="<?= e(url('classes', ['action' => 'edit', 'id' => $c['id']])) ?>">ویرایش</a>
                <form method="post" onsubmit="return confirm('حذف کلاس و تمام ثبت‌نام‌های آن انجام شود؟')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">حذف</button>
                </form>
            <?php endif; ?>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
</div></div>
<?php layout_footer(); ?>
