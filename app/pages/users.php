<?php
/**
 * مدیریت کاربران سامانه (فقط مدیر)
 */
require_login();
require_cap('users');

$editId = int_get('edit');
$editing = $editId > 0 ? db_one('SELECT * FROM users WHERE id = ?', [$editId]) : null;
$form = [
    'name' => $editing['name'] ?? '',
    'username' => $editing['username'] ?? '',
    'role' => $editing['role'] ?? 'staff',
    'coach_id' => $editing['coach_id'] ?? '',
    'active' => $editing['active'] ?? 1,
];
$errors = [];

if (is_post()) {
    csrf_check();
    $action = (string) post('action');

    if ($action === 'save') {
        $id = int_post('id');
        $form = [
            'name' => trim((string) post('name')),
            'username' => trim((string) post('username')),
            'role' => in_array(post('role'), ['admin', 'staff', 'coach'], true) ? post('role') : 'staff',
            'coach_id' => int_post('coach_id') ?: null,
            'active' => post('active') === '1' ? 1 : 0,
        ];
        $password = (string) post('password');
        $password2 = (string) post('password2');

        if ($form['name'] === '') {
            $errors[] = 'نام کاربر را وارد کنید.';
        }
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,40}$/', $form['username'])) {
            $errors[] = 'نام کاربری باید ۳ تا ۴۰ کاراکتر و شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.';
        }
        if (db_val('SELECT id FROM users WHERE username = ? AND id <> ?', [$form['username'], $id])) {
            $errors[] = 'این نام کاربری قبلاً ثبت شده است.';
        }
        if ($id === 0 || $password !== '') {
            if (mb_strlen($password) < 6) {
                $errors[] = 'رمز عبور باید حداقل ۶ کاراکتر باشد.';
            } elseif ($password !== $password2) {
                $errors[] = 'تکرار رمز عبور مطابقت ندارد.';
            }
        }
        if ($form['role'] === 'coach' && !$form['coach_id']) {
            $errors[] = 'برای نقش مربی، باید مربی مربوطه را انتخاب کنید.';
        }
        if ($form['role'] !== 'coach') {
            $form['coach_id'] = null;
        }
        if ($id > 0 && $id === (int) current_user()['id'] && $form['role'] !== 'admin') {
            $errors[] = 'نمی‌توانید نقش مدیر سامانه را از حساب خودتان حذف کنید.';
        }
        if ($id > 0 && $form['active'] === 0 && $id === (int) current_user()['id']) {
            $errors[] = 'نمی‌توانید حساب کاربری خودتان را غیرفعال کنید.';
        }

        if (!$errors) {
            $payload = [
                'name' => $form['name'],
                'username' => $form['username'],
                'role' => $form['role'],
                'coach_id' => $form['coach_id'],
                'active' => $form['active'],
            ];
            if ($password !== '') {
                $payload['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            if ($id > 0) {
                db_update('users', $payload, 'id = ?', [$id]);
                flash_success('کاربر به‌روزرسانی شد.');
            } else {
                $payload['created_at'] = now_iso();
                db_insert('users', $payload);
                flash_success('کاربر جدید ایجاد شد.');
            }
            redirect(url('users'));
        }
    }

    if ($action === 'delete') {
        $id = int_post('id');
        if ($id === (int) current_user()['id']) {
            flash_error('نمی‌توانید حساب کاربری خودتان را حذف کنید.');
        } else {
            $adminCount = db_count('users', 'role = ?', ['admin']);
            $target = db_one('SELECT * FROM users WHERE id = ?', [$id]);
            if ($target && $target['role'] === 'admin' && $adminCount <= 1) {
                flash_error('حداقل یک مدیر سامانه باید باقی بماند.');
            } else {
                db_delete('users', 'id = ?', [$id]);
                flash_success('کاربر حذف شد.');
            }
        }
        redirect(url('users'));
    }
}

