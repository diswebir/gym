<?php
/**
 * فهرست ورزشکاران
 */
require_login();
$scope = coach_scope();

/* ------------------------------ عملیات ------------------------------ */
if (is_post()) {
    csrf_check();
    $action = post('action');
    $id = int_post('id');

    if ($action === 'delete') {
        require_cap('delete');
        $athlete = db_one('SELECT * FROM athletes WHERE id = ?', [$id]);
        if ($athlete) {
            db_delete('athletes', 'id = ?', [$id]);
            delete_upload($athlete['photo']);
            flash_success('ورزشکار «' . full_name($athlete) . '» و همه سوابق مرتبط حذف شد.');
        }
        redirect(url('athletes'));
    }

    if ($action === 'toggle_status') {
        $athlete = db_one('SELECT * FROM athletes WHERE id = ?', [$id]);
        if ($athlete) {
            $newStatus = $athlete['status'] === 'active' ? 'inactive' : 'active';
            db_update('athletes', ['status' => $newStatus], 'id = ?', [$id]);
            flash_success('وضعیت ورزشکار به‌روزرسانی شد.');
        }
        redirect(url('athletes', array_filter(['q' => get('q'), 'status' => get('status'), 'sport' => get('sport')])));
    }
}

/* ------------------------------ فیلترها ------------------------------ */
$q = trim((string) get('q'));
$status = (string) get('status');
$sportId = int_get('sport');
$view = (string) get('view');

$where = ['1 = 1'];
$params = [];

if ($q !== '') {
    $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.phone LIKE ? OR a.national_id LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, ['active', 'inactive', 'trial', 'suspended'], true)) {
    $where[] = 'a.status = ?';
    $params[] = $status;
}
if ($sportId > 0) {
    $where[] = 'EXISTS (SELECT 1 FROM athlete_sports x WHERE x.athlete_id = a.id AND x.sport_id = ?)';
    $params[] = $sportId;
}
if ($scope !== null) {
    $where[] = 'EXISTS (SELECT 1 FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.athlete_id = a.id AND c.coach_id = ?)';
    $params[] = $scope;
}

$whereSql = implode(' AND ', $where);

/* ------------------------------ خروجی CSV ------------------------------ */
if ($view === 'export') {
    $rows = db_all('SELECT a.* FROM athletes a WHERE ' . $whereSql . ' ORDER BY a.id DESC', $params);
    $out = [];
    foreach ($rows as $a) {
        $sports = db_all('SELECT s.name FROM athlete_sports x INNER JOIN sports s ON s.id = x.sport_id WHERE x.athlete_id = ?', [$a['id']]);
        $out[] = [
            full_name($a),
            $a['national_id'],
            $a['gender'] === 'female' ? 'زن' : 'مرد',
            $a['birth_date'] ? jdate($a['birth_date'], false, false) : '',
            $a['phone'],
            $a['guardian_name'],
            $a['guardian_phone'],
            implode('، ', array_column($sports, 'name')),
            ['active' => 'فعال', 'inactive' => 'غیرفعال', 'trial' => 'آزمایشی', 'suspended' => 'تعلیق'][$a['status']] ?? $a['status'],
            $a['join_date'] ? jdate($a['join_date'], false, false) : '',
        ];
    }
    csv_download('athletes-' . date('Ymd'), ['نام و نام خانوادگی', 'کد ملی', 'جنسیت', 'تاریخ تولد', 'تلفن', 'نام ولی', 'تلفن ولی', 'رشته‌ها', 'وضعیت', 'تاریخ عضویت'], $out);
}

$total = (int) db_val('SELECT COUNT(*) FROM athletes a WHERE ' . $whereSql, $params);
$pg = paginate($total, 15);
$athletes = db_all('SELECT a.* FROM athletes a WHERE ' . $whereSql . ' ORDER BY a.id DESC LIMIT ' . $pg['per_page'] . ' OFFSET ' . $pg['offset'], $params);

$sportsList = db_all('SELECT * FROM sports ORDER BY name');
$sportsByAthlete = [];
if ($athletes) {
    $ids = array_column($athletes, 'id');
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (db_all('SELECT x.athlete_id, s.name, s.color FROM athlete_sports x INNER JOIN sports s ON s.id = x.sport_id WHERE x.athlete_id IN (' . $in . ')', $ids) as $row) {
        $sportsByAthlete[(int) $row['athlete_id']][] = $row;
    }
}

