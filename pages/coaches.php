<?php
/** مدیریت مربیان باشگاه */
require_perm('view_coaches');

$action = (string) (get('action') !== '' ? get('action') : post('action'));
$id = get_int('id');
$isAdmin = is_admin();

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('edit_athletes');
    verify_csrf();
    if (!$isAdmin) {
        flash('فقط مدیر باشگاه می‌تواند مربی را حذف کند.', 'danger');
        redirect(url('coaches'));
    }
    $id = post_int('id');
    $coach = fetch_one('SELECT * FROM {prefix}coaches WHERE id = ?', [$id]);
    if (!$coach) { flash('مربی یافت نشد.', 'danger'); redirect(url('coaches')); }
    $linkedClasses = (int) fetch_column('SELECT COUNT(*) FROM {prefix}classes WHERE coach_id = ?', [$id]);
    if ($linkedClasses > 0) {
        flash('این مربی به ' . persian_digits($linkedClasses) . ' کلاس اختصاص داده شده است. ابتدا مربی کلاس‌ها را تغییر دهید.', 'warning');
        redirect(url('coaches'));
    }
    db_transaction(function () use ($id) {
        db_delete('users', 'role = "coach" AND related_id = :id', [':id' => $id]);
        db_delete('coaches', 'id = :id', [':id' => $id]);
    });
    log_action('delete', 'coaches', $id, $coach['full_name']);
    flash('مربی حذف شد.');
    redirect(url('coaches'));
}

if ($action === 'create' || $action === 'edit') {
    require_perm('edit_athletes');
    $row = $action === 'edit' ? fetch_one('SELECT * FROM {prefix}coaches WHERE id = ?', [$id]) : null;
    if ($action === 'edit' && !$row) { flash('مربی یافت نشد.', 'danger'); redirect(url('coaches')); }
    $linkedUser = $row ? fetch_one('SELECT id, username FROM {prefix}users WHERE role = "coach" AND related_id = ?', [$row['id']]) : null;
    $errors = [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $data = [
            'full_name'      => clean(post('full_name')),
            'phone'          => clean(post('phone')),
            'email'          => clean(post('email')),
            'specialty'      => clean(post('specialty')),
            'certifications' => clean(post('certifications')),
            'hire_date'      => clean(post('hire_date')) ?: null,
            'status'         => in_array(post('status'), ['active','inactive'], true) ? post('status') : 'active',
            'bio'            => clean(post('bio')),
        ];
        $makeAccount = $isAdmin && post('make_account') === '1';
        $username = clean(post('username'));
        $password = (string) post('password');

        if ($data['full_name'] === '') $errors[] = 'نام مربی الزامی است.';
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'ایمیل معتبر نیست.';
        if ($makeAccount && !$linkedUser) {
            if (strlen($username) < 4) $errors[] = 'نام کاربری حداقل ۴ کاراکتر باشد.';
            if (strlen($password) < 8) $errors[] = 'رمز عبور حداقل ۸ کاراکتر باشد.';
            if ($username !== '' && fetch_column('SELECT COUNT(*) FROM {prefix}users WHERE username = ?', [$username])) {
                $errors[] = 'نام کاربری قبلاً استفاده شده است.';
            }
        }

        if (!$errors) {
            $newId = $row ? $row['id'] : null;
            db_transaction(function () use ($data, $row, &$newId, $makeAccount, $username, $password, $linkedUser) {
                if ($row) {
                    db_update('coaches', $data, 'id = :id', [':id' => $row['id']]);
                } else {
                    $newId = db_insert('coaches', $data);
                }
                if ($makeAccount && !$linkedUser) {
                    db_insert('users', [
                        'username'      => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name'     => $data['full_name'],
                        'role'          => 'coach',
                        'related_id'    => $newId,
                        'is_active'     => 1,
                    ]);
                }
            });
            log_action($row ? 'update' : 'create', 'coaches', (int) $newId, $data['full_name']);
            flash($row ? 'اطلاعات مربی به‌روزرسانی شد.' : 'مربی جدید ثبت شد.');
            redirect(url('coaches'));
        }
        set_old(array_merge($data, ['username' => $username]));
    }

    $v = $_SESSION['old_input'] ?? ($row ?? []);
    clear_old();

    layout_header($row ? 'ویرایش مربی' : 'ثبت مربی جدید', 'coaches');
    page_heading($row ? 'ویرایش مربی: ' . $row['full_name'] : 'ثبت مربی جدید',
        'اطلاعات، تخصص و حساب ورود مربی باشگاه',
        '<a class="btn btn-secondary" href="' . e(url('coaches')) . '">بازگشت</a>');
    ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul style="margin:0;padding-right:18px"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="card"><div class="card-body"><div class="form-grid">
            <div class="field"><label>نام و نام خانوادگی <span class="req">*</span></label><input type="text" name="full_name" required value="<?= e($v['full_name'] ?? '') ?>"></div>
            <div class="field"><label>تلفن</label><input type="tel" name="phone" dir="ltr" value="<?= e($v['phone'] ?? '') ?>"></div>
            <div class="field"><label>ایمیل</label><input type="email" name="email" dir="ltr" value="<?= e($v['email'] ?? '') ?>"></div>
            <div class="field"><label>تخصص</label><input type="text" name="specialty" value="<?= e($v['specialty'] ?? '') ?>" placeholder="مثلاً: بدنسازی، یوگا…"></div>
            <div class="field"><label>مدارک و گواهینامه‌ها</label><input type="text" name="certifications" value="<?= e($v['certifications'] ?? '') ?>"></div>
            <div class="field"><label>تاریخ استخدام</label><input type="date" name="hire_date" value="<?= e($v['hire_date'] ?? '') ?>"></div>
            <div class="field"><label>وضعیت</label><select name="status">
                <?= option_list([['id'=>'active','name'=>'فعال'],['id'=>'inactive','name'=>'غیرفعال']], $v['status'] ?? 'active', 'name', 'id') ?>
            </select></div>
            <div class="field full"><label>توضیحات</label><textarea name="bio"><?= e($v['bio'] ?? '') ?></textarea></div>
        </div></div></div>

        <?php if ($isAdmin): ?>
        <div class="card"><div class="card-head"><h2>حساب ورود مربی (اختیاری)</h2></div><div class="card-body">
            <?php if ($linkedUser): ?>
                <p>حساب کاربری متصل: <strong dir="ltr"><?= e($linkedUser['username']) ?></strong> (نقش: مربی)</p>
            <?php else: ?>
                <label class="check-pill" style="margin-bottom:14px"><input type="checkbox" name="make_account" value="1"> ایجاد حساب کاربری برای مربی</label>
                <div class="form-grid">
                    <div class="field"><label>نام کاربری</label><input type="text" name="username" dir="ltr" value="<?= e($v['username'] ?? '') ?>"></div>
                    <div class="field"><label>رمز عبور (حداقل ۸ کاراکتر)</label><input type="password" name="password" dir="ltr"></div>
                </div>
            <?php endif; ?>
        </div></div>
        <?php endif; ?>

        <div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('coaches')) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit"><?= $row ? 'ذخیره تغییرات' : 'ثبت مربی' ?></button>
        </div>
    </form>
    <?php layout_footer(); exit;
}

