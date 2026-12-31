<?php
/**
 * مدیریت رشته‌های ورزشی
 */
require_login();
require_cap('edit');

$editId = int_get('edit');
$editing = $editId > 0 ? db_one('SELECT * FROM sports WHERE id = ?', [$editId]) : null;
$form = [
    'name' => $editing['name'] ?? '',
    'color' => $editing['color'] ?? '#0fa968',
    'description' => $editing['description'] ?? '',
    'active' => $editing['active'] ?? 1,
];
$errors = [];

if (is_post()) {
    csrf_check();
    $action = (string) post('action');

    if ($action === 'save') {
        $form = [
            'name' => trim((string) post('name')),
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) post('color')) ? post('color') : '#0fa968',
            'description' => trim((string) post('description')),
            'active' => post('active') === '1' ? 1 : 0,
        ];
        $id = int_post('id');

        if ($form['name'] === '') {
            $errors[] = 'نام رشته ورزشی را وارد کنید.';
        } elseif (mb_strlen($form['name'], 'UTF-8') > 120) {
            $errors[] = 'نام رشته ورزشی بیش از حد طولانی است.';
        }
        $duplicate = db_val('SELECT id FROM sports WHERE name = ? AND id <> ?', [$form['name'], $id]);
        if ($duplicate) {
            $errors[] = 'رشته ورزشی دیگری با این نام وجود دارد.';
        }

        if (!$errors) {
            if ($id > 0) {
                db_update('sports', $form, 'id = ?', [$id]);
                flash_success('رشته ورزشی به‌روزرسانی شد.');
            } else {
                $form['created_at'] = now_iso();
                db_insert('sports', $form);
                flash_success('رشته ورزشی جدید اضافه شد.');
            }
            redirect(url('sports'));
        }
        $editing = ['id' => $id] + $form;
    }

    if ($action === 'delete') {
        require_cap('delete');
        $id = int_post('id');
        $classes = db_count('classes', 'sport_id = ?', [$id]);
        if ($classes > 0) {
            flash_error('این رشته در ' . fa_num($classes) . ' کلاس استفاده شده است؛ ابتدا کلاس‌ها را حذف یا ویرایش کنید.');
        } else {
            db_delete('athlete_sports', 'sport_id = ?', [$id]);
            db_delete('sports', 'id = ?', [$id]);
            flash_success('رشته ورزشی حذف شد.');
        }
        redirect(url('sports'));
    }

    if ($action === 'toggle') {
        $id = int_post('id');
        $sport = db_one('SELECT * FROM sports WHERE id = ?', [$id]);
        if ($sport) {
            db_update('sports', ['active' => (int) !$sport['active']], 'id = ?', [$id]);
            flash_success('وضعیت رشته ورزشی تغییر کرد.');
        }
        redirect(url('sports'));
    }
}

$sports = db_all(
    'SELECT s.*,
            (SELECT COUNT(*) FROM classes c WHERE c.sport_id = s.id) AS classes_count,
            (SELECT COUNT(*) FROM athlete_sports x WHERE x.sport_id = s.id) AS athletes_count
     FROM sports s ORDER BY s.active DESC, s.name'
);
$totalAthletes = db_count('athletes');
$pageSubtitle = 'رشته‌های ورزشی باشگاه را مدیریت کنید.';
?>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('sports') ?> فهرست رشته‌ها</h2>
            <div class="spacer"></div>
            <span class="badge badge-muted"><?= fa_num(count($sports)) ?> رشته</span>
        </div>
        <?php if (!$sports): ?>
            <div class="empty-state">
                <?= icon('sports', 'icon-xl') ?>
                <h3>هنوز رشته‌ای ثبت نشده است</h3>
                <p>با افزودن رشته‌های ورزشی (مثل بدنسازی، تکواندو، شنا) امکان ثبت‌نام ورزشکاران و تعریف کلاس‌ها فراهم می‌شود.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>رشته ورزشی</th>
                        <th>کلاس‌ها</th>
                        <th>ورزشکاران</th>
                        <th>وضعیت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($sports as $s): ?>
                        <tr>
                            <td>
                                <div class="flex">
                                    <span class="tag-dot" style="width:11px;height:11px;background:<?= e($s['color']) ?>"></span>
                                    <span>
                                        <strong><?= e($s['name']) ?></strong>
                                        <?php if ($s['description']): ?>
                                            <span class="sub muted small" style="display:block"><?= e(excerpt($s['description'], 70)) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </td>
                            <td class="num"><?= fa_num($s['classes_count']) ?></td>
                            <td class="num"><?= fa_num($s['athletes_count']) ?></td>
                            <td><?= (int) $s['active'] === 1 ? badge('فعال', 'success') : badge('غیرفعال', 'muted') ?></td>
                            <td>
                                <div class="actions">
                                    <a class="btn-icon" href="<?= e(url('sports', ['edit' => $s['id']])) ?>" title="ویرایش"><?= icon('edit') ?></a>
                                    <form method="post">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                        <button class="btn-icon" type="submit" title="<?= (int) $s['active'] === 1 ? 'غیرفعال کردن' : 'فعال کردن' ?>"><?= icon('refresh') ?></button>
                                    </form>
                                    <?php if (has_cap('delete')): ?>
                                        <form method="post" data-confirm="رشته «<?= e($s['name']) ?>» حذف شود؟">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                            <button class="btn-icon danger" type="submit" title="حذف"><?= icon('trash') ?></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <span class="small muted">تعداد کل ورزشکاران باشگاه: <?= fa_num($totalAthletes) ?> نفر</span>
                <a class="btn btn-outline btn-sm" href="<?= e(url('athletes')) ?>"><?= icon('athletes') ?> فهرست ورزشکاران</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon($editing ? 'edit' : 'plus') ?> <?= $editing ? 'ویرایش رشته' : 'افزودن رشته جدید' ?></h2>
            <?php if ($editing): ?>
                <div class="spacer"></div>
                <a class="btn btn-outline btn-sm" href="<?= e(url('sports')) ?>">انصراف</a>
            <?php endif; ?>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
            <div class="card-body">
                <?php if ($errors): ?>
                    <div class="flash flash-error">
                        <?= icon('alert') ?>
                        <span><?= e(implode(' ', $errors)) ?></span>
                    </div>
                <?php endif; ?>
                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">نام رشته ورزشی <span class="req">*</span></span>
                        <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120" placeholder="مثلاً تکواندو">
                    </label>
                    <label class="field">
                        <span class="field-label">رنگ شناسه</span>
                        <div class="flex">
                            <input type="color" name="color" value="<?= e($form['color']) ?>" style="width:52px;height:42px;padding:3px;border-radius:10px;border:1px solid var(--line);background:#fff;cursor:pointer">
                            <span class="small muted">برای نمایش در نمودارها و برچسب‌ها</span>
                        </div>
                    </label>
                    <label class="field">
                        <span class="field-label">توضیحات</span>
                        <textarea name="description" rows="3" placeholder="شرح کوتاه درباره این رشته..."><?= e($form['description']) ?></textarea>
                    </label>
                    <label class="check">
                        <input type="checkbox" name="active" value="1"<?= checked((int) $form['active'] === 1) ?>>
                        رشته فعال است (قابل انتخاب برای کلاس‌ها)
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> <?= $editing ? 'ذخیره تغییرات' : 'افزودن رشته' ?></button>
            </div>
        </form>
    </div>
</div>