$users = db_all(
    'SELECT u.*, co.first_name AS coach_first, co.last_name AS coach_last
     FROM users u LEFT JOIN coaches co ON co.id = u.coach_id ORDER BY u.id'
);
$coachesList = db_all('SELECT * FROM coaches WHERE active = 1 ORDER BY last_name');
$pageSubtitle = 'حساب‌های کاربری مدیر، کارمند و مربی را مدیریت کنید.';
?>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('users') ?> کاربران سامانه</h2>
            <div class="spacer"></div>
            <span class="badge badge-muted"><?= fa_num(count($users)) ?> کاربر</span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>کاربر</th>
                    <th>نقش</th>
                    <th class="hide-sm">مربی مرتبط</th>
                    <th class="hide-sm">آخرین ورود</th>
                    <th>وضعیت</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <span class="avatar avatar-sm" style="background:<?= avatar_color($u['username']) ?>"><?= e(initials($u['name'])) ?></span>
                                <span>
                                    <span class="name"><?= e($u['name']) ?><?= (int) $u['id'] === (int) current_user()['id'] ? ' (شما)' : '' ?></span>
                                    <span class="sub" dir="ltr"><?= e($u['username']) ?></span>
                                </span>
                            </div>
                        </td>
                        <td><?= role_badge($u['role']) ?></td>
                        <td class="hide-sm small"><?= $u['coach_first'] ? e(trim($u['coach_first'] . ' ' . $u['coach_last'])) : '—' ?></td>
                        <td class="hide-sm small"><?= $u['last_login'] ? e(jdate($u['last_login'], true)) : 'هرگز' ?></td>
                        <td><?= (int) $u['active'] === 1 ? badge('فعال', 'success') : badge('غیرفعال', 'muted') ?></td>
                        <td>
                            <div class="actions">
                                <a class="btn-icon" href="<?= e(url('users', ['edit' => $u['id']])) ?>" title="ویرایش"><?= icon('edit') ?></a>
                                <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
                                    <form method="post" data-confirm="کاربر «<?= e($u['name']) ?>» حذف شود؟">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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
            <span class="small muted">مدیر: دسترسی کامل · کارمند: مدیریت ورزشکاران و مالی · مربی: فقط کلاس‌های خودش</span>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon($editing ? 'edit' : 'plus') ?> <?= $editing ? 'ویرایش کاربر' : 'کاربر جدید' ?></h2>
            <?php if ($editing): ?>
                <div class="spacer"></div>
                <a class="btn btn-outline btn-sm" href="<?= e(url('users')) ?>">انصراف</a>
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
                        <div>
                            <ul style="list-style:disc;padding-inline-start:16px">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">نام و نام خانوادگی <span class="req">*</span></span>
                        <input type="text" name="name" value="<?= e($form['name']) ?>" required maxlength="120">
                    </label>
                    <label class="field">
                        <span class="field-label">نام کاربری <span class="req">*</span></span>
                        <input type="text" name="username" value="<?= e($form['username']) ?>" required dir="ltr" style="text-align:left" pattern="[a-zA-Z0-9_.\-]{3,40}">
                        <span class="field-hint">فقط حروف انگلیسی، عدد و علائم . _ -</span>
                    </label>
                    <div class="form-grid">
                        <label class="field">
                            <span class="field-label">رمز عبور <?= $editing ? '' : '<span class="req">*</span>' ?></span>
                            <input type="password" name="password" <?= $editing ? '' : 'required' ?> autocomplete="new-password">
                        </label>
                        <label class="field">
                            <span class="field-label">تکرار رمز عبور</span>
                            <input type="password" name="password2" <?= $editing ? '' : 'required' ?> autocomplete="new-password">
                        </label>
                    </div>
                    <?php if ($editing): ?>
                        <span class="field-hint">برای حفظ رمز فعلی، فیلدهای رمز عبور را خالی بگذارید.</span>
                    <?php endif; ?>
                    <label class="field">
                        <span class="field-label">نقش</span>
                        <select name="role" data-role-select>
                            <option value="admin"<?= selected($form['role'], 'admin') ?>>مدیر سامانه (دسترسی کامل)</option>
                            <option value="staff"<?= selected($form['role'], 'staff') ?>>کارمند (بدون تنظیمات و کاربران)</option>
                            <option value="coach"<?= selected($form['role'], 'coach') ?>>مربی (فقط کلاس‌های خودش)</option>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">اتصال به مربی</span>
                        <select name="coach_id">
                            <option value="">—</option>
                            <?php foreach ($coachesList as $co): ?>
                                <option value="<?= (int) $co['id'] ?>"<?= selected($form['coach_id'], $co['id']) ?>><?= e(full_name($co)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-hint">برای نقش مربی الزامی است؛ مربی فقط کلاس‌های خود را می‌بیند.</span>
                    </label>
                    <label class="check">
                        <input type="checkbox" name="active" value="1"<?= checked((int) $form['active'] === 1) ?>>
                        حساب فعال است
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> <?= $editing ? 'ذخیره تغییرات' : 'ایجاد کاربر' ?></button>
            </div>
        </form>
    </div>
</div>
