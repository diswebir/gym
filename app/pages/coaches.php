<?php
/**
 * فهرست مربیان
 */
require_login();
require_cap('view');
if (is_coach()) {
    $ownCoach = coach_scope();
    if ($ownCoach) {
        redirect(url('coach_view', ['id' => $ownCoach]));
    }
    deny('حساب کاربری شما به هیچ مربی متصل نیست.');
}

if (is_post()) {
    csrf_check();
    if (post('action') === 'delete') {
        require_cap('delete');
        $coach = db_one('SELECT * FROM coaches WHERE id = ?', [int_post('id')]);
        if ($coach) {
            db_update('classes', ['coach_id' => null], 'coach_id = ?', [$coach['id']]);
            db_update('users', ['coach_id' => null], 'coach_id = ?', [$coach['id']]);
            db_delete('coaches', 'id = ?', [$coach['id']]);
            delete_upload($coach['photo']);
            flash_success('مربی حذف شد. کلاس‌های او بدون مربی شدند.');
        }
        redirect(url('coaches'));
    }
    if (post('action') === 'toggle') {
        $coach = db_one('SELECT * FROM coaches WHERE id = ?', [int_post('id')]);
        if ($coach) {
            db_update('coaches', ['active' => (int) !$coach['active']], 'id = ?', [$coach['id']]);
            flash_success('وضعیت مربی تغییر کرد.');
        }
        redirect(url('coaches'));
    }
}

$q = trim((string) get('q'));
$where = '1 = 1';
$params = [];
if ($q !== '') {
    $where .= ' AND (co.first_name LIKE ? OR co.last_name LIKE ? OR co.phone LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like];
}

$coaches = db_all(
    'SELECT co.*, s.name AS sport_name, s.color AS sport_color,
            (SELECT COUNT(*) FROM classes c WHERE c.coach_id = co.id) AS classes_count,
            (SELECT COUNT(DISTINCT e.athlete_id) FROM classes c INNER JOIN enrollments e ON e.class_id = c.id WHERE c.coach_id = co.id AND e.status = ?) AS athletes_count
     FROM coaches co LEFT JOIN sports s ON s.id = co.sport_id
     WHERE ' . $where . ' ORDER BY co.active DESC, co.last_name',
    array_merge(['active'], $params)
);

$pageActions = has_cap('edit') ? '<a class="btn btn-primary btn-sm" href="' . e(url('coach_new')) . '">' . icon('plus') . ' مربی جدید</a>' : '';
$pageSubtitle = 'مربیان باشگاه و کلاس‌های هر کدام را مدیریت کنید.';
?>

<div class="card">
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="coaches">
        <div class="field search-field">
            <span class="field-label">جست‌وجوی مربی</span>
            <span class="input-wrap">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام یا شماره تماس...">
            </span>
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('search') ?> جست‌وجو</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('coaches')) ?>">حذف فیلتر</a>
        <?php endif; ?>
    </form>

    <?php if (!$coaches): ?>
        <div class="empty-state">
            <?= icon('coach', 'icon-xl') ?>
            <h3>هنوز مربی‌ای ثبت نشده است</h3>
            <p>مربیان را اضافه کنید تا بتوانید آن‌ها را به کلاس‌ها اختصاص دهید.</p>
            <?php if (has_cap('edit')): ?>
                <a class="btn btn-primary" href="<?= e(url('coach_new')) ?>"><?= icon('plus') ?> افزودن مربی</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>مربی</th>
                    <th>رشته تخصصی</th>
                    <th class="hide-sm">تلفن</th>
                    <th>کلاس‌ها</th>
                    <th>ورزشکاران</th>
                    <th>وضعیت</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($coaches as $c): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <?= avatar($c) ?>
                                <span>
                                    <a class="name" href="<?= e(url('coach_view', ['id' => $c['id']])) ?>"><?= e(full_name($c)) ?></a>
                                    <span class="sub"><?= e($c['email'] ?: ($c['hire_date'] ? 'استخدام: ' . jdate_long($c['hire_date']) : 'مربی باشگاه')) ?></span>
                                </span>
                            </div>
                        </td>
                        <td>
                            <?php if ($c['sport_name']): ?>
                                <span class="chip"><span class="dot" style="background:<?= e($c['sport_color'] ?: '#0fa968') ?>"></span><?= e($c['sport_name']) ?></span>
                            <?php else: ?>
                                <span class="muted small">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="num hide-sm"><?= e(fa_digits($c['phone'] ?: '—')) ?></td>
                        <td class="num"><?= fa_num($c['classes_count']) ?></td>
                        <td class="num"><?= fa_num($c['athletes_count']) ?></td>
                        <td><?= (int) $c['active'] === 1 ? badge('فعال', 'success') : badge('غیرفعال', 'muted') ?></td>
                        <td>
                            <div class="actions">
                                <a class="btn-icon" href="<?= e(url('coach_view', ['id' => $c['id']])) ?>" title="پروفایل"><?= icon('eye') ?></a>
                                <?php if (has_cap('edit')): ?>
                                    <a class="btn-icon" href="<?= e(url('coach_edit', ['id' => $c['id']])) ?>" title="ویرایش"><?= icon('edit') ?></a>
                                <?php endif; ?>
                                <?php if (has_cap('delete')): ?>
                                    <form method="post" data-confirm="مربی «<?= e(full_name($c)) ?>» حذف شود؟">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
    <?php endif; ?>
</div>
