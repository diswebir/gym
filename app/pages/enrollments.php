<?php
/**
 * مدیریت ثبت‌نام‌ها
 */
require_login();
$scope = coach_scope();

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'create') {
        require_cap('edit');
        $athleteId = int_post('athlete_id');
        $classId = int_post('class_id');
        $class = db_one('SELECT * FROM classes WHERE id = ?', [$classId]);
        if (!$class || $athleteId <= 0) {
            flash_error('ورزشکار و کلاس را انتخاب کنید.');
            redirect(url('enrollments'));
        }
        if ($scope !== null && (int) $class['coach_id'] !== $scope) {
            deny('این کلاس به شما اختصاص داده نشده است.');
        }
        if (db_val('SELECT id FROM enrollments WHERE athlete_id = ? AND class_id = ?', [$athleteId, $classId])) {
            flash_error('این ورزشکار قبلاً در این کلاس ثبت‌نام شده است.');
            redirect(url('enrollments'));
        }
        $active = (int) db_val('SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status = ?', [$classId, 'active']);
        if ($active >= (int) $class['capacity']) {
            flash_error('ظرفیت کلاس تکمیل است.');
            redirect(url('enrollments'));
        }
        $startDate = parse_date_input(post('start_date'));
        if ($startDate === false || $startDate === null) {
            $startDate = date('Y-m-d');
        }
        $endDate = parse_date_input(post('end_date'));
        if ($endDate === false || $endDate === null) {
            $endDate = date('Y-m-d', strtotime($startDate . ' +1 month'));
        }
        $fee = num_or_null(post('fee'));
        $discount = num_or_null(post('discount'));
        db_insert('enrollments', [
            'athlete_id' => $athleteId,
            'class_id' => $classId,
            'status' => 'active',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'fee' => $fee !== null ? $fee : (float) $class['fee'],
            'discount' => $discount !== null ? $discount : 0,
            'paid' => 0,
            'notes' => trim((string) post('notes')) ?: null,
            'created_at' => now_iso(),
        ]);
        if ((int) $class['sport_id'] > 0 && !db_val('SELECT id FROM athlete_sports WHERE athlete_id = ? AND sport_id = ?', [$athleteId, $class['sport_id']])) {
            db_insert('athlete_sports', ['athlete_id' => $athleteId, 'sport_id' => (int) $class['sport_id'], 'level' => 'مبتدی', 'started_at' => date('Y-m-d')]);
        }
        flash_success('ثبت‌نام با موفقیت انجام شد.');
        redirect(url('enrollments'));
    }

    if ($action === 'cancel') {
        require_cap('edit');
        $enrollment = db_one('SELECT e.* FROM enrollments e WHERE e.id = ?', [int_post('id')]);
        if ($enrollment && ($scope === null || can_access_class((int) $enrollment['class_id']))) {
            db_update('enrollments', ['status' => 'cancelled'], 'id = ?', [$enrollment['id']]);
            flash_success('ثبت‌نام لغو شد.');
        }
        redirect(url('enrollments'));
    }

    if ($action === 'complete') {
        require_cap('edit');
        db_update('enrollments', ['status' => 'completed'], 'id = ?', [int_post('id')]);
        flash_success('ثبت‌نام به‌عنوان تکمیل‌شده علامت‌گذاری شد.');
        redirect(url('enrollments'));
    }

    if ($action === 'delete') {
        require_cap('delete');
        db_delete('enrollments', 'id = ?', [int_post('id')]);
        flash_success('ثبت‌نام حذف شد.');
        redirect(url('enrollments'));
    }
}

$q = trim((string) get('q'));
$status = (string) get('status');
$classFilter = int_get('class');
$filterType = (string) get('filter');
$today = today_iso();

