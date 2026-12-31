<?php
/**
 * فهرست کلاس‌ها
 */
require_login();
$scope = coach_scope();

if (is_post()) {
    csrf_check();
    $id = int_post('id');
    if (post('action') === 'delete') {
        require_cap('delete');
        $class = db_one('SELECT * FROM classes WHERE id = ?', [$id]);
        if ($class) {
            db_delete('enrollments', 'class_id = ?', [$id]);
            db_delete('attendance', 'class_id = ?', [$id]);
            db_update('progress', ['class_id' => null], 'class_id = ?', [$id]);
            db_delete('classes', 'id = ?', [$id]);
            flash_success('کلاس «' . $class['name'] . '» و ثبت‌نام‌های آن حذف شد.');
        }
        redirect(url('classes'));
    }
    if (post('action') === 'toggle') {
        require_cap('edit');
        $class = db_one('SELECT * FROM classes WHERE id = ?', [$id]);
        if ($class && can_access_class($id)) {
            db_update('classes', ['active' => (int) !$class['active']], 'id = ?', [$id]);
            flash_success('وضعیت کلاس تغییر کرد.');
        }
        redirect(url('classes'));
    }
}

$q = trim((string) get('q'));
$sportId = int_get('sport');
$coachId = int_get('coach');
$statusFilter = (string) get('status');

$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(c.name LIKE ? OR c.room LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like);
}
if ($sportId > 0) {
    $where[] = 'c.sport_id = ?';
    $params[] = $sportId;
}
if ($coachId > 0) {
    $where[] = 'c.coach_id = ?';
    $params[] = $coachId;
}
if ($statusFilter === 'active') {
    $where[] = 'c.active = 1';
} elseif ($statusFilter === 'inactive') {
    $where[] = 'c.active = 0';
}
if ($scope !== null) {
    $where[] = 'c.coach_id = ?';
    $params[] = $scope;
}
$whereSql = implode(' AND ', $where);

$total = (int) db_val('SELECT COUNT(*) FROM classes c WHERE ' . $whereSql, $params);
$pg = paginate($total, 12);
$classes = db_all(
    'SELECT c.*, s.name AS sport_name, s.color AS sport_color, co.first_name, co.last_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = ?) AS enrolled
     FROM classes c
     LEFT JOIN sports s ON s.id = c.sport_id
     LEFT JOIN coaches co ON co.id = c.coach_id
     WHERE ' . $whereSql . ' ORDER BY c.active DESC, c.name LIMIT ' . $pg['per_page'] . ' OFFSET ' . $pg['offset'],
    array_merge(['active'], $params)
);

$sportsList = db_all('SELECT * FROM sports ORDER BY name');
$coachesList = db_all('SELECT * FROM coaches ORDER BY last_name');
$filterQuery = array_filter(['q' => $q, 'sport' => $sportId ?: null, 'coach' => $coachId ?: null, 'status' => $statusFilter]);

$pageActions = has_cap('edit')
    ? '<a class="btn btn-primary btn-sm" href="' . e(url('class_new')) . '">' . icon('plus') . ' کلاس جدید</a>'
    : '';
$pageSubtitle = 'کلاس‌ها، برنامه هفتگی و ظرفیت هر کلاس را مدیریت کنید.';
?>

