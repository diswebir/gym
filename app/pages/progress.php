<?php
/**
 * روند پیشرفت ورزشکاران
 */
require_login();
$scope = coach_scope();

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'create') {
        require_cap('progress');
        $athleteId = int_post('athlete_id');
        $athlete = db_one('SELECT * FROM athletes WHERE id = ?', [$athleteId]);
        $pdate = parse_date_input(post('pdate'));
        if (!$athlete) {
            flash_error('ورزشکار را انتخاب کنید.');
            redirect(url('progress'));
        }
        if ($scope !== null && !can_access_athlete($athleteId)) {
            deny('این ورزشکار در کلاس‌های شما نیست.');
        }
        if ($pdate === false || $pdate === null) {
            $pdate = today_iso();
        }
        $weight = num_or_null(post('weight'));
        db_insert('progress', [
            'athlete_id' => $athleteId,
            'sport_id' => int_post('sport_id') ?: null,
            'class_id' => int_post('class_id') ?: null,
            'coach_id' => $scope ?: (int_post('coach_id') ?: null),
            'pdate' => $pdate,
            'weight' => $weight,
            'body_fat' => num_or_null(post('body_fat')),
            'height' => num_or_null(post('height')),
            'endurance' => post('endurance') !== '' ? max(0, min(100, int_post('endurance'))) : null,
            'strength' => post('strength') !== '' ? max(0, min(100, int_post('strength'))) : null,
            'flexibility' => post('flexibility') !== '' ? max(0, min(100, int_post('flexibility'))) : null,
            'score' => post('score') !== '' ? max(0, min(100, int_post('score'))) : null,
            'notes' => trim((string) post('notes')) ?: null,
            'created_at' => now_iso(),
        ]);
        if ($weight !== null) {
            db_update('athletes', ['weight' => $weight], 'id = ?', [$athleteId]);
        }
        flash_success('رکورد پیشرفت برای ' . full_name($athlete) . ' ثبت شد.');
        redirect(url('progress', ['athlete_id' => $athleteId]));
    }

    if ($action === 'delete') {
        require_cap('delete');
        db_delete('progress', 'id = ?', [int_post('id')]);
        flash_success('رکورد پیشرفت حذف شد.');
        redirect(url('progress', array_filter(['athlete_id' => int_get('athlete_id') ?: null])));
    }
}

$athleteFilter = int_get('athlete_id');
$sportFilter = int_get('sport');
$classFilter = int_get('class');
$fromInput = trim((string) get('from'));
$toInput = trim((string) get('to'));
$from = parse_date_input($fromInput) ?: null;
$to = parse_date_input($toInput) ?: null;

$where = ['1 = 1'];
$params = [];
if ($athleteFilter > 0) {
    $where[] = 'p.athlete_id = ?';
    $params[] = $athleteFilter;
}
if ($sportFilter > 0) {
    $where[] = 'p.sport_id = ?';
    $params[] = $sportFilter;
}
if ($classFilter > 0) {
    $where[] = 'p.class_id = ?';
    $params[] = $classFilter;
}
if ($from) {
    $where[] = 'p.pdate >= ?';
    $params[] = $from;
}
if ($to) {
    $where[] = 'p.pdate <= ?';
    $params[] = $to;
}
if ($scope !== null) {
    $where[] = 'EXISTS (SELECT 1 FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.athlete_id = p.athlete_id AND c.coach_id = ?)';
    $params[] = $scope;
}
$whereSql = implode(' AND ', $where);

if ((string) get('view') === 'export') {
    $rows = db_all(
        'SELECT p.*, a.first_name, a.last_name, s.name AS sport_name, c.name AS class_name
         FROM progress p INNER JOIN athletes a ON a.id = p.athlete_id
         LEFT JOIN sports s ON s.id = p.sport_id LEFT JOIN classes c ON c.id = p.class_id
         WHERE ' . $whereSql . ' ORDER BY p.pdate DESC',
        $params
    );
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            full_name($row),
            jdate($row['pdate'], false, false),
            $row['sport_name'],
            $row['class_name'],
            $row['weight'],
            $row['height'],
            $row['body_fat'],
            $row['endurance'],
            $row['strength'],
            $row['flexibility'],
            $row['score'],
            $row['notes'],
        ];
    }
    csv_download('progress-' . date('Ymd'), ['ورزشکار', 'تاریخ', 'رشته', 'کلاس', 'وزن', 'قد', 'چربی', 'استقامت', 'قدرت', 'انعطاف', 'امتیاز', 'یادداشت'], $out);
}

