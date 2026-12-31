<?php
/** مدیریت رشته‌های ورزشی */
require_perm('view_disciplines');

$action = (string) (get('action') !== '' ? get('action') : post('action'));
$id = get_int('id');
$canManage = is_admin();

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('view_disciplines');
    verify_csrf();
    if (!$canManage) { flash('فقط مدیر می‌تواند رشته را حذف کند.', 'danger'); redirect(url('disciplines')); }
    $id = post_int('id');
    $d = fetch_one('SELECT * FROM {prefix}disciplines WHERE id = ?', [$id]);
    if (!$d) { flash('رشته یافت نشد.', 'danger'); redirect(url('disciplines')); }
    $used = (int) fetch_column('SELECT COUNT(*) FROM {prefix}classes WHERE discipline_id = ?', [$id])
          + (int) fetch_column('SELECT COUNT(*) FROM {prefix}athlete_disciplines WHERE discipline_id = ?', [$id]);
    if ($used > 0) {
        flash('این رشته در کلاس‌ها یا پرونده ورزشکاران استفاده شده و قابل حذف نیست. می‌توانید وضعیت آن را «غیرفعال» کنید.', 'warning');
        redirect(url('disciplines'));
    }
    db_delete('disciplines', 'id = :id', [':id' => $id]);
    log_action('delete', 'disciplines', $id, $d['name']);
    flash('رشته ورزشی حذف شد.');
    redirect(url('disciplines'));
}

if ($action === 'create' || $action === 'edit') {
    if (!$canManage) { flash('مجوز کافی ندارید.', 'danger'); redirect(url('disciplines')); }
    $row = $action === 'edit' ? fetch_one('SELECT * FROM {prefix}disciplines WHERE id = ?', [$id]) : null;
    if ($action === 'edit' && !$row) { flash('رشته یافت نشد.', 'danger'); redirect(url('disciplines')); }
    $errors = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $data = [
            'name'             => clean(post('name')),
            'description'      => clean(post('description')),
            'color'            => preg_match('/^#[0-9a-fA-F]{6}$/', clean(post('color'))) ? clean(post('color')) : '#0d9488',
            'duration_minutes' => max(10, min(300, post_int('duration_minutes', 60))),
            'status'           => in_array(post('status'), ['active','inactive'], true) ? post('status') : 'active',
        ];
        if ($data['name'] === '') $errors[] = 'نام رشته الزامی است.';
        $dup = fetch_column('SELECT COUNT(*) FROM {prefix}disciplines WHERE name = ?' . ($row ? ' AND id <> ?' : ''),
            $row ? [$data['name'], $row['id']] : [$data['name']]);
        if ($dup) $errors[] = 'رشته‌ای با این نام قبلاً ثبت شده است.';
        if (!$errors) {
            if ($row) {
                db_update('disciplines', $data, 'id = :id', [':id' => $row['id']]);
                $newId = $row['id'];
            } else {
                $newId = db_insert('disciplines', $data);
            }
            log_action($row ? 'update' : 'create', 'disciplines', (int) $newId, $data['name']);
            flash($row ? 'رشته به‌روزرسانی شد.' : 'رشته ورزشی ثبت شد.');
            redirect(url('disciplines'));
        }
        set_old($data);
    }
    $v = $_SESSION['old_input'] ?? ($row ?? ['color' => '#0d9488', 'duration_minutes' => 60, 'status' => 'active']);
    clear_old();

    layout_header($row ? 'ویرایش رشته' : 'ثبت رشته جدید', 'disciplines');
    page_heading($row ? 'ویرایش رشته: ' . $row['name'] : 'ثبت رشته ورزشی جدید',
        'تعریف رشته‌ها برای دسته‌بندی کلاس‌ها و ورزشکاران',
        '<a class="btn btn-secondary" href="' . e(url('disciplines')) . '">بازگشت</a>');
    ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul style="margin:0;padding-right:18px"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="card"><div class="card-body"><div class="form-grid">
            <div class="field"><label>نام رشته <span class="req">*</span></label><input type="text" name="name" required value="<?= e($v['name'] ?? '') ?>" placeholder="مثلاً: بدنسازی، شنا، یوگا"></div>
            <div class="field"><label>مدت معمول هر جلسه (دقیقه)</label><input type="number" name="duration_minutes" min="10" max="300" value="<?= e($v['duration_minutes'] ?? 60) ?>"></div>
            <div class="field"><label>رنگ نشان‌دهنده</label><input type="color" name="color" value="<?= e($v['color'] ?? '#0d9488') ?>" style="height:40px;padding:3px"></div>
            <div class="field"><label>وضعیت</label><select name="status">
                <?= option_list([['id'=>'active','name'=>'فعال'],['id'=>'inactive','name'=>'غیرفعال']], $v['status'] ?? 'active', 'name', 'id') ?>
            </select></div>
            <div class="field full"><label>توضیحات</label><textarea name="description"><?= e($v['description'] ?? '') ?></textarea></div>
        </div></div></div>
        <div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('disciplines')) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit"><?= $row ? 'ذخیره تغییرات' : 'ثبت رشته' ?></button>
        </div>
    </form>
    <?php layout_footer(); exit;
}

$rows = fetch_all('SELECT d.*,
    (SELECT COUNT(*) FROM {prefix}athlete_disciplines ad WHERE ad.discipline_id = d.id AND ad.status = "active") AS athlete_count,
    (SELECT COUNT(*) FROM {prefix}classes c WHERE c.discipline_id = d.id AND c.status = "active") AS class_count
    FROM {prefix}disciplines d ORDER BY d.name');

layout_header('رشته‌های ورزشی', 'disciplines');
page_heading('رشته‌های ورزشی', 'تعریف رشته‌ها و مشاهده تعداد ورزشکاران و کلاس‌های هر رشته',
    $canManage ? '<a class="btn btn-primary" href="' . e(url('disciplines', ['action' => 'create'])) . '">+ ثبت رشته</a>' : '');
?>
<div class="card"><div class="card-head"><h2>فهرست رشته‌ها</h2><small><?= persian_digits(count($rows)) ?> رشته</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('رشته‌ای ثبت نشده است.',
    $canManage ? '<a class="btn btn-primary btn-sm" href="' . e(url('disciplines', ['action' => 'create'])) . '">ثبت اولین رشته</a>' : '');
else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>رشته</th><th>توضیحات</th><th>مدت جلسه</th><th>ورزشکاران</th><th>کلاس‌ها</th><th>وضعیت</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $d): ?>
        <tr><td class="cell-main"><span class="color-dot" style="background:<?= e($d['color']) ?>"></span><?= e($d['name']) ?></td>
        <td><?= e(truncate_text($d['description'], 65) ?: '—') ?></td>
        <td class="num"><?= persian_digits($d['duration_minutes']) ?> دقیقه</td>
        <td class="num"><a href="<?= e(url('athlete_disciplines', ['discipline_id' => $d['id']])) ?>"><?= persian_digits($d['athlete_count']) ?></a></td>
        <td class="num"><a href="<?= e(url('classes', ['discipline_id' => $d['id']])) ?>"><?= persian_digits($d['class_count']) ?></a></td>
        <td><?= status_badge($d['status']) ?></td>
        <td><div class="table-actions">
            <?php if ($canManage): ?>
                <a class="btn btn-sm btn-secondary" href="<?= e(url('disciplines', ['action' => 'edit', 'id' => $d['id']])) ?>">ویرایش</a>
                <form method="post" onsubmit="return confirm('حذف رشته ورزشی انجام شود؟')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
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