<div class="card">
    <form class="filter-bar" method="get" action="index.php">
        <input type="hidden" name="page" value="classes">
        <div class="field search-field">
            <span class="field-label">جست‌وجو</span>
            <span class="input-wrap">
                <?= icon('search') ?>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام کلاس یا سالن...">
            </span>
        </div>
        <div class="field">
            <span class="field-label">رشته</span>
            <select name="sport" data-auto-submit>
                <option value="">همه رشته‌ها</option>
                <?php foreach ($sportsList as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= selected($sportId, $s['id']) ?>><?= e($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($scope === null): ?>
            <div class="field">
                <span class="field-label">مربی</span>
                <select name="coach" data-auto-submit>
                    <option value="">همه مربیان</option>
                    <?php foreach ($coachesList as $co): ?>
                        <option value="<?= (int) $co['id'] ?>"<?= selected($coachId, $co['id']) ?>><?= e(full_name($co)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="field">
            <span class="field-label">وضعیت</span>
            <select name="status" data-auto-submit>
                <option value="">همه</option>
                <option value="active"<?= selected($statusFilter, 'active') ?>>فعال</option>
                <option value="inactive"<?= selected($statusFilter, 'inactive') ?>>غیرفعال</option>
            </select>
        </div>
        <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال</button>
        <?php if ($filterQuery): ?>
            <a class="btn btn-outline btn-sm" href="<?= e(url('classes')) ?>">حذف فیلترها</a>
        <?php endif; ?>
    </form>

    <?php if (!$classes): ?>
        <div class="empty-state">
            <?= icon('classes', 'icon-xl') ?>
            <h3>کلاسی یافت نشد</h3>
            <p>کلاس‌ها را با تعیین رشته، مربی، روزهای برگزاری و ظرفیت ایجاد کنید.</p>
            <?php if (has_cap('edit')): ?>
                <a class="btn btn-primary" href="<?= e(url('class_new')) ?>"><?= icon('plus') ?> ساخت کلاس</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>کلاس</th>
                    <th>مربی</th>
                    <th class="hide-sm">برنامه</th>
                    <th>ظرفیت</th>
                    <th>شهریه (<?= e(setting('currency', 'تومان')) ?>)</th>
                    <th>وضعیت</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($classes as $c): ?>
                    <?php
                    $capacity = max(1, (int) $c['capacity']);
                    $fillPercent = min(100, ((int) $c['enrolled'] / $capacity) * 100);
                    $full = (int) $c['enrolled'] >= (int) $c['capacity'];
                    ?>
                    <tr>
                        <td>
                            <strong><a href="<?= e(url('class_view', ['id' => $c['id']])) ?>"><?= e($c['name']) ?></a></strong>
                            <span class="sub small muted" style="display:block">
                                <?php if ($c['sport_name']): ?>
                                    <span class="tag-dot" style="background:<?= e($c['sport_color'] ?: '#0fa968') ?>"></span><?= e($c['sport_name']) ?>
                                <?php endif; ?>
                                <?= $c['room'] ? ' · ' . e($c['room']) : '' ?>
                                <?= $c['level'] ? ' · ' . e($c['level']) : '' ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($c['first_name']): ?>
                                <a href="<?= e(url('coach_view', ['id' => $c['coach_id']])) ?>"><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></a>
                            <?php else: ?>
                                <span class="muted small">تعیین نشده</span>
                            <?php endif; ?>
                        </td>
                        <td class="hide-sm">
                            <span class="small"><?= e(format_days($c['days'])) ?></span><br>
                            <span class="small muted"><?= e(time_range($c['start_time'], $c['end_time'])) ?></span>
                        </td>
                        <td style="min-width:120px">
                            <div class="progress-row">
                                <div class="between">
                                    <span><?= fa_num($c['enrolled']) ?>/<?= fa_num($c['capacity']) ?></span>
                                    <?= $full ? badge('تکمیل', 'warning') : '<span>' . fa_num($fillPercent) . '٪</span>' ?>
                                </div>
                                <div class="progress-bar"><span style="width:<?= (int) $fillPercent ?>%<?= $full ? ';background:linear-gradient(90deg,#f59e0b,#fbbf24)' : '' ?>"></span></div>
                            </div>
                        </td>
                        <td class="num"><?= money($c['fee'], false) ?></td>
                        <td><?= (int) $c['active'] === 1 ? badge('فعال', 'success') : badge('غیرفعال', 'muted') ?></td>
                        <td>
                            <div class="actions">
                                <a class="btn-icon" href="<?= e(url('class_view', ['id' => $c['id']])) ?>" title="جزئیات و لیست"><?= icon('eye') ?></a>
                                <?php if (has_cap('edit')): ?>
                                    <a class="btn-icon" href="<?= e(url('class_edit', ['id' => $c['id']])) ?>" title="ویرایش"><?= icon('edit') ?></a>
                                <?php endif; ?>
                                <?php if (has_cap('delete')): ?>
                                    <form method="post" data-confirm="کلاس «<?= e($c['name']) ?>» و ثبت‌نام‌های آن حذف شود؟">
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
        <div class="card-foot">
            <?= pager($pg, 'classes', $filterQuery) ?>
        </div>
    <?php endif; ?>
</div>