$rows = fetch_all('SELECT c.*,
    (SELECT COUNT(*) FROM {prefix}classes cl WHERE cl.coach_id = c.id) AS class_count,
    (SELECT COUNT(DISTINCT e.athlete_id) FROM {prefix}classes cl JOIN {prefix}class_enrollments e ON e.class_id = cl.id WHERE cl.coach_id = c.id AND e.status = "active") AS athlete_count
    FROM {prefix}coaches c ORDER BY c.status, c.full_name');

layout_header('مربیان باشگاه', 'coaches');
page_heading('مربیان باشگاه', 'مدیریت مربیان، تخصص‌ها و کلاس‌های تحت نظر ایشان',
    has_perm('edit_athletes') ? '<a class="btn btn-primary" href="' . e(url('coaches', ['action' => 'create'])) . '">+ ثبت مربی</a>' : '');
?>
<div class="card"><div class="card-head"><h2>فهرست مربیان</h2><small><?= persian_digits(count($rows)) ?> نفر</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('مربی‌ای ثبت نشده است.',
    has_perm('edit_athletes') ? '<a class="btn btn-primary btn-sm" href="' . e(url('coaches', ['action' => 'create'])) . '">ثبت اولین مربی</a>' : '');
else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>مربی</th><th>تخصص</th><th>تلفن</th><th>تاریخ استخدام</th><th>کلاس‌ها</th><th>ورزشکاران</th><th>وضعیت</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
        <tr>
            <td class="cell-main"><?= e($c['full_name']) ?><span class="cell-sub"><?= e($c['email']) ?></span></td>
            <td><?= e($c['specialty'] ?: '—') ?><span class="cell-sub"><?= e($c['certifications']) ?></span></td>
            <td dir="ltr" style="text-align:right"><?= e($c['phone'] ?: '—') ?></td>
            <td><?= e(persian_date($c['hire_date'])) ?></td>
            <td class="num"><?= persian_digits($c['class_count']) ?></td>
            <td class="num"><?= persian_digits($c['athlete_count']) ?></td>
            <td><?= status_badge($c['status']) ?></td>
            <td><div class="table-actions">
                <?php if (has_perm('edit_athletes')): ?>
                    <a class="btn btn-sm btn-secondary" href="<?= e(url('coaches', ['action' => 'edit', 'id' => $c['id']])) ?>">ویرایش</a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                <form method="post" onsubmit="return confirm('حذف مربی انجام شود؟')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">حذف</button>
                </form>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
</div></div>
<?php layout_footer(); ?>
