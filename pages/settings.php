<?php
/** تنظیمات باشگاه، کاربران، پشتیبان‌گیری و گزارش فعالیت */
require_perm('view_settings');

$tab = (string) get('tab', 'club');
if (!in_array($tab, ['club','users','backup','system'], true)) $tab = 'club';
$action = (string) (get('action') !== '' ? get('action') : post('action'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    if ($action === 'save_club') {
        foreach (['club_name','club_subtitle','club_phone','club_address','club_email'] as $k) {
            save_setting($k, clean(post($k)));
        }
        log_action('update', 'settings', 0, 'به‌روزرسانی تنظیمات باشگاه');
        flash('تنظیمات باشگاه ذخیره شد.');
        redirect(url('settings', ['tab' => 'club']));
    }

    if ($action === 'save_user') {
        $id = post_int('id');
        $username = clean(post('username'));
        $fullName = clean(post('full_name'));
        $role = in_array(post('role'), ['admin','coach','athlete'], true) ? post('role') : 'coach';
        $password = (string) post('password');
        $relatedId = ($role === 'athlete') ? (post_int('related_athlete') ?: null) : (post_int('related_coach') ?: null);
        $isActive = post('is_active') === '1' ? 1 : 0;

        if ($fullName === '' || strlen($username) < 4) {
            flash('نام کامل و نام کاربری (حداقل ۴ کاراکتر) الزامی است.', 'danger');
        } elseif (fetch_column('SELECT COUNT(*) FROM {prefix}users WHERE username = ?' . ($id ? ' AND id <> ?' : ''),
            $id ? [$username, $id] : [$username])) {
            flash('این نام کاربری قبلاً استفاده شده است.', 'danger');
        } elseif ((!$id || $password !== '') && strlen($password) < 8) {
            flash('رمز عبور حداقل ۸ کاراکتر باشد.', 'danger');
        } else {
            $data = [
                'username'   => $username, 'full_name' => $fullName, 'role' => $role,
                'related_id' => $relatedId, 'is_active' => $isActive,
            ];
            if ($password !== '') $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $wasNew = !$id;
            if ($id) {
                if ($id === (int) current_user()['id'] && (!$isActive || $role !== 'admin')) {
                    flash('نمی‌توانید دسترسی حساب جاری خود را سلب کنید.', 'danger');
                    redirect(url('settings', ['tab' => 'users']));
                }
                db_update('users', $data, 'id = :id', [':id' => $id]);
            } else {
                $data['created_at'] = now();
                $id = db_insert('users', $data);
            }
            log_action($wasNew ? 'create' : 'update', 'users', (int) $id, $username);
            flash('اطلاعات کاربر ذخیره شد.');
        }
        redirect(url('settings', ['tab' => 'users']));
    }

    if ($action === 'delete_user') {
        $id = post_int('id');
        if ($id === (int) current_user()['id']) {
            flash('نمی‌توانید حساب جاری خود را حذف کنید.', 'danger');
        } else {
            db_delete('users', 'id = :id', [':id' => $id]);
            log_action('delete', 'users', $id, '');
            flash('کاربر حذف شد.');
        }
        redirect(url('settings', ['tab' => 'users']));
    }
}

if ($tab === 'backup' && get('download') === 'sql') {
    $driver = APP_CONFIG['db_driver'] ?? 'mysql';
    $prefix = DB_PREFIX;
    $pdo = db();
    $out = "-- پشتیبان باشگاه\n-- تاریخ: " . now() . "\n-- درایور: $driver\n\nSET NAMES utf8mb4;\n\n";
    foreach (schema_statements($driver, $prefix) as $stmt) {
        if (strpos($stmt, 'CREATE TABLE ') === 0) {
            $out .= $stmt . ";\n";
        }
    }
    $out .= "\n";
    $tables = [];
    if ($driver === 'sqlite') {
        foreach (fetch_all("SELECT name FROM sqlite_master WHERE type='table' ORDER BY name") as $t) {
            if (strpos($t['name'], $prefix) === 0) $tables[] = $t['name'];
        }
    }
    if ($driver !== 'sqlite') {
        foreach (fetch_all('SHOW TABLES') as $row) {
            $name = array_values($row)[0];
            if (strpos($name, $prefix) === 0) $tables[] = $name;
        }
    }
    foreach ($tables as $table) {
        $rows = $pdo->query('SELECT * FROM `' . str_replace('`', '', $table) . '`')->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) continue;
        foreach ($rows as $row) {
            $cols = '`' . implode('`, `', array_keys($row)) . '`';
            $vals = implode(', ', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row)));
            $out .= 'INSERT INTO `' . $table . '` (' . $cols . ') VALUES (' . $vals . ");\n";
        }
        $out .= "\n";
    }
    $filename = 'gym-backup-' . date('Y-m-d-His') . '.sql';
    if (!headers_sent()) {
        header('Content-Type: application/octet-stream; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($out));
    }
    echo $out;
    exit;
}