$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR c.name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if (in_array($status, ['active', 'completed', 'cancelled'], true)) {
    $where[] = 'e.status = ?';
    $params[] = $status;
}
if ($classFilter > 0) {
    $where[] = 'e.class_id = ?';
    $params[] = $classFilter;
}
if ($filterType === 'expiring') {
    $where[] = 'e.end_date IS NOT NULL AND e.end_date BETWEEN ? AND ?';
    $params[] = $today;
    $params[] = date('Y-m-d', strtotime('+10 days'));
}
if ($filterType === 'debt') {
    $where[] = 'e.fee - e.discount - e.paid > 0 AND e.status = ?';
    $params[] = 'active';
}
if ($scope !== null) {
    $where[] = 'c.coach_id = ?';
    $params[] = $scope;
}
$whereSql = implode(' AND ', $where);

if ((string) get('view') === 'export') {
    $rows = db_all(
        'SELECT e.*, a.first_name, a.last_name, a.phone, c.name AS class_name, s.name AS sport_name
         FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id
         LEFT JOIN sports s ON s.id = c.sport_id WHERE ' . $whereSql . ' ORDER BY e.id DESC',
        $params
    );
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            full_name($row),
            $row['phone'],
            $row['class_name'],
            $row['sport_name'],
            jdate($row['start_date'], false, false),
            jdate($row['end_date'], false, false),
            (float) $row['fee'],
            (float) $row['discount'],
            (float) $row['paid'],
            max(0, (float) $row['fee'] - (float) $row['discount'] - (float) $row['paid']),
            ['active' => 'فعال', 'completed' => 'تکمیل', 'cancelled' => 'لغو'][$row['status']] ?? $row['status'],
        ];
    }
    csv_download('enrollments-' . date('Ymd'), ['ورزشکار', 'تلفن', 'کلاس', 'رشته', 'شروع', 'پایان', 'شهریه', 'تخفیف', 'پرداخت‌شده', 'مانده', 'وضعیت'], $out);
}