$filterQuery = array_filter(['q' => $q, 'status' => $status, 'sport' => $sportId ?: null]);
$pageActions = '<a class="btn btn-outline btn-sm" href="' . e(url('athletes', array_merge($filterQuery, ['view' => 'export']))) . '">' . icon('download') . ' خروجی اکسل</a>'
    . '<a class="btn btn-primary btn-sm" href="' . e(url('athlete_new')) . '">' . icon('plus') . ' ورزشکار جدید</a>';
?>

<div class="card">
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="athletes">
        <div class="field search-field">
            <span class="field-label">جست‌وجو</span>
            <span class="input-wrap">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام، تلفن یا کد ملی...">
            </span>
        </div>
        <div class="field">
            <span class="field-label">رشته ورزشی</span>
            <select name="sport" data-auto-submit>
                <option value="">همه رشته‌ها</option>
                <?php foreach ($sportsList as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= selected($sportId, $s['id']) ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <span class="field-label">وضعیت</span>
            <select name="status" data-auto-submit>
                <option value="">همه وضعیت‌ها</option>
                <?php foreach (['active' => 'فعال', 'inactive' => 'غیرفعال', 'trial' => 'آزمایشی', 'suspended' => 'تعلیق'] as $key => $label): ?>
                    <option value="<?= e($key) ?>"<?= selected($status, $key) ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال فیلتر</button>
        <?php if ($filterQuery): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('athletes')) ?>">حذف فیلترها</a>
        <?php endif; ?>
    </form>

    <?php if (!$athletes): ?>
        <div class="empty-state">
            <?= icon('athletes', 'icon-xl') ?>
            <h2><?= $filterQuery ? 'ورزشکاری با این مشخصات پیدا نشد' : 'هنوز ورزشکاری ثبت نشده است' ?></h2>
            <p><?= $filterQuery ? 'فیلترها را تغییر دهید یا عبارت دیگری جست‌وجو کنید.' : 'با ثبت اولین ورزشکار، پرونده او، رشته‌های ورزشی و سوابق حضور و پیشرفت را مدیریت کنید.' ?></p>
            <a class="btn btn-primary" href="<?= e(url('athlete_new')) ?>"><?= icon('plus') ?> ثبت ورزشکار جدید</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>ورزشکار</th>
                    <th>رشته‌های ورزشی</th>
                    <th class="hide-sm">تلفن</th>
                    <th class="hide-sm">تاریخ عضویت</th>
                    <th>وضعیت</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($athletes as $a): ?>
                    <tr>
                        <td>
                            <div class="cell-person">
                                <?= avatar($a) ?>
                                <span>
                                    <a class="name" href="<?= e(url('athlete_view', ['id' => $a['id']])) ?>"><?= e(full_name($a)) ?></a>
                                    <span class="sub">
                                        <?= $a['birth_date'] ? e(age_from_birth($a['birth_date'])) : 'سن ثبت نشده' ?>
                                        <?= $a['national_id'] ? ' · ' . e(fa_digits($a['national_id'])) : '' ?>
                                    </span>
                                </span>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($sportsByAthlete[(int) $a['id']])): ?>
                                <div class="chips">
                                    <?php foreach ($sportsByAthlete[(int) $a['id']] as $sp): ?>
                                        <span class="chip"><span class="dot" style="background:<?= e($sp['color']) ?>"></span><?= e($sp['name']) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <span class="muted small">بدون رشته</span>
                            <?php endif; ?>
                        </td>
                        <td class="num hide-sm"><?= e(fa_digits($a['phone'] ?: '—')) ?></td>
                        <td class="hide-sm"><?= e(jdate_long($a['join_date'] ?: $a['created_at'])) ?></td>
                        <td><?= athlete_status_badge($a['status']) ?></td>
                        <td>
                            <div class="actions">
                                <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $a['id']])) ?>" title="پرونده ورزشکار"><?= icon('eye') ?></a>
                                <?php if (has_cap('edit')): ?>
                                    <a class="btn-icon" href="<?= e(url('athlete_edit', ['id' => $a['id']])) ?>" title="ویرایش"><?= icon('edit') ?></a>
                                <?php endif; ?>
                                <?php if (has_cap('delete')): ?>
                                    <form method="post" class="no-print" data-confirm="آیا از حذف «<?= e(full_name($a)) ?>» و تمام سوابق او مطمئن هستید؟">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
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
            <?= pager($pg, 'athletes', $filterQuery) ?>
        </div>
    <?php endif; ?>
</div>