layout_header('تنظیمات باشگاه', 'settings');
page_heading('تنظیمات سامانه', 'اطلاعات باشگاه، کاربران، پشتیبان‌گیری و وضعیت سیستم');
tabs_bar(['club' => 'اطلاعات باشگاه', 'users' => 'کاربران', 'backup' => 'پشتیبان‌گیری', 'system' => 'گزارش فعالیت و سیستم'], $tab);

if ($tab === 'club'): ?>
<div class="card"><div class="card-head"><h2>اطلاعات باشگاه</h2><small>در سرصفحه و صفحه ورود نمایش داده می‌شود</small></div><div class="card-body">
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_club">
        <div class="field"><label>نام باشگاه <span class="req">*</span></label><input type="text" name="club_name" required value="<?= e(setting('club_name')) ?>"></div>
        <div class="field"><label>شعار / توضیح کوتاه</label><input type="text" name="club_subtitle" value="<?= e(setting('club_subtitle')) ?>"></div>
        <div class="field"><label>تلفن باشگاه</label><input type="tel" name="club_phone" dir="ltr" value="<?= e(setting('club_phone')) ?>"></div>
        <div class="field"><label>ایمیل باشگاه</label><input type="email" name="club_email" dir="ltr" value="<?= e(setting('club_email')) ?>"></div>
        <div class="field full"><label>نشانی باشگاه</label><input type="text" name="club_address" value="<?= e(setting('club_address')) ?>"></div>
        <div class="field full"><div class="form-actions"><button class="btn btn-primary" type="submit">ذخیره تنظیمات</button></div></div>
    </form>
</div></div>
<?php endif; ?>

<?php if ($tab === 'users'):
    $editUser = $action === 'edit' ? fetch_one('SELECT * FROM {prefix}users WHERE id = ?', [get_int('id')]) : null;
    $users = fetch_all('SELECT * FROM {prefix}users ORDER BY id');
?>
<div class="card"><div class="card-head"><h2><?= $editUser ? 'ویرایش کاربر' : 'افزودن کاربر جدید' ?></h2></div><div class="card-body">
    <form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="save_user"><input type="hidden" name="id" value="<?= (int) ($editUser['id'] ?? 0) ?>">
        <div class="field"><label>نام کامل <span class="req">*</span></label><input type="text" name="full_name" required value="<?= e($editUser['full_name'] ?? '') ?>"></div>
        <div class="field"><label>نام کاربری <span class="req">*</span></label><input type="text" name="username" required dir="ltr" value="<?= e($editUser['username'] ?? '') ?>"></div>
        <div class="field"><label>رمز عبور <?= $editUser ? '(خالی بگذارید یعنی بدون تغییر)' : '<span class="req">*</span>' ?></label><input type="password" name="password" dir="ltr" <?= $editUser ? '' : 'required' ?>></div>
        <div class="field"><label>نقش</label><select name="role">
            <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['admin','coach','athlete']), $editUser['role'] ?? 'coach', 'name', 'id') ?>
        </select></div>
        <div class="field"><label>مرتبط با مربی (برای نقش مربی)</label><select name="related_coach"><?= option_list(coaches_list(), ($editUser['role'] ?? '') === 'coach' ? ($editUser['related_id'] ?? '') : '', 'full_name', 'id', 'بدون ارتباط') ?></select></div>
        <div class="field"><label>مرتبط با ورزشکار (برای نقش ورزشکار)</label><select name="related_athlete"><?= option_list(athletes_list(), ($editUser['role'] ?? '') === 'athlete' ? ($editUser['related_id'] ?? '') : '', 'full_name', 'id', 'بدون ارتباط') ?></select></div>
        <div class="field"><label class="check-pill"><input type="checkbox" name="is_active" value="1"<?= ($editUser['is_active'] ?? 1) ? ' checked' : '' ?>> حساب فعال است</label></div>
        <div class="field full"><div class="form-actions">
            <?php if ($editUser): ?><a class="btn btn-secondary" href="<?= e(url('settings', ['tab' => 'users'])) ?>">انصراف</a><?php endif; ?>
            <button class="btn btn-primary" type="submit"><?= $editUser ? 'ذخیره تغییرات' : 'ایجاد کاربر' ?></button>
        </div></div>
    </form>
</div></div>

