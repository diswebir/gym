<?php
/** مدیریت ورزشکاران */
require_perm('view_athletes');

$action = (string) (get('action') !== '' ? get('action') : post('action'));
$id = get_int('id');
$isAdmin = is_admin();

/* ------------------------------- حذف ----------------------------------- */
if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    require_perm('edit_athletes');
    verify_csrf();
    if (!$isAdmin) {
        flash('فقط مدیر باشگاه می‌تواند ورزشکار را حذف کند.', 'danger');
        redirect(url('athletes'));
    }
    $id = post_int('id');
    $athlete = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$id]);
    if (!$athlete) {
        flash('ورزشکار یافت نشد.', 'danger');
        redirect(url('athletes'));
    }
    db_transaction(function () use ($id) {
        db_delete('athlete_disciplines', 'athlete_id = :id', [':id' => $id]);
        db_delete('class_enrollments', 'athlete_id = :id', [':id' => $id]);
        db_delete('attendance', 'athlete_id = :id', [':id' => $id]);
        db_delete('progress_logs', 'athlete_id = :id', [':id' => $id]);
        db_delete('goals', 'athlete_id = :id', [':id' => $id]);
        db_delete('users', 'role = "athlete" AND related_id = :id', [':id' => $id]);
        db_delete('athletes', 'id = :id', [':id' => $id]);
    });
    log_action('delete', 'athletes', $id, $athlete['full_name']);
    flash('ورزشکار و سوابق مرتبط با او حذف شد.');
    redirect(url('athletes'));
}

