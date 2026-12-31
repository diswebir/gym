<?php
/** ثبت‌نام ورزشکاران در کلاس‌ها */
require_perm('view_enrollments');

$action = (string) (get('action') !== '' ? get('action') : post('action'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('manage_enrollments');
    verify_csrf();

    if ($action === 'create') {
        $classId = post_int('class_id');
        $athleteId = post_int('athlete_id');
        $notes = clean(post('notes'));
        $class = fetch_one('SELECT * FROM {prefix}classes WHERE id = ?', [$classId]);
        $athlete = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$athleteId]);
        if (!$class || !$athlete) {
            flash('کلاس یا ورزشکار انتخاب شده معتبر نیست.', 'danger');
        } elseif (fetch_column('SELECT COUNT(*) FROM {prefix}class_enrollments WHERE class_id = ? AND athlete_id = ?', [$classId, $athleteId])) {
            flash('این ورزشکار قبلاً در این کلاس ثبت‌نام شده است.', 'warning');
        } else {
            $activeCount = (int) fetch_column('SELECT COUNT(*) FROM {prefix}class_enrollments WHERE class_id = ? AND status = "active"', [$classId]);
            if ($activeCount >= (int) $class['capacity']) {
                flash('ظرفیت این کلاس تکمیل شده است.', 'danger');
            } else {
                db_insert('class_enrollments', [
                    'class_id' => $classId, 'athlete_id' => $athleteId,
                    'notes' => $notes, 'enrolled_at' => now(), 'status' => 'active',
                ]);
                log_action('create', 'class_enrollments', $classId, $athlete['full_name'] . ' → ' . $class['title']);
                flash('ثبت‌نام ورزشکار در کلاس با موفقیت انجام شد.');
            }
        }
        redirect(url('enrollments', ['class_id' => $classId, 'athlete_id' => $athleteId]));
    }

    if ($action === 'update_status') {
        $enrollId = post_int('id');
        $status = clean(post('status'));
        if (!in_array($status, ['active','dropped','completed'], true)) {
            flash('وضعیت نامعتبر است.', 'danger');
        } else {
            db_update('class_enrollments', ['status' => $status], 'id = :id', [':id' => $enrollId]);
            log_action('update', 'class_enrollments', $enrollId, 'تغییر وضعیت به ' . $status);
            flash('وضعیت ثبت‌نام به‌روزرسانی شد.');
        }
        redirect(url('enrollments'));
    }

    if ($action === 'delete') {
        $enrollId = post_int('id');
        db_delete('class_enrollments', 'id = :id', [':id' => $enrollId]);
        log_action('delete', 'class_enrollments', $enrollId, '');
        flash('ثبت‌نام از کلاس حذف شد.');
        redirect(url('enrollments'));
    }
}

$classFilter = get_int('class_id');
$athleteFilter = get_int('athlete_id');
$statusFilter = clean((string) get('status'));

$where = ['1=1']; $params = [];
if ($classFilter) { $where[] = 'e.class_id = :cid'; $params[':cid'] = $classFilter; }
if ($athleteFilter) { $where[] = 'e.athlete_id = :aid'; $params[':aid'] = $athleteFilter; }
if (in_array($statusFilter, ['active','dropped','completed'], true)) { $where[] = 'e.status = :st'; $params[':st'] = $statusFilter; }