$total = (int) db_val('SELECT COUNT(*) FROM progress p WHERE ' . $whereSql, $params);
$pg = paginate($total, 15);
$rows = db_all(
    'SELECT p.*, a.first_name, a.last_name, a.photo, s.name AS sport_name, c.name AS class_name,
            co.first_name AS coach_first, co.last_name AS coach_last
     FROM progress p INNER JOIN athletes a ON a.id = p.athlete_id
     LEFT JOIN sports s ON s.id = p.sport_id LEFT JOIN classes c ON c.id = p.class_id
     LEFT JOIN coaches co ON co.id = p.coach_id
     WHERE ' . $whereSql . ' ORDER BY p.pdate DESC, p.id DESC LIMIT ' . $pg['per_page'] . ' OFFSET ' . $pg['offset'],
    $params
);

$series = [];
$weightSeries = [];
if ($athleteFilter > 0) {
    $athleteRows = db_all('SELECT * FROM progress WHERE athlete_id = ? ORDER BY pdate ASC, id ASC', [$athleteFilter]);
    foreach ($athleteRows as $row) {
        $label = jdate($row['pdate'], false, false);
        if ($row['score'] !== null) {
            $series[] = ['label' => $label, 'value' => (int) $row['score']];
        }
        if ($row['weight'] !== null) {
            $weightSeries[] = ['label' => $label, 'value' => (float) $row['weight']];
        }
    }
}

$athletesList = db_all(
    'SELECT * FROM athletes WHERE status IN (\'active\',\'trial\')' .
    ($scope !== null ? ' AND EXISTS (SELECT 1 FROM enrollments e INNER JOIN classes c ON c.id = e.class_id WHERE e.athlete_id = athletes.id AND c.coach_id = ' . (int) $scope . ')' : '') .
    ' ORDER BY last_name'
);
$sportsList = db_all('SELECT * FROM sports ORDER BY name');
$classesList = db_all('SELECT * FROM classes WHERE active = 1' . ($scope !== null ? ' AND coach_id = ' . (int) $scope : '') . ' ORDER BY name');
$selectedAthlete = $athleteFilter > 0 ? db_one('SELECT * FROM athletes WHERE id = ?', [$athleteFilter]) : null;
$filterQuery = array_filter(['athlete_id' => $athleteFilter ?: null, 'sport' => $sportFilter ?: null, 'class' => $classFilter ?: null, 'from' => $fromInput, 'to' => $toInput]);

$pageActions = '<a class="btn btn-outline btn-sm" href="' . e(url('progress', array_merge($filterQuery, ['view' => 'export']))) . '">' . icon('download') . ' خروجی اکسل</a>';
$pageSubtitle = 'ثبت اندازه‌ها، امتیاز آمادگی و مشاهده نمودار رشد هر ورزشکار';
?>