$total = (int) db_val(
    'SELECT COUNT(*) FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id WHERE ' . $whereSql,
    $params
);
$pg = paginate($total, 15);
$rows = db_all(
    'SELECT e.*, a.first_name, a.last_name, a.photo, a.phone, c.name AS class_name, c.days, c.capacity, s.name AS sport_name, s.color AS sport_color,
            co.first_name AS coach_first, co.last_name AS coach_last
     FROM enrollments e INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id
     LEFT JOIN sports s ON s.id = c.sport_id LEFT JOIN coaches co ON co.id = c.coach_id
     WHERE ' . $whereSql . ' ORDER BY (e.status = \'active\') DESC, e.id DESC LIMIT ' . $pg['per_page'] . ' OFFSET ' . $pg['offset'],
    $params
);

$activeCount = (int) db_val(
    'SELECT COUNT(*) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.status = \'active\'' . ($scope !== null ? ' AND c.coach_id = ?' : ''),
    $scope !== null ? [$scope] : []
);
$expiringCount = (int) db_val(
    'SELECT COUNT(*) FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.status = \'active\' AND e.end_date BETWEEN ? AND ?' . ($scope !== null ? ' AND c.coach_id = ?' : ''),
    array_merge([$today, date('Y-m-d', strtotime('+10 days'))], $scope !== null ? [$scope] : [])
);
$debtTotal = (float) db_val(
    'SELECT COALESCE(SUM(CASE WHEN e.fee - e.discount - e.paid > 0 THEN e.fee - e.discount - e.paid ELSE 0 END),0)
     FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.status = \'active\'' . ($scope !== null ? ' AND c.coach_id = ?' : ''),
    $scope !== null ? [$scope] : []
);

$classesList = db_all('SELECT c.*, s.name AS sport_name FROM classes c LEFT JOIN sports s ON s.id = c.sport_id WHERE c.active = 1' . ($scope !== null ? ' AND c.coach_id = ?' : '') . ' ORDER BY c.name', $scope !== null ? [$scope] : []);
$athletesList = db_all('SELECT * FROM athletes WHERE status IN (\'active\',\'trial\') ORDER BY last_name');
$filterQuery = array_filter(['q' => $q, 'status' => $status, 'class' => $classFilter ?: null, 'filter' => $filterType]);
$pageActions = '<a class="btn btn-outline btn-sm" href="' . e(url('enrollments', array_merge($filterQuery, ['view' => 'export']))) . '">' . icon('download') . ' خروجی اکسل</a>';
if (has_cap('edit')) {
    $pageActions .= '<a class="btn btn-primary btn-sm" href="#new-enrollment">' . icon('plus') . ' ثبت‌نام جدید</a>';
}
$pageSubtitle = 'ثبت‌نام ورزشکاران در کلاس‌ها و پیگیری وضعیت شهریه';
?>

<div class="mini-stats mb-2">
    <div class="mini-stat"><strong><?= fa_num($activeCount) ?></strong><span>ثبت‌نام فعال</span></div>
    <div class="mini-stat"><strong><?= fa_num($expiringCount) ?></strong><span>نزدیک به پایان</span></div>
    <div class="mini-stat"><strong style="color:var(--danger)"><?= money($debtTotal) ?></strong><span>شهریه معوق</span></div>
    <div class="mini-stat"><strong><?= fa_num($total) ?></strong><span>نتیجه فیلتر</span></div>
</div>

<div class="grid <?= has_cap('edit') ? 'grid-sidebar' : '' ?>">
    <div class="card">
        <form class="filter-bar" method="get" action="index.php">
            <input type="hidden" name="page" value="enrollments">
            <div class="field search-field">
                <span class="field-label">جست‌وجو</span>
                <span class="input-wrap">
                    <?= icon('search') ?>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام ورزشکار یا کلاس...">
                </span>
            </div>
            <div class="field">
                <span class="field-label">کلاس</span>
                <select name="class" data-auto-submit>
                    <option value="">همه کلاس‌ها</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= selected($classFilter, $c['id']) ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <span class="field-label">وضعیت</span>
                <select name="status" data-auto-submit>
                    <option value="">همه</option>
                    <option value="active"<?= selected($status, 'active') ?>>فعال</option>
                    <option value="completed"<?= selected($status, 'completed') ?>>تکمیل‌شده</option>
                    <option value="cancelled"<?= selected($status, 'cancelled') ?>>لغو‌شده</option>
                </select>
            </div>
            <div class="field">
                <span class="field-label">فیلتر سریع</span>
                <select name="filter" data-auto-submit>
                    <option value="">—</option>
                    <option value="expiring"<?= selected($filterType, 'expiring') ?>>نزدیک به پایان</option>
                    <option value="debt"<?= selected($filterType, 'debt') ?>>دارای بدهی</option>
                </select>
            </div>
            <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال</button>
            <?php if ($filterQuery): ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('enrollments')) ?>">حذف فیلترها</a>
            <?php endif; ?>
        </form>

        <?php if (!$rows): ?>
            <div class="empty-state">
                <?= icon('enroll', 'icon-xl') ?>
                <h3>ثبت‌نامی یافت نشد</h3>
                <p>ورزشکاران را در کلاس‌ها ثبت‌نام کنید تا شهریه، حضور و پیشرفت آن‌ها قابل پیگیری باشد.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>ورزشکار</th>
                        <th>کلاس</th>
                        <th class="hide-sm">بازه</th>
                        <th>شهریه / مانده (<?= e(setting('currency', 'تومان')) ?>)</th>
                        <th>وضعیت</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $e): ?>
                        <?php $remain = max(0, (float) $e['fee'] - (float) $e['discount'] - (float) $e['paid']); ?>
                        <tr>
                            <td>
                                <div class="cell-person">
                                    <?= avatar($e, 'sm') ?>
                                    <span>
                                        <a class="name" href="<?= e(url('athlete_view', ['id' => $e['athlete_id']])) ?>"><?= e(full_name($e)) ?></a>
                                        <span class="sub"><?= e(fa_digits($e['phone'] ?: '—')) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <a href="<?= e(url('class_view', ['id' => $e['class_id']])) ?>"><?= e($e['class_name']) ?></a>
                                <span class="sub small muted" style="display:block">
                                    <?= e($e['sport_name'] ?: '—') ?>
                                    · <?= e(trim(($e['coach_first'] ?? '') . ' ' . ($e['coach_last'] ?? '')) ?: 'بدون مربی') ?>
                                </span>
                            </td>
                            <td class="hide-sm small">
                                <?= e(jdate($e['start_date'])) ?><br>
                                تا <?= e(jdate($e['end_date'])) ?>
                                <?php if ($e['end_date'] && $e['status'] === 'active'): ?>
                                    <?php $days = days_until($e['end_date']); ?>
                                    <?= $days >= 0 && $days <= 10 ? badge(fa_num($days) . ' روز', 'warning') : '' ?>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <span class="num"><?= money($e['fee'], false) ?></span>
                                <?php if ($remain > 0): ?>
                                    <br><span style="color:var(--danger)" class="num">مانده: <?= money($remain, false) ?></span>
                                <?php else: ?>
                                    <br><span style="color:var(--emerald-dark)">تسویه شده</span>
                                <?php endif; ?>
                            </td>
                            <td><?= enrollment_status_badge($e['status']) ?></td>
                            <td>
                                <div class="actions">
                                    <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $e['athlete_id'], 'tab' => 'enrollments'])) ?>" title="پرونده ورزشکار"><?= icon('eye') ?></a>
                                    <?php if (has_cap('edit') && $e['status'] === 'active'): ?>
                                        <form method="post" data-confirm="ثبت‌نام لغو شود؟">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="cancel">
                                            <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
                                            <button class="btn-icon" type="submit" title="لغو ثبت‌نام"><?= icon('close') ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (has_cap('delete')): ?>
                                        <form method="post" data-confirm="این ثبت‌نام حذف شود؟">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $e['id'] ?>">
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
                <?= pager($pg, 'enrollments', $filterQuery) ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (has_cap('edit')): ?>
        <div class="card" id="new-enrollment">
            <div class="card-head">
                <h2><?= icon('plus') ?> ثبت‌نام جدید</h2>
            </div>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">
                <div class="card-body">
                    <div class="form-stack">
                        <label class="field">
                            <span class="field-label">ورزشکار <span class="req">*</span></span>
                            <select name="athlete_id" required>
                                <option value="">انتخاب ورزشکار...</option>
                                <?php foreach ($athletesList as $a): ?>
                                    <option value="<?= (int) $a['id'] ?>"><?= e(full_name($a)) ?><?= $a['phone'] ? ' — ' . e(fa_digits($a['phone'])) : '' ?></option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-hint">ورزشکار جدید؟ <a href="<?= e(url('athlete_new')) ?>">ابتدا او را ثبت کنید</a>.</span>
                        </label>
                        <label class="field">
                            <span class="field-label">کلاس <span class="req">*</span></span>
                            <select name="class_id" required>
                                <option value="">انتخاب کلاس...</option>
                                <?php foreach ($classesList as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" data-fee="<?= (float) $c['fee'] ?>">
                                        <?= e($c['name']) ?><?= $c['sport_name'] ? ' — ' . e($c['sport_name']) : '' ?> (<?= fa_num($c['capacity']) ?> نفر)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="form-grid">
                            <label class="field">
                                <span class="field-label">شهریه</span>
                                <input type="text" name="fee" inputmode="numeric" placeholder="خالی = شهریه کلاس">
                            </label>
                            <label class="field">
                                <span class="field-label">تخفیف</span>
                                <input type="text" name="discount" inputmode="numeric" value="0">
                            </label>
                            <label class="field">
                                <span class="field-label">شروع (شمسی)</span>
                                <input type="text" name="start_date" data-jalali value="<?= e(jdate_input(date('Y-m-d'))) ?>">
                            </label>
                            <label class="field">
                                <span class="field-label">پایان (شمسی)</span>
                                <input type="text" name="end_date" data-jalali value="<?= e(jdate_input(date('Y-m-d', strtotime('+1 month')))) ?>">
                            </label>
                        </div>
                        <label class="field">
                            <span class="field-label">توضیح</span>
                            <input type="text" name="notes" placeholder="اختیاری">
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> ثبت‌نام ورزشکار</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