$rows = fetch_all('SELECT e.*, c.title AS class_title, c.capacity, c.start_time, c.room,
        a.full_name AS athlete_name, a.phone, d.name AS discipline_name,
        (SELECT COUNT(*) FROM {prefix}attendance at2 WHERE at2.class_id = e.class_id AND at2.athlete_id = e.athlete_id) AS sessions
    FROM {prefix}class_enrollments e
    JOIN {prefix}classes c ON c.id = e.class_id
    JOIN {prefix}athletes a ON a.id = e.athlete_id
    LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY e.enrolled_at DESC LIMIT 250', $params);

$classes = fetch_all('SELECT c.*, (SELECT COUNT(*) FROM {prefix}class_enrollments e WHERE e.class_id = c.id AND e.status = "active") AS enrolled
    FROM {prefix}classes c WHERE c.status = "active" ORDER BY c.title');
$athletes = fetch_all('SELECT id, full_name, phone FROM {prefix}athletes WHERE status = "active" ORDER BY full_name');

layout_header('ثبت‌نام کلاس‌ها', 'enrollments');
page_heading('ثبت‌نام در کلاس‌ها', 'افزودن ورزشکاران به کلاس‌ها، بررسی ظرفیت و وضعیت ثبت‌نام',
    '<a class="btn btn-secondary" href="' . e(url('athlete_disciplines')) . '">رشته‌های ورزشکاران</a>');
?>

<?php if (has_perm('manage_enrollments')): ?>
<div class="card"><div class="card-head"><h2>ثبت نام جدید</h2><small>ظرفیت و تکراری بودن به‌صورت خودکار بررسی می‌شود</small></div><div class="card-body">
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <div class="field"><label>کلاس <span class="req">*</span></label><select name="class_id" required>
            <?= option_list(array_map(fn($c) => ['id'=>$c['id'],'name'=>$c['title'] . ' (' . $c['enrolled'] . '/' . $c['capacity'] . ')']), $classFilter, 'name', 'id', 'انتخاب کلاس') ?>
        </select></div>
        <div class="field"><label>ورزشکار <span class="req">*</span></label><select name="athlete_id" required>
            <?= option_list($athletes, $athleteFilter, 'full_name', 'id', 'انتخاب ورزشکار') ?>
        </select></div>
        <div class="field full"><label>توضیحات</label><input type="text" name="notes" placeholder="اختیاری"></div>
        <div class="field full"><button class="btn btn-primary" type="submit">ثبت نام در کلاس</button></div>
    </form>
</div></div>
<?php endif; ?>

<form class="filter-bar" method="get">
    <input type="hidden" name="page" value="enrollments">
    <div class="field"><label>کلاس</label><select name="class_id"><?= option_list($classes, $classFilter, 'title', 'id', 'همه کلاس‌ها') ?></select></div>
    <div class="field"><label>ورزشکار</label><select name="athlete_id"><?= option_list($athletes, $athleteFilter, 'full_name', 'id', 'همه ورزشکاران') ?></select></div>
    <div class="field" style="max-width:170px"><label>وضعیت</label><select name="status">
        <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','completed','dropped']), $statusFilter, 'name', 'id', 'همه وضعیت‌ها') ?>
    </select></div>
    <button class="btn btn-primary" type="submit">فیلتر</button>
    <a class="btn btn-secondary" href="<?= e(url('enrollments')) ?>">پاک کردن</a>
</form>

<div class="card"><div class="card-head"><h2>فهرست ثبت‌نام‌ها</h2><small><?= persian_digits(count($rows)) ?> رکورد</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('ثبت‌نامی یافت نشد.'); else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>ورزشکار</th><th>کلاس</th><th>زمان و مکان</th><th>تاریخ ثبت‌نام</th><th>جلسات</th><th>وضعیت</th><?php if (has_perm('manage_enrollments')): ?><th>عملیات</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $e): ?>
        <tr><td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $e['athlete_id']])) ?>"><?= e($e['athlete_name']) ?></a><span class="cell-sub" dir="ltr"><?= e($e['phone']) ?></span></td>
        <td class="cell-main"><a href="<?= e(url('classes', ['action' => 'view', 'id' => $e['class_id']])) ?>"><?= e($e['class_title']) ?></a><span class="cell-sub"><?= e($e['discipline_name'] ?: '—') ?></span></td>
        <td><?= e($e['start_time']) ?><span class="cell-sub"><?= e($e['room'] ?: '—') ?></span></td>
        <td><?= e(persian_date(substr($e['enrolled_at'], 0, 10))) ?></td>
        <td class="num"><?= persian_digits($e['sessions']) ?></td>
        <td><?= status_badge($e['status']) ?></td>
        <?php if (has_perm('manage_enrollments')): ?>
        <td><div class="table-actions">
            <form method="post" style="display:inline-flex;gap:4px;align-items:center">
                <?= csrf_field() ?><input type="hidden" name="action" value="update_status"><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                <select name="status" style="padding:4px 6px;border:1px solid #cbd5e1;border-radius:6px;font-size:11.5px">
                    <?php foreach (['active'=>'فعال','completed'=>'پایان‌یافته','dropped'=>'انصرافی'] as $sk => $sl): ?>
                        <option value="<?= $sk ?>"<?= $e['status'] === $sk ? ' selected' : '' ?>><?= e($sl) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-sm btn-secondary" type="submit">ذخیره</button>
            </form>
            <form method="post" onsubmit="return confirm('حذف این ثبت‌نام انجام شود؟')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">حذف</button>
            </form>
        </div></td>
        <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
</div></div>
<?php layout_footer(); ?>