<div class="card"><div class="card-head"><h2>فهرست کاربران</h2><small><?= persian_digits(count($users)) ?> حساب</small></div><div class="card-body no-pad">
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>نام</th><th>نام کاربری</th><th>نقش</th><th>آخرین ورود</th><th>وضعیت</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): ?>
        <tr><td class="cell-main"><?= e($u['full_name']) ?></td><td dir="ltr" style="text-align:right"><?= e($u['username']) ?></td>
        <td><?= status_badge($u['role']) ?></td>
        <td><?= e($u['last_login_at'] ? persian_date($u['last_login_at'], true) : '—') ?></td>
        <td><?= status_badge($u['is_active'] ? 'active' : 'inactive') ?></td>
        <td><div class="table-actions">
            <a class="btn btn-sm btn-secondary" href="<?= e(url('settings', ['tab' => 'users', 'action' => 'edit', 'id' => $u['id']])) ?>">ویرایش</a>
            <?php if ((int) $u['id'] !== (int) current_user()['id']): ?>
            <form method="post" onsubmit="return confirm('حذف این حساب کاربری انجام شود؟')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">حذف</button>
            </form>
            <?php endif; ?>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
</div></div>
<?php endif; ?>

<?php if ($tab === 'backup'): ?>
<div class="card"><div class="card-head"><h2>پشتیبان‌گیری از دیتابیس</h2></div><div class="card-body">
    <p>یک فایل SQL شامل ساختار جداول و تمام داده‌های باشگاه دریافت کنید. توصیه می‌شود پیش از به‌روزرسانی یا انتقال باشگاه به هاست جدید، از دیتابیس پشتیبان بگیرید.</p>
    <a class="btn btn-primary" href="<?= e(url('settings', ['tab' => 'backup', 'download' => 'sql'])) ?>">دریافت پشتیبان SQL</a>
    <hr style="border:0;border-top:1px solid var(--border);margin:22px 0">
    <h3>بازیابی پشتیبان در cPanel</h3>
    <ol style="padding-right:20px;color:var(--muted)">
        <li>در cPanel وارد <strong>phpMyAdmin</strong> شوید و دیتابیس باشگاه را انتخاب کنید.</li>
        <li>روی تب <strong>Import</strong> کلیک کرده و فایل SQL را بارگذاری کنید.</li>
        <li>برای انتقال به هاست جدید، ابتدا سامانه را نصب کنید سپس فایل پشتیبان را وارد دیتابیس نمایید.</li>
    </ol>
</div></div>
<?php endif; ?>

<?php if ($tab === 'system'):
    $driver = APP_CONFIG['db_driver'] ?? 'mysql';
    $tableCount = count(schema_statements($driver, DB_PREFIX));
    $logs = fetch_all('SELECT l.*, u.full_name AS user_name FROM {prefix}audit_logs l
        LEFT JOIN {prefix}users u ON u.id = l.user_id ORDER BY l.id DESC LIMIT 50');
?>
<div class="grid-2">
    <div class="card"><div class="card-head"><h2>اطلاعات سیستم</h2></div><div class="card-body"><div class="info-list">
        <div class="info-item"><small>نسخه سامانه</small><strong><?= e(APP_VERSION) ?></strong></div>
        <div class="info-item"><small>نسخه PHP</small><strong><?= e(PHP_VERSION) ?></strong></div>
        <div class="info-item"><small>درایور دیتابیس</small><strong><?= e(strtoupper($driver)) ?></strong></div>
        <div class="info-item"><small>نسخه PDO</small><strong><?= e(db()->getAttribute(PDO::ATTR_SERVER_VERSION)) ?></strong></div>
        <div class="info-item"><small>پیشوند جداول</small><strong dir="ltr"><?= e(DB_PREFIX) ?></strong></div>
        <div class="info-item"><small>تعداد جداول</small><strong><?= persian_digits($tableCount) ?></strong></div>
        <div class="info-item"><small>منطقه زمانی</small><strong><?= e(date_default_timezone_get()) ?></strong></div>
        <div class="info-item"><small>تاریخ نصب</small><strong><?= e(persian_date(setting('installed_at'), true)) ?></strong></div>
    </div></div></div>
    <div class="card"><div class="card-head"><h2>آخرین فعالیت‌ها</h2></div><div class="card-body">
        <?php if (!$logs): empty_state('فعالیتی ثبت نشده است.'); else: ?>
        <div class="timeline">
        <?php foreach ($logs as $l): ?>
            <div class="timeline-item">
                <div class="timeline-meta"><?= e(persian_date($l['created_at'], true)) ?> · <?= e($l['user_name'] ?: 'سیستم') ?></div>
                <div class="timeline-title"><?= e($l['action']) ?> <?= $l['entity'] ? ' / ' . e($l['entity']) : '' ?></div>
                <?php if ($l['details']): ?><div class="cell-sub"><?= e($l['details']) ?></div><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div></div>
</div>
<?php endif; ?>
<?php layout_footer(); ?>