/* --------------------------- فرم ایجاد / ویرایش -------------------------- */
if ($action === 'create' || $action === 'edit') {
    require_perm('edit_athletes');
    $row = null;
    if ($action === 'edit') {
        $row = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$id]);
        if (!$row) {
            flash('ورزشکار یافت نشد.', 'danger');
            redirect(url('athletes'));
        }
    }
    $errors = [];
    $discs = disciplines_list();
    $selectedDiscs = [];
    $linkedUser = null;
    if ($row) {
        $selectedDiscs = array_map('intval', array_column(
            fetch_all('SELECT discipline_id FROM {prefix}athlete_disciplines WHERE athlete_id = ?', [$row['id']]),
            'discipline_id'
        ));
        $linkedUser = fetch_one('SELECT id, username FROM {prefix}users WHERE role = "athlete" AND related_id = ?', [$row['id']]);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $data = [
            'full_name'         => clean(post('full_name')),
            'phone'             => clean(post('phone')),
            'email'             => clean(post('email')),
            'gender'            => clean(post('gender')),
            'birth_date'        => clean(post('birth_date')) ?: null,
            'join_date'         => clean(post('join_date')) ?: today(),
            'membership_type'   => clean(post('membership_type')),
            'emergency_contact' => clean(post('emergency_contact')),
            'medical_notes'     => clean(post('medical_notes')),
            'status'            => in_array(post('status'), ['active','paused','inactive'], true) ? post('status') : 'active',
            'notes'             => clean(post('notes')),
        ];
        $checkedDiscs = array_map('intval', (array) post('disciplines', []));
        $makeAccount = $isAdmin && post('make_account') === '1';
        $username = clean(post('username'));
        $password = (string) post('password');

        if ($data['full_name'] === '') $errors[] = 'نام و نام خانوادگی الزامی است.';
        if ($data['phone'] === '') $errors[] = 'شماره تلفن الزامی است.';
        if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'نشانی ایمیل معتبر نیست.';
        $dup = fetch_column('SELECT COUNT(*) FROM {prefix}athletes WHERE phone = ?' . ($row ? ' AND id <> ?' : ''),
            $row ? [$data['phone'], $row['id']] : [$data['phone']]);
        if ($dup) $errors[] = 'شماره تلفن قبلاً برای ورزشکار دیگری ثبت شده است.';
        if ($makeAccount && !$linkedUser) {
            if ($username === '' || strlen($username) < 4) $errors[] = 'نام کاربری حداقل ۴ کاراکتر باشد.';
            if (strlen($password) < 8) $errors[] = 'رمز عبور حداقل ۸ کاراکتر باشد.';
            if ($username !== '' && fetch_column('SELECT COUNT(*) FROM {prefix}users WHERE username = ?', [$username])) {
                $errors[] = 'این نام کاربری قبلاً استفاده شده است.';
            }
        }

        if (!$errors) {
            $newId = $row ? $row['id'] : null;
            db_transaction(function () use ($data, $checkedDiscs, $row, &$newId, $makeAccount, $username, $password, $linkedUser) {
                $data['updated_at'] = now();
                if ($row) {
                    db_update('athletes', $data, 'id = :id', [':id' => $row['id']]);
                } else {
                    $newId = db_insert('athletes', $data);
                }
                db_delete('athlete_disciplines', 'athlete_id = :id', [':id' => $newId]);
                foreach ($checkedDiscs as $discId) {
                    if (fetch_column('SELECT COUNT(*) FROM {prefix}disciplines WHERE id = ?', [$discId])) {
                        db_insert('athlete_disciplines', [
                            'athlete_id'    => $newId,
                            'discipline_id' => $discId,
                            'level'         => 'مبتدی',
                            'start_date'    => $data['join_date'],
                            'status'        => 'active',
                        ]);
                    }
                }
                if ($makeAccount && !$linkedUser) {
                    db_insert('users', [
                        'username'      => $username,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name'     => $data['full_name'],
                        'role'          => 'athlete',
                        'related_id'    => $newId,
                        'is_active'     => 1,
                    ]);
                }
            });
            log_action($row ? 'update' : 'create', 'athletes', (int) $newId, $data['full_name']);
            flash($row ? 'اطلاعات ورزشکار به‌روزرسانی شد.' : 'ورزشکار جدید ثبت شد.');
            redirect(url('athletes', ['action' => 'view', 'id' => $newId]));
        }
        set_old(array_merge($data, ['disciplines' => $checkedDiscs, 'username' => $username]));
    }

    $v = $_SESSION['old_input'] ?? ($row ?? []);
    $sel = $selectedDiscs;
    if (isset($_SESSION['old_input'])) {
        $sel = array_map('intval', (array) ($_SESSION['old_input']['disciplines'] ?? []));
    }
    clear_old();

    layout_header($row ? 'ویرایش ورزشکار' : 'ثبت ورزشکار جدید', 'athletes');
    page_heading($row ? 'ویرایش: ' . $row['full_name'] : 'ثبت ورزشکار جدید',
        'اطلاعات فردی، عضویت و رشته‌های ورزشی ورزشکار',
        '<a class="btn btn-secondary" href="' . e(url('athletes')) . '">بازگشت به فهرست</a>');
    ?>
    <?php if ($errors): ?><div class="alert alert-danger"><ul style="margin:0;padding-right:18px"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <div class="card"><div class="card-head"><h2>اطلاعات فردی و عضویت</h2></div><div class="card-body">
            <div class="form-grid">
                <div class="field"><label>نام و نام خانوادگی <span class="req">*</span></label><input type="text" name="full_name" required value="<?= e($v['full_name'] ?? '') ?>"></div>
                <div class="field"><label>شماره تلفن <span class="req">*</span></label><input type="tel" name="phone" required dir="ltr" value="<?= e($v['phone'] ?? '') ?>"></div>
                <div class="field"><label>ایمیل</label><input type="email" name="email" dir="ltr" value="<?= e($v['email'] ?? '') ?>"></div>
                <div class="field"><label>جنسیت</label><select name="gender">
                    <?= option_list([['id'=>'male','name'=>'مرد'],['id'=>'female','name'=>'زن']], $v['gender'] ?? '', 'name', 'id', 'انتخاب نشده') ?>
                </select></div>
                <div class="field"><label>تاریخ تولد</label><input type="date" name="birth_date" value="<?= e($v['birth_date'] ?? '') ?>"></div>
                <div class="field"><label>تاریخ عضویت</label><input type="date" name="join_date" value="<?= e($v['join_date'] ?? today()) ?>"></div>
                <div class="field"><label>نوع عضویت</label><select name="membership_type">
                    <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>$x], ['ماهانه','فصلی','سالانه','آزمایشی','ویژه']), $v['membership_type'] ?? '', 'name', 'id', 'انتخاب نشده') ?>
                </select></div>
                <div class="field"><label>وضعیت</label><select name="status">
                    <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','paused','inactive']), $v['status'] ?? 'active', 'name', 'id') ?>
                </select></div>
                <div class="field"><label>تماس اضطراری</label><input type="text" name="emergency_contact" dir="ltr" value="<?= e($v['emergency_contact'] ?? '') ?>"></div>
                <div class="field"><label>یادداشت پزشکی</label><input type="text" name="medical_notes" value="<?= e($v['medical_notes'] ?? '') ?>" placeholder="مثلاً: آسیب زانو، حساسیت…"></div>
                <div class="field full"><label>توضیحات</label><textarea name="notes"><?= e($v['notes'] ?? '') ?></textarea></div>
            </div>
        </div></div>

        <div class="card"><div class="card-head"><h2>رشته‌های ورزشی</h2><small>می‌توانید بعداً سطح و وضعیت هر رشته را در صفحه «رشته‌های ورزشکاران» ویرایش کنید</small></div><div class="card-body">
            <?php if (!$discs): empty_state('هنوز رشته ورزشی ثبت نشده است.'); else: ?>
            <div class="check-grid">
                <?php foreach ($discs as $d): ?>
                    <label class="check-pill"><input type="checkbox" name="disciplines[]" value="<?= (int) $d['id'] ?>"<?= in_array((int) $d['id'], $sel, true) ? ' checked' : '' ?>>
                        <span class="color-dot" style="background:<?= e($d['color']) ?>"></span><?= e($d['name']) ?></label>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div></div>

        <?php if ($isAdmin): ?>
        <div class="card"><div class="card-head"><h2>حساب ورود به پنل (اختیاری)</h2><small>به ورزشکار اجازه می‌دهد روند پیشرفت و کلاس‌های خود را ببیند</small></div><div class="card-body">
            <?php if ($linkedUser): ?>
                <p>این ورزشکار دارای حساب کاربری <strong dir="ltr"><?= e($linkedUser['username']) ?></strong> است.</p>
            <?php else: ?>
                <label class="check-pill" style="margin-bottom:14px"><input type="checkbox" name="make_account" value="1" id="makeAccount"> ایجاد حساب کاربری برای این ورزشکار</label>
                <div class="form-grid" id="accountFields">
                    <div class="field"><label>نام کاربری</label><input type="text" name="username" dir="ltr" value="<?= e($v['username'] ?? '') ?>"></div>
                    <div class="field"><label>رمز عبور (حداقل ۸ کاراکتر)</label><input type="password" name="password" dir="ltr"></div>
                </div>
            <?php endif; ?>
        </div></div>
        <?php endif; ?>

        <div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('athletes')) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit"><?= $row ? 'ذخیره تغییرات' : 'ثبت ورزشکار' ?></button>
        </div>
    </form>
    <script>
        var mk = document.getElementById('makeAccount');
        if (mk) mk.addEventListener('change', function () {
            document.getElementById('accountFields').style.opacity = mk.checked ? '1' : '.45';
        });
    </script>
    <?php
    layout_footer();
    exit;
}