<?php if ($selectedAthlete): ?>
    <div class="grid grid-2 mb-2">
        <div class="card">
            <div class="card-head">
                <h2><?= icon('target') ?> امتیاز آمادگی — <?= e(full_name($selectedAthlete)) ?></h2>
                <div class="spacer"></div>
                <a class="btn btn-outline btn-sm" href="<?= e(url('athlete_view', ['id' => $selectedAthlete['id'], 'tab' => 'progress'])) ?>">پرونده کامل</a>
            </div>
            <div class="card-body">
                <?= chart_line($series, ['color' => '#7c3aed']) ?>
            </div>
        </div>
        <div class="card">
            <div class="card-head">
                <h2><?= icon('scale') ?> وزن (کیلوگرم)</h2>
            </div>
            <div class="card-body">
                <?= chart_line($weightSeries, ['color' => '#0fa968', 'zero_min' => false]) ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-sidebar">
    <div class="card">
        <form class="filter-bar" method="get" action="index.php">
            <input type="hidden" name="page" value="progress">
            <div class="field">
                <span class="field-label">ورزشکار</span>
                <select name="athlete_id" data-auto-submit>
                    <option value="">همه ورزشکاران</option>
                    <?php foreach ($athletesList as $a): ?>
                        <option value="<?= (int) $a['id'] ?>"<?= selected($athleteFilter, $a['id']) ?>><?= e(full_name($a)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <span class="field-label">رشته</span>
                <select name="sport" data-auto-submit>
                    <option value="">همه</option>
                    <?php foreach ($sportsList as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= selected($sportFilter, $s['id']) ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <span class="field-label">کلاس</span>
                <select name="class" data-auto-submit>
                    <option value="">همه</option>
                    <?php foreach ($classesList as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= selected($classFilter, $c['id']) ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="max-width:130px">
                <span class="field-label">از تاریخ</span>
                <input type="text" name="from" data-jalali value="<?= e($fromInput) ?>" placeholder="۱۴۰۴/۰۱/۰۱">
            </div>
            <div class="field" style="max-width:130px">
                <span class="field-label">تا تاریخ</span>
                <input type="text" name="to" data-jalali value="<?= e($toInput) ?>" placeholder="۱۴۰۴/۱۲/۲۹">
            </div>
            <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال</button>
            <?php if ($filterQuery): ?>
                <a class="btn btn-outline btn-sm" href="<?= e(url('progress')) ?>">حذف فیلترها</a>
            <?php endif; ?>
        </form>

        <?php if (!$rows): ?>
            <div class="empty-state">
                <?= icon('progress', 'icon-xl') ?>
                <h3>رکوردی یافت نشد</h3>
                <p>با ثبت اولین رکورد پیشرفت (وزن، امتیاز آمادگی، یادداشت مربی) نمودار رشد ورزشکار ساخته می‌شود.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>ورزشکار</th>
                        <th>تاریخ</th>
                        <th class="hide-sm">وزن</th>
                        <th class="hide-sm">چربی</th>
                        <th>امتیاز</th>
                        <th class="hide-sm">مربی</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $p): ?>
                        <tr>
                            <td>
                                <div class="cell-person">
                                    <?= avatar($p, 'sm') ?>
                                    <span>
                                        <a class="name" href="<?= e(url('athlete_view', ['id' => $p['athlete_id'], 'tab' => 'progress'])) ?>"><?= e(full_name($p)) ?></a>
                                        <span class="sub"><?= e($p['sport_name'] ?: ($p['class_name'] ?: '—')) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td class="small"><?= e(jdate_long($p['pdate'])) ?></td>
                            <td class="num hide-sm"><?= $p['weight'] !== null ? fa_num($p['weight'], 1) : '—' ?></td>
                            <td class="num hide-sm"><?= $p['body_fat'] !== null ? fa_num($p['body_fat'], 1) . '٪' : '—' ?></td>
                            <td>
                                <?php if ($p['score'] !== null): ?>
                                    <div class="progress-row" style="min-width:90px">
                                        <div class="between"><span><?= fa_num($p['score']) ?></span><span>۱۰۰</span></div>
                                        <div class="progress-bar"><span style="width:<?= (int) $p['score'] ?>%"></span></div>
                                    </div>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="hide-sm small"><?= e(trim(($p['coach_first'] ?? '') . ' ' . ($p['coach_last'] ?? '')) ?: '—') ?></td>
                            <td class="actions">
                                <?php if (has_cap('delete')): ?>
                                    <form method="post" data-confirm="این رکورد حذف شود؟">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <input type="hidden" name="athlete_id" value="<?= (int) $p['athlete_id'] ?>">
                                        <button class="btn-icon danger" type="submit" title="حذف"><?= icon('trash') ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <?= pager($pg, 'progress', $filterQuery) ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (has_cap('progress')): ?>
        <div class="card">
            <div class="card-head">
                <h2><?= icon('plus') ?> ثبت رکورد پیشرفت</h2>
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
                                    <option value="<?= (int) $a['id'] ?>"<?= selected($athleteFilter, $a['id']) ?>><?= e(full_name($a)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <div class="form-grid">
                            <label class="field">
                                <span class="field-label">تاریخ (شمسی)</span>
                                <input type="text" name="pdate" data-jalali value="<?= e(jdate_input(today_iso())) ?>" required>
                            </label>
                            <label class="field">
                                <span class="field-label">امتیاز آمادگی</span>
                                <input type="number" name="score" min="0" max="100" placeholder="۰-۱۰۰">
                            </label>
                            <label class="field">
                                <span class="field-label">وزن (kg)</span>
                                <input type="text" name="weight" inputmode="decimal">
                            </label>
                            <label class="field">
                                <span class="field-label">چربی (٪)</span>
                                <input type="text" name="body_fat" inputmode="decimal">
                            </label>
                            <label class="field">
                                <span class="field-label">استقامت</span>
                                <input type="number" name="endurance" min="0" max="100">
                            </label>
                            <label class="field">
                                <span class="field-label">قدرت</span>
                                <input type="number" name="strength" min="0" max="100">
                            </label>
                        </div>
                        <label class="field">
                            <span class="field-label">رشته / کلاس</span>
                            <div class="form-grid">
                                <select name="sport_id">
                                    <option value="">رشته...</option>
                                    <?php foreach ($sportsList as $s): ?>
                                        <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <select name="class_id">
                                    <option value="">کلاس...</option>
                                    <?php foreach ($classesList as $c): ?>
                                        <option value="<?= (int) $c['id'] ?>"><?= e($c['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </label>
                        <label class="field">
                            <span class="field-label">یادداشت</span>
                            <textarea name="notes" rows="2" placeholder="نتیجه تمرین، اصلاح تکنیک، توصیه‌ها..."></textarea>
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> ذخیره رکورد</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>
