<?php
/** ثبت ورزشکاران در رشته‌های ورزشی */
require_perm('view_athlete_disciplines');

$action = (string) (get('action') !== '' ? get('action') : post('action'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('manage_athlete_disciplines');
    verify_csrf();

    if ($action === 'delete') {
        $id = post_int('id');
        db_delete('athlete_disciplines', 'id = :id', [':id' => $id]);
        log_action('delete', 'athlete_disciplines', $id, '');
        flash('ارتباط ورزشکار با رشته حذف شد.');
        redirect(url('athlete_disciplines'));
    }

    if ($action === 'create' || $action === 'edit') {
        $id = post_int('id');
        $data = [
            'athlete_id'    => post_int('athlete_id'),
            'discipline_id' => post_int('discipline_id'),
            'level'         => clean(post('level')) ?: 'مبتدی',
            'start_date'    => clean(post('start_date')) ?: today(),
            'status'        => in_array(post('status'), ['active','paused','completed'], true) ? post('status') : 'active',
            'notes'         => clean(post('notes')),
        ];
        $athlete = fetch_one('SELECT full_name FROM {prefix}athletes WHERE id = ?', [$data['athlete_id']]);
        $discipline = fetch_one('SELECT name FROM {prefix}disciplines WHERE id = ?', [$data['discipline_id']]);
        if (!$athlete || !$discipline) {
            flash('ورزشکار یا رشته انتخاب شده معتبر نیست.', 'danger');
        } else {
            $dup = fetch_column('SELECT COUNT(*) FROM {prefix}athlete_disciplines WHERE athlete_id = ? AND discipline_id = ?' . ($id ? ' AND id <> ?' : ''),
                $id ? [$data['athlete_id'], $data['discipline_id'], $id] : [$data['athlete_id'], $data['discipline_id']]);
            if ($dup) {
                flash('این ورزشکار قبلاً در این رشته ثبت شده است.', 'warning');
            } elseif ($id) {
                db_update('athlete_disciplines', $data, 'id = :id', [':id' => $id]);
                log_action('update', 'athlete_disciplines', $id, $athlete['full_name'] . ' → ' . $discipline['name']);
                flash('اطلاعات رشته ورزشکار به‌روزرسانی شد.');
            } else {
                $newId = db_insert('athlete_disciplines', $data);
                log_action('create', 'athlete_disciplines', $newId, $athlete['full_name'] . ' → ' . $discipline['name']);
                flash('ورزشکار در رشته ورزشی ثبت شد.');
            }
        }
        redirect(url('athlete_disciplines', ['athlete_id' => $data['athlete_id'], 'discipline_id' => $data['discipline_id']]));
    }
}

$athleteFilter = get_int('athlete_id');
$discFilter = get_int('discipline_id');
$statusFilter = clean((string) get('status'));

$where = ['1=1']; $params = [];
if ($athleteFilter) { $where[] = 'ad.athlete_id = :aid'; $params[':aid'] = $athleteFilter; }
if ($discFilter) { $where[] = 'ad.discipline_id = :did'; $params[':did'] = $discFilter; }
if (in_array($statusFilter, ['active','paused','completed'], true)) { $where[] = 'ad.status = :st'; $params[':st'] = $statusFilter; }

$rows = fetch_all('SELECT ad.*, a.full_name AS athlete_name, a.phone, d.name AS discipline_name, d.color
    FROM {prefix}athlete_disciplines ad
    JOIN {prefix}athletes a ON a.id = ad.athlete_id
    JOIN {prefix}disciplines d ON d.id = ad.discipline_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY ad.id DESC LIMIT 250', $params);

$athletes = athletes_list();
$disciplines = disciplines_list();
$editRow = ($action === 'edit') ? fetch_one('SELECT * FROM {prefix}athlete_disciplines WHERE id = ?', [get_int('id')]) : null;

layout_header('رشته‌های ورزشکاران', 'athlete_disciplines');
page_heading('رشته‌های ورزشکاران', 'اختصاص ورزشکاران به رشته‌ها و تعیین سطح و وضعیت هر رشته',
    '<a class="btn btn-secondary" href="' . e(url('enrollments')) . '">ثبت‌نام کلاس‌ها</a>');
?>

<?php if (has_perm('manage_athlete_disciplines')): ?>
<div class="card"><div class="card-head"><h2><?= $editRow ? 'ویرایش رشته ورزشکار' : 'افزودن ورزشکار به رشته' ?></h2></div><div class="card-body">
    <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editRow ? 'edit' : 'create' ?>">
        <input type="hidden" name="id" value="<?= (int) ($editRow['id'] ?? 0) ?>">
        <div class="field"><label>ورزشکار <span class="req">*</span></label><select name="athlete_id" required>
            <?= option_list($athletes, $editRow['athlete_id'] ?? $athleteFilter, 'full_name', 'id', 'انتخاب ورزشکار') ?>
        </select></div>
        <div class="field"><label>رشته ورزشی <span class="req">*</span></label><select name="discipline_id" required>
            <?= option_list($disciplines, $editRow['discipline_id'] ?? $discFilter, 'name', 'id', 'انتخاب رشته') ?>
        </select></div>
        <div class="field"><label>سطح</label><select name="level">
            <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>$x], ['مبتدی','متوسط','پیشرفته','حرفه‌ای']), $editRow['level'] ?? 'مبتدی', 'name', 'id') ?>
        </select></div>
        <div class="field"><label>تاریخ شروع</label><input type="date" name="start_date" value="<?= e($editRow['start_date'] ?? today()) ?>"></div>
        <div class="field"><label>وضعیت</label><select name="status">
            <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','paused','completed']), $editRow['status'] ?? 'active', 'name', 'id') ?>
        </select></div>
        <div class="field"><label>توضیحات</label><input type="text" name="notes" value="<?= e($editRow['notes'] ?? '') ?>"></div>
        <div class="field full"><div class="btn-group">
            <button class="btn btn-primary" type="submit"><?= $editRow ? 'ذخیره تغییرات' : 'ثبت رشته برای ورزشکار' ?></button>
            <?php if ($editRow): ?><a class="btn btn-secondary" href="<?= e(url('athlete_disciplines')) ?>">انصراف از ویرایش</a><?php endif; ?>
        </div></div>
    </form>