/* ------------------------------- نمایش جزئیات ---------------------------- */
if ($action === 'view') {
    $a = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$id]);
    if (!$a) {
        flash('ورزشکار یافت نشد.', 'danger');
        redirect(url('athletes'));
    }
    $discs = fetch_all('SELECT ad.*, d.name, d.color FROM {prefix}athlete_disciplines ad
        JOIN {prefix}disciplines d ON d.id = ad.discipline_id
        WHERE ad.athlete_id = ? ORDER BY ad.start_date DESC', [$id]);
    $classes = fetch_all('SELECT e.*, c.title, c.days, c.start_time, c.room, d.name AS discipline_name,
        co.full_name AS coach_name,
        (SELECT COUNT(*) FROM {prefix}attendance at2 WHERE at2.class_id = c.id AND at2.athlete_id = e.athlete_id AND at2.status IN ("present","late")) AS present_count,
        (SELECT COUNT(*) FROM {prefix}attendance at2 WHERE at2.class_id = c.id AND at2.athlete_id = e.athlete_id) AS total_count
        FROM {prefix}class_enrollments e
        JOIN {prefix}classes c ON c.id = e.class_id
        LEFT JOIN {prefix}disciplines d ON d.id = c.discipline_id
        LEFT JOIN {prefix}coaches co ON co.id = c.coach_id
        WHERE e.athlete_id = ? ORDER BY e.enrolled_at DESC', [$id]);
    $logs = fetch_all('SELECT p.*, d.name AS discipline_name, co.full_name AS coach_name
        FROM {prefix}progress_logs p
        LEFT JOIN {prefix}disciplines d ON d.id = p.discipline_id
        LEFT JOIN {prefix}coaches co ON co.id = p.coach_id
        WHERE p.athlete_id = ? ORDER BY p.log_date DESC, p.id DESC', [$id]);
    $goals = fetch_all('SELECT * FROM {prefix}goals WHERE athlete_id = ? ORDER BY status, deadline', [$id]);

    $chartRows = array_reverse($logs);
    $labels = array_map(fn($r) => persian_date($r['log_date'], false, false), $chartRows);
    $chart = svg_line_chart($labels, [
        ['name' => 'قدرت', 'color' => '#0d9488', 'data' => array_map(fn($r) => $r['strength_score'], $chartRows)],
        ['name' => 'استقامت', 'color' => '#2563eb', 'data' => array_map(fn($r) => $r['endurance_score'], $chartRows)],
        ['name' => 'تکنیک', 'color' => '#ea580c', 'data' => array_map(fn($r) => $r['technique_score'], $chartRows)],
    ], 0, 100);

    layout_header('پرونده: ' . $a['full_name'], 'athletes');
    page_heading('پرونده ورزشکار', 'مشاهده کامل اطلاعات، کلاس‌ها، رشته‌ها و روند پیشرفت',
        '<a class="btn btn-secondary" href="' . e(url('athletes')) . '">فهرست ورزشکاران</a>'
        . (has_perm('edit_athletes') ? '<a class="btn btn-secondary" href="' . e(url('athletes', ['action' => 'edit', 'id' => $id])) . '">ویرایش</a>' : '')
        . (has_perm('manage_progress') ? '<a class="btn btn-primary" href="' . e(url('progress', ['action' => 'create', 'athlete_id' => $id])) . '">+ ثبت پیشرفت</a>' : ''));
    ?>
    <div class="card"><div class="card-body">
        <div class="profile-head">
            <span class="profile-avatar"><?= e(mb_substr($a['full_name'], 0, 1, 'UTF-8')) ?></span>
            <div style="flex:1">
                <h2><?= e($a['full_name']) ?> <?= status_badge($a['status']) ?></h2>
                <div class="cell-sub"><?= e($a['membership_type'] ?: 'بدون نوع عضویت') ?> · عضو از <?= e(persian_date($a['join_date'])) ?></div>
            </div>
            <div class="btn-group">
                <?php if (has_perm('manage_enrollments')): ?>
                    <a class="btn btn-sm btn-secondary" href="<?= e(url('enrollments', ['athlete_id' => $id])) ?>">ثبت نام در کلاس</a>
                <?php endif; ?>
                <?php if (has_perm('manage_athlete_disciplines')): ?>
                    <a class="btn btn-sm btn-secondary" href="<?= e(url('athlete_disciplines', ['athlete_id' => $id])) ?>">افزودن رشته</a>
                <?php endif; ?>
                <?php if ($isAdmin): ?>
                <form method="post" onsubmit="return confirm('آیا از حذف این ورزشکار و تمام سوابقش اطمینان دارید؟')">
                    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $id ?>">
                    <button class="btn btn-sm btn-danger" type="submit">حذف</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div></div>

    <div class="grid-2">
        <div class="card"><div class="card-head"><h2>اطلاعات تماس و عضویت</h2></div><div class="card-body">
            <div class="info-list">
                <div class="info-item"><small>تلفن</small><strong dir="ltr"><?= e($a['phone']) ?></strong></div>
                <div class="info-item"><small>ایمیل</small><strong dir="ltr"><?= e($a['email'] ?: '—') ?></strong></div>
                <div class="info-item"><small>جنسیت</small><strong><?= e($a['gender'] === 'female' ? 'زن' : ($a['gender'] === 'male' ? 'مرد' : '—')) ?></strong></div>
                <div class="info-item"><small>تاریخ تولد</small><strong><?= e(persian_date($a['birth_date'])) ?></strong></div>
                <div class="info-item"><small>تماس اضطراری</small><strong dir="ltr"><?= e($a['emergency_contact'] ?: '—') ?></strong></div>
                <div class="info-item"><small>تاریخ عضویت</small><strong><?= e(persian_date($a['join_date'])) ?></strong></div>
                <div class="info-item"><small>یادداشت پزشکی</small><strong><?= e($a['medical_notes'] ?: '—') ?></strong></div>
                <div class="info-item"><small>توضیحات</small><strong><?= e($a['notes'] ?: '—') ?></strong></div>
            </div>
        </div></div>
        <div class="card"><div class="card-head"><h2>رشته‌های ورزشی</h2>
            <?php if (has_perm('manage_athlete_disciplines')): ?><a class="btn btn-sm btn-secondary" href="<?= e(url('athlete_disciplines', ['action' => 'create', 'athlete_id' => $id])) ?>">+ رشته</a><?php endif; ?>
        </div><div class="card-body">
            <?php if (!$discs): empty_state('ورزشکار در رشته‌ای ثبت نشده است.'); else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>رشته</th><th>سطح</th><th>از تاریخ</th><th>وضعیت</th></tr></thead><tbody>
            <?php foreach ($discs as $d): ?>
                <tr><td class="cell-main"><span class="color-dot" style="background:<?= e($d['color']) ?>"></span><?= e($d['name']) ?></td>
                <td><?= e($d['level'] ?: '—') ?></td><td><?= e(persian_date($d['start_date'])) ?></td><td><?= status_badge($d['status']) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        </div></div>
    </div>

    <div class="card"><div class="card-head"><h2>کلاس‌ها و حضور</h2></div><div class="card-body no-pad">
        <?php if (!$classes): empty_state('ورزشکار در کلاسی ثبت‌نام نکرده است.'); else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>کلاس</th><th>مربی</th><th>زمان‌بندی</th><th>حضور</th><th>وضعیت</th></tr></thead><tbody>
        <?php foreach ($classes as $c):
            $rate = $c['total_count'] ? round($c['present_count'] * 100 / $c['total_count']) : 0;
        ?>
            <tr><td class="cell-main"><a href="<?= e(url('classes', ['action' => 'view', 'id' => $c['class_id']])) ?>"><?= e($c['title']) ?></a><span class="cell-sub"><?= e($c['discipline_name'] ?: '—') ?></span></td>
            <td><?= e($c['coach_name'] ?: '—') ?></td>
            <td><?= e(days_label($c['days'])) ?><span class="cell-sub"><?= e($c['start_time']) ?></span></td>
            <td style="min-width:130px"><div class="progress-track"><div class="progress-fill<?= $rate >= 80 ? ' full' : '' ?>" style="width:<?= $rate ?>%"></div></div><small class="cell-sub"><?= persian_digits($c['present_count'] . ' / ' . $c['total_count'] . ' جلسه') ?></small></td>
            <td><?= status_badge($c['status']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div></div>

    <div class="grid-2">
        <div class="card"><div class="card-head"><h2>روند پیشرفت (امتیازها)</h2><a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'chart', 'athlete_id' => $id])) ?>">نمودار کامل</a></div>
            <div class="card-body"><?= $chart ?></div></div>
        <div class="card"><div class="card-head"><h2>اهداف</h2>
            <?php if (has_perm('manage_goals')): ?><a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'goals', 'athlete_id' => $id])) ?>">مدیریت اهداف</a><?php endif; ?>
        </div><div class="card-body no-pad">
            <?php if (!$goals): empty_state('هدفی برای این ورزشکار ثبت نشده است.'); else: ?>
            <div class="table-wrap"><table class="data-table"><thead><tr><th>هدف</th><th>پیشرفت</th><th>مهلت</th></tr></thead><tbody>
            <?php foreach ($goals as $g):
                $pct = $g['target_value'] > 0 ? min(100, (int) round($g['current_value'] * 100 / $g['target_value'])) : 0;
            ?>
                <tr><td class="cell-main"><?= e($g['title']) ?></td>
                <td style="min-width:130px"><div class="progress-track"><div class="progress-fill<?= $pct >= 100 ? ' full' : '' ?>" style="width:<?= $pct ?>%"></div></div><small class="cell-sub"><?= e($g['current_value'] . ' / ' . $g['target_value'] . ' ' . $g['unit']) ?></small></td>
                <td><?= e(persian_date($g['deadline'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
            <?php endif; ?>
        </div></div>
    </div>

    <div class="card"><div class="card-head"><h2>تاریخچه روند پیشرفت</h2></div><div class="card-body no-pad">
        <?php if (!$logs): empty_state('گزارشی ثبت نشده است.'); else: ?>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>تاریخ</th><th>عنوان</th><th>رشته</th><th>وزن (کگ)</th><th>قدرت</th><th>استقامت</th><th>تکنیک</th><th>ارزیابی</th></tr></thead><tbody>
        <?php foreach ($logs as $l): ?>
            <tr><td><?= e(persian_date($l['log_date'])) ?></td><td class="cell-main"><?= e($l['title'] ?: '—') ?><span class="cell-sub"><?= e(truncate_text($l['notes'], 70)) ?></span></td>
            <td><?= e($l['discipline_name'] ?: '—') ?></td><td class="num"><?= e($l['weight_kg'] ?? '—') ?></td>
            <td class="num"><?= e($l['strength_score'] ?? '—') ?></td><td class="num"><?= e($l['endurance_score'] ?? '—') ?></td>
            <td class="num"><?= e($l['technique_score'] ?? '—') ?></td><td class="num stars"><?= $l['rating'] ? str_repeat('★', (int) $l['rating']) : '—' ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
        <?php endif; ?>
    </div></div>
    <?php
    layout_footer();
    exit;
}

/* -------------------------------- فهرست --------------------------------- */
$q = clean((string) get('q'));
$status = clean((string) get('status'));
$discFilter = get_int('discipline_id');

$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(a.full_name LIKE :q OR a.phone LIKE :q)'; $params[':q'] = '%' . $q . '%'; }
if (in_array($status, ['active','paused','inactive'], true)) { $where[] = 'a.status = :st'; $params[':st'] = $status; }
$sql = 'SELECT a.* FROM {prefix}athletes a';
if ($discFilter > 0) {
    $sql .= ' JOIN {prefix}athlete_disciplines ad ON ad.athlete_id = a.id AND ad.discipline_id = :did';
    $params[':did'] = $discFilter;
}
$sql .= ' WHERE ' . implode(' AND ', $where) . ' ORDER BY a.id DESC LIMIT 200';
$rows = fetch_all($sql, $params);

$discMap = [];
foreach (fetch_all('SELECT ad.athlete_id, d.name FROM {prefix}athlete_disciplines ad JOIN {prefix}disciplines d ON d.id = ad.discipline_id') as $x) {
    $discMap[$x['athlete_id']][] = $x['name'];
}
$allDiscs = disciplines_list();

layout_header('ورزشکاران', 'athletes');
page_heading('ورزشکاران', 'مدیریت اطلاعات، عضویت و جستجوی ورزشکاران باشگاه',
    has_perm('edit_athletes') ? '<a class="btn btn-primary" href="' . e(url('athletes', ['action' => 'create'])) . '">+ ثبت ورزشکار</a>' : '');
?>
<form class="filter-bar" method="get">
    <input type="hidden" name="page" value="athletes">
    <div class="field"><label>جستجو (نام / تلفن)</label><input type="text" name="q" value="<?= e($q) ?>" placeholder="جستجو…"></div>
    <div class="field"><label>رشته</label><select name="discipline_id"><?= option_list($allDiscs, $discFilter, 'name', 'id', 'همه رشته‌ها') ?></select></div>
    <div class="field" style="max-width:160px"><label>وضعیت</label><select name="status">
        <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['active','paused','inactive']), $status, 'name', 'id', 'همه وضعیت‌ها') ?>
    </select></div>
    <button class="btn btn-primary" type="submit">فیلتر</button>
    <a class="btn btn-secondary" href="<?= e(url('athletes')) ?>">پاک کردن</a>
</form>

<div class="card"><div class="card-head"><h2>فهرست ورزشکاران</h2><small><?= persian_digits(count($rows)) ?> نفر</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('ورزشکاری با این مشخصات یافت نشد.',
    has_perm('edit_athletes') ? '<a class="btn btn-primary btn-sm" href="' . e(url('athletes', ['action' => 'create'])) . '">ثبت اولین ورزشکار</a>' : '');
else: ?>
<div class="table-wrap"><table class="data-table" id="athletesTable">
    <thead><tr><th>نام</th><th>تلفن</th><th>رشته‌ها</th><th>عضویت</th><th>نوع</th><th>وضعیت</th><th>عملیات</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $a): ?>
        <tr>
            <td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $a['id']])) ?>"><?= e($a['full_name']) ?></a>
                <span class="cell-sub"><?= e($a['email']) ?></span></td>
            <td dir="ltr" style="text-align:right"><?= e($a['phone']) ?></td>
            <td><?php
                $names = $discMap[$a['id']] ?? [];
                echo $names ? e(implode('، ', array_slice($names, 0, 3)) . (count($names) > 3 ? ' و …' : '')) : '—';
            ?></td>
            <td><?= e(persian_date($a['join_date'])) ?></td>
            <td><?= e($a['membership_type'] ?: '—') ?></td>
            <td><?= status_badge($a['status']) ?></td>
            <td><div class="table-actions">
                <a class="btn btn-sm btn-secondary" href="<?= e(url('athletes', ['action' => 'view', 'id' => $a['id']])) ?>">پرونده</a>
                <?php if (has_perm('edit_athletes')): ?>
                    <a class="btn btn-sm btn-secondary" href="<?= e(url('athletes', ['action' => 'edit', 'id' => $a['id']])) ?>">ویرایش</a>
                <?php endif; ?>
            </div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
</div></div>
<?php layout_footer(); ?>