</div></div>
<?php endif; ?>

<form class="filter-bar" method="get">
    <input type="hidden" name="page" value="athlete_disciplines">
    <div class="field"><label>ورزشکار</label><select name="athlete_id"><?= option_list($athletes, $athleteFilter, 'full_name', 'id', 'همه ورزشکاران') ?></select></div>
    <div class="field"><label>رشته</label><select name="discipline_id"><?= option_list($disciplines, $discFilter, 'name', 'id', 'همه رشته‌ها') ?></select></div>
    <div class="field" style="max-width:170px"><label>وضعیت</label><select name="status">
        <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','paused','completed']), $statusFilter, 'name', 'id', 'همه وضعیت‌ها') ?>
    </select></div>
    <button class="btn btn-primary" type="submit">فیلتر</button>
    <a class="btn btn-secondary" href="<?= e(url('athlete_disciplines')) ?>">پاک کردن</a>
</form>

<div class="card"><div class="card-head"><h2>فهرست ورزشکاران بر حسب رشته</h2><small><?= persian_digits(count($rows)) ?> رکورد</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('رکوردی یافت نشد.'); else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>ورزشکار</th><th>رشته</th><th>سطح</th><th>تاریخ شروع</th><th>وضعیت</th><th>توضیحات</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $r['athlete_id']])) ?>"><?= e($r['athlete_name']) ?></a><span class="cell-sub" dir="ltr"><?= e($r['phone']) ?></span></td>
        <td class="cell-main"><span class="color-dot" style="background:<?= e($r['color']) ?>"></span><?= e($r['discipline_name']) ?></td>
        <td><?= e($r['level'] ?: '—') ?></td>
        <td><?= e(persian_date($r['start_date'])) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><?= e(truncate_text($r['notes'], 40) ?: '—') ?></td>
        <td><div class="table-actions">
            <?php if (has_perm('manage_athlete_disciplines')): ?>
                <a class="btn btn-sm btn-secondary" href="<?= e(url('athlete_disciplines', ['action' => 'edit', 'id' => $r['id']])) ?>">ویرایش</a>
                <form method="post" onsubmit="return confirm('حذف این رشته از پرونده ورزشکار انجام شود؟')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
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
