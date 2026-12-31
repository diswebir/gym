<?php
/** روند پیشرفت ورزشکاران و اهداف */
require_perm('view_progress');

$scope = athlete_scope_id();
$tab = (string) get('tab', 'logs');
if (!in_array($tab, ['logs','chart','goals'], true)) $tab = 'logs';
$action = (string) (get('action') !== '' ? get('action') : post('action'));
$canManage = has_perm('manage_progress');
$athletes = $scope ? fetch_all('SELECT id, full_name, phone FROM {prefix}athletes WHERE id = ?', [$scope]) : athletes_list();

/* ------------------------------ عملیات POST ------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $athleteId = $scope ?: post_int('athlete_id');
    $redirectTab = $tab;

    if ($action === 'delete_log' && $canManage) {
        $id = post_int('id');
        db_delete('progress_logs', 'id = :id' . ($scope ? ' AND athlete_id = :sid' : ''),
            $scope ? [':id' => $id, ':sid' => $scope] : [':id' => $id]);
        log_action('delete', 'progress_logs', $id, '');
        flash('سابقه پیشرفت حذف شد.');
        redirect(url('progress', ['tab' => 'logs', 'athlete_id' => $scope ?: 0]));
    }

    if (($action === 'create_log' || $action === 'edit_log') && $canManage) {
        $id = post_int('id');
        $numOrNull = function ($key, $min, $max) {
            $v = trim((string) post($key));
            if ($v === '') return null;
            if (!is_numeric($v)) return -1;
            $f = (float) $v;
            return ($f < $min || $f > $max) ? -1 : $f;
        };
        $data = [
            'athlete_id'      => $athleteId,
            'discipline_id'   => post_int('discipline_id') ?: null,
            'class_id'        => post_int('class_id') ?: null,
            'coach_id'        => post_int('coach_id') ?: null,
            'log_date'        => clean(post('log_date')) ?: today(),
            'weight_kg'       => $numOrNull('weight_kg', 20, 300),
            'body_fat_pct'    => $numOrNull('body_fat_pct', 2, 70),
            'strength_score'  => $numOrNull('strength_score', 0, 100),
            'endurance_score' => $numOrNull('endurance_score', 0, 100),
            'technique_score' => $numOrNull('technique_score', 0, 100),
            'rating'          => $numOrNull('rating', 1, 5),
            'title'           => clean(post('title')),
            'notes'           => clean(post('notes')),
        ];
        $errors = [];
        if (!$data['athlete_id']) $errors[] = 'ورزشکار را انتخاب کنید.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['log_date'])) $errors[] = 'تاریخ معتبر نیست.';
        foreach (['weight_kg','body_fat_pct','strength_score','endurance_score','technique_score','rating'] as $f) {
            if ($data[$f] === -1) { $errors[] = 'مقدار وارد شده برای «' . $f . '» خارج از محدوده مجاز است.'; $data[$f] = null; }
        }
        if (!$errors) {
            if ($id) {
                db_update('progress_logs', $data, 'id = :id' . ($scope ? ' AND athlete_id = :sid' : ''),
                    $scope ? [':id' => $id, ':sid' => $scope] : [':id' => $id]);
            } else {
                $data['created_by'] = current_user()['id'] ?? null;
                $id = db_insert('progress_logs', $data);
            }
            log_action($action === 'edit_log' ? 'update' : 'create', 'progress_logs', (int) $id, '');
            flash('گزارش پیشرفت ذخیره شد.');
            redirect(url('progress', ['tab' => 'logs', 'athlete_id' => $scope ?: $data['athlete_id']]));
        }
        flash(implode(' ', $errors), 'danger');
        set_old(array_merge($data, ['athlete_id' => $athleteId]));
        redirect(url('progress', ['tab' => 'logs', 'action' => $action, 'id' => $id,
            'athlete_id' => $scope ?: $athleteId]));
    }

    if ($action === 'delete_goal' && has_perm('manage_goals')) {
        $id = post_int('id');
        db_delete('goals', 'id = :id' . ($scope ? ' AND athlete_id = :sid' : ''),
            $scope ? [':id' => $id, ':sid' => $scope] : [':id' => $id]);
        log_action('delete', 'goals', $id, '');
        flash('هدف حذف شد.');
        redirect(url('progress', ['tab' => 'goals', 'athlete_id' => $scope ?: 0]));
    }

    if (($action === 'create_goal' || $action === 'edit_goal') && has_perm('manage_goals')) {
        $id = post_int('id');
        $data = [
            'athlete_id'    => $athleteId,
            'title'         => clean(post('title')),
            'target_value'  => clean(post('target_value')) !== '' ? (float) post('target_value') : null,
            'current_value' => (float) post('current_value', 0),
            'unit'          => clean(post('unit')),
            'deadline'      => clean(post('deadline')) ?: null,
            'status'        => in_array(post('status'), ['in_progress','achieved','cancelled'], true) ? post('status') : 'in_progress',
        ];
        if (!$data['athlete_id'] || $data['title'] === '') {
            flash('ورزشکار و عنوان هدف الزامی است.', 'danger');
        } elseif ($id) {
            db_update('goals', $data, 'id = :id' . ($scope ? ' AND athlete_id = :sid' : ''),
                $scope ? [':id' => $id, ':sid' => $scope] : [':id' => $id]);
            log_action('update', 'goals', $id, $data['title']);
            flash('هدف به‌روزرسانی شد.');
        } else {
            $newId = db_insert('goals', $data);
            log_action('create', 'goals', $newId, $data['title']);
            flash('هدف جدید ثبت شد.');
        }
        redirect(url('progress', ['tab' => 'goals', 'athlete_id' => $scope ?: $data['athlete_id']]));
    }

    flash('عملیات مجاز نیست.', 'danger');
    redirect(url('progress'));
}

/* -------------------------------------------------------------------------- */
$filterAthlete = $scope ?: get_int('athlete_id');
$filterDisc = get_int('discipline_id');
$filterFrom = clean((string) get('from'));
$filterTo = clean((string) get('to'));

$tabs = ['logs' => 'سوابق پیشرفت', 'chart' => 'نمودار و مقایسه', 'goals' => 'اهداف'];
layout_header('روند پیشرفت', 'progress');
page_heading('روند پیشرفت ورزشکاران',
    $scope ? 'مشاهده و پیگیری روند پیشرفت شخصی شما' : 'ثبت اندازه‌گیری‌ها، نمودارها و اهداف ورزشکاران',
    ($canManage && $tab !== 'chart' && $action === '') ? '<a class="btn btn-primary" href="' . e(url('progress', ['tab' => $tab, 'action' => $tab === 'goals' ? 'create_goal' : 'create_log', 'athlete_id' => $filterAthlete])) . '">+ ' . ($tab === 'goals' ? 'هدف جدید' : 'ثبت پیشرفت') . '</a>' : '');
tabs_bar($tabs, $tab);

/* ------------------------------- فرم‌ها ----------------------------------- */
if ($tab === 'logs' && in_array($action, ['create_log','edit_log'], true)) {
    if (!$canManage) { flash('مجوز کافی ندارید.', 'danger'); redirect(url('progress')); }
    $row = $action === 'edit_log' ? fetch_one('SELECT * FROM {prefix}progress_logs WHERE id = ?' . ($scope ? ' AND athlete_id = :sid' : ''),
        $scope ? [':id' => get_int('id'), ':sid' => $scope] : [':id' => get_int('id')]) : null;
    $v = $_SESSION['old_input'] ?? ($row ?? ['log_date' => today(), 'athlete_id' => $filterAthlete ?: ($scope ?: post_int('athlete_id'))]);
    clear_old();
    ?>
    <div class="card"><div class="card-head"><h2><?= $row ? 'ویرایش سابقه پیشرفت' : 'ثبت گزارش پیشرفت جدید' ?></h2>
        <a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'logs'])) ?>">بازگشت</a></div>
    <div class="card-body"><form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="<?= $row ? 'edit_log' : 'create_log' ?>"><input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
        <?php if (!$scope): ?><div class="field"><label>ورزشکار <span class="req">*</span></label><select name="athlete_id" required><?= option_list($athletes, $v['athlete_id'] ?? '', 'full_name', 'id', 'انتخاب ورزشکار') ?></select></div><?php endif; ?>
        <div class="field"><label>تاریخ اندازه‌گیری <span class="req">*</span></label><input type="date" name="log_date" required value="<?= e($v['log_date'] ?? today()) ?>"></div>
        <div class="field"><label>رشته</label><select name="discipline_id"><?= option_list(disciplines_list(), $v['discipline_id'] ?? '', 'name', 'id', 'عمومی') ?></select></div>
        <div class="field"><label>کلاس</label><select name="class_id"><?= option_list(fetch_all('SELECT id, title FROM {prefix}classes ORDER BY title'), $v['class_id'] ?? '', 'title', 'id', 'بدون کلاس') ?></select></div>
        <div class="field"><label>مربی ارزیاب</label><select name="coach_id"><?= option_list(coaches_list(), $v['coach_id'] ?? '', 'full_name', 'id', 'انتخاب نشده') ?></select></div>
        <div class="field"><label>وزن (کیلوگرم)</label><input type="number" step="0.1" name="weight_kg" value="<?= e($v['weight_kg'] ?? '') ?>"></div>
        <div class="field"><label>درصد چربی بدن</label><input type="number" step="0.1" name="body_fat_pct" value="<?= e($v['body_fat_pct'] ?? '') ?>"></div>
        <div class="field"><label>امتیاز قدرت (۰–۱۰۰)</label><input type="number" min="0" max="100" name="strength_score" value="<?= e($v['strength_score'] ?? '') ?>"></div>
        <div class="field"><label>امتیاز استقامت (۰–۱۰۰)</label><input type="number" min="0" max="100" name="endurance_score" value="<?= e($v['endurance_score'] ?? '') ?>"></div>
        <div class="field"><label>امتیاز تکنیک (۰–۱۰۰)</label><input type="number" min="0" max="100" name="technique_score" value="<?= e($v['technique_score'] ?? '') ?>"></div>
        <div class="field"><label>ارزیابی کلی (۱–۵ ستاره)</label><select name="rating">
            <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>str_repeat('★', $x) . ' (' . $x . ')'], [1,2,3,4,5]), $v['rating'] ?? '', 'name', 'id', 'بدون ارزیابی') ?>
        </select></div>
        <div class="field full"><label>عنوان گزارش</label><input type="text" name="title" value="<?= e($v['title'] ?? '') ?>" placeholder="مثلاً: ارزیابی ماهانه"></div>
        <div class="field full"><label>توضیحات مربی / یادداشت</label><textarea name="notes"><?= e($v['notes'] ?? '') ?></textarea></div>
        <div class="field full"><div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('progress', ['tab' => 'logs'])) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit">ذخیره گزارش</button>
        </div></div>
    </form></div></div>
    <?php layout_footer(); exit;
}

if ($tab === 'goals' && in_array($action, ['create_goal','edit_goal'], true)) {
    if (!has_perm('manage_goals')) { flash('مجوز کافی ندارید.', 'danger'); redirect(url('progress')); }
    $row = $action === 'edit_goal' ? fetch_one('SELECT * FROM {prefix}goals WHERE id = ?' . ($scope ? ' AND athlete_id = :sid' : ''),
        $scope ? [':id' => get_int('id'), ':sid' => $scope] : [':id' => get_int('id')]) : null;
    $v = $row ?? ['athlete_id' => $scope ?: $filterAthlete, 'status' => 'in_progress'];
    ?>
    <div class="card"><div class="card-head"><h2><?= $row ? 'ویرایش هدف' : 'تعریف هدف جدید' ?></h2>
        <a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'goals'])) ?>">بازگشت</a></div>
    <div class="card-body"><form method="post" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="<?= $row ? 'edit_goal' : 'create_goal' ?>"><input type="hidden" name="id" value="<?= (int) ($row['id'] ?? 0) ?>">
        <?php if (!$scope): ?><div class="field"><label>ورزشکار <span class="req">*</span></label><select name="athlete_id" required><?= option_list($athletes, $v['athlete_id'] ?? '', 'full_name', 'id', 'انتخاب ورزشکار') ?></select></div><?php endif; ?>
        <div class="field"><label>عنوان هدف <span class="req">*</span></label><input type="text" name="title" required value="<?= e($v['title'] ?? '') ?>" placeholder="مثلاً: کاهش ۵ کیلوگرم"></div>
        <div class="field"><label>مقدار هدف</label><input type="number" step="0.01" name="target_value" value="<?= e($v['target_value'] ?? '') ?>"></div>
        <div class="field"><label>مقدار فعلی</label><input type="number" step="0.01" name="current_value" value="<?= e($v['current_value'] ?? 0) ?>"></div>
        <div class="field"><label>واحد</label><input type="text" name="unit" value="<?= e($v['unit'] ?? '') ?>" placeholder="کیلوگرم، امتیاز، جلسه…"></div>
        <div class="field"><label>مهلت رسیدن به هدف</label><input type="date" name="deadline" value="<?= e($v['deadline'] ?? '') ?>"></div>
        <div class="field"><label>وضعیت</label><select name="status">
            <?= option_list(array_map(fn($x) => ['id'=>$x,'name'=>STATUS_MAP[$x][0]], ['in_progress','achieved']), $v['status'] ?? 'in_progress', 'name', 'id') ?>
        </select></div>
        <div class="field full"><div class="form-actions">
            <a class="btn btn-secondary" href="<?= e(url('progress', ['tab' => 'goals'])) ?>">انصراف</a>
            <button class="btn btn-primary" type="submit">ذخیره هدف</button>
        </div></div>
    </form></div></div>
    <?php layout_footer(); exit;
}

/* ------------------------------ تب نمودار -------------------------------- */
if ($tab === 'chart') {
    $chartAthleteId = $scope ?: ($filterAthlete ?: (int) fetch_column('SELECT athlete_id FROM {prefix}progress_logs ORDER BY id DESC LIMIT 1')) ;
    $athleteInfo = $chartAthleteId ? fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$chartAthleteId]) : null;
    $logs = $chartAthleteId ? fetch_all('SELECT p.*, d.name AS discipline_name, co.full_name AS coach_name
        FROM {prefix}progress_logs p
        LEFT JOIN {prefix}disciplines d ON d.id = p.discipline_id
        LEFT JOIN {prefix}coaches co ON co.id = p.coach_id
        WHERE p.athlete_id = ? ORDER BY p.log_date ASC, p.id ASC', [$chartAthleteId]) : [];
    $labels = array_map(fn($r) => persian_date($r['log_date'], false, false), $logs);
    $scoreChart = svg_line_chart($labels, [
        ['name' => 'قدرت', 'color' => '#0d9488', 'data' => array_map(fn($r) => $r['strength_score'], $logs)],
        ['name' => 'استقامت', 'color' => '#2563eb', 'data' => array_map(fn($r) => $r['endurance_score'], $logs)],
        ['name' => 'تکنیک', 'color' => '#ea580c', 'data' => array_map(fn($r) => $r['technique_score'], $logs)],
    ], 0, 100);
    $bodyChart = svg_line_chart($labels, [
        ['name' => 'وزن (کیلوگرم)', 'color' => '#7c3aed', 'data' => array_map(fn($r) => $r['weight_kg'], $logs)],
        ['name' => 'چربی بدن (٪)', 'color' => '#16a34a', 'data' => array_map(fn($r) => $r['body_fat_pct'], $logs)],
    ]);
    $first = $logs[0] ?? null;
    $last = $logs ? end($logs) : null;
    ?>
    <?php if (!$scope): ?>
    <form class="filter-bar" method="get">
        <input type="hidden" name="page" value="progress"><input type="hidden" name="tab" value="chart">
        <div class="field"><label>ورزشکار</label><select name="athlete_id" onchange="this.form.submit()">
            <?= option_list($athletes, $chartAthleteId, 'full_name', 'id', 'انتخاب ورزشکار') ?>
        </select></div>
        <button class="btn btn-primary" type="submit">نمایش</button>
    </form>
    <?php endif; ?>

    <?php if (!$athleteInfo): empty_state('برای نمایش نمودار، ابتدا گزارشی ثبت کنید.'); else: ?>
    <div class="card"><div class="card-body"><div class="profile-head">
        <span class="profile-avatar"><?= e(mb_substr($athleteInfo['full_name'], 0, 1, 'UTF-8')) ?></span>
        <div style="flex:1"><h2><?= e($athleteInfo['full_name']) ?></h2>
            <div class="cell-sub"><?= e($athleteInfo['membership_type']) ?> · <?= persian_digits(count($logs)) ?> اندازه‌گیری ثبت‌شده</div></div>
        <a class="btn btn-sm btn-secondary" href="<?= e(url('athletes', ['action' => 'view', 'id' => $athleteInfo['id']])) ?>">پرونده کامل</a>
    </div></div></div>

    <?php if ($first && $last && count($logs) > 1):
        $diff = fn($k) => (float) ($last[$k] ?? 0) - (float) ($first[$k] ?? 0);
    ?>
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-icon teal"><?= nav_icon('progress') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(($diff('strength_score') >= 0 ? '+' : '') . round($diff('strength_score'), 1)) ?></div><div class="stat-label">تغییر امتیاز قدرت</div></div></div>
        <div class="stat-card"><span class="stat-icon blue"><?= nav_icon('progress') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(($diff('endurance_score') >= 0 ? '+' : '') . round($diff('endurance_score'), 1)) ?></div><div class="stat-label">تغییر امتیاز استقامت</div></div></div>
        <div class="stat-card"><span class="stat-icon orange"><?= nav_icon('progress') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(($diff('technique_score') >= 0 ? '+' : '') . round($diff('technique_score'), 1)) ?></div><div class="stat-label">تغییر امتیاز تکنیک</div></div></div>
        <div class="stat-card"><span class="stat-icon purple"><?= nav_icon('athletes') ?></span><div class="stat-info"><div class="stat-value"><?= persian_digits(($diff('weight_kg') >= 0 ? '+' : '') . round($diff('weight_kg'), 1)) ?> کگ</div><div class="stat-label">تغییر وزن</div></div></div>
    </div>
    <?php endif; ?>

    <div class="card"><div class="card-head"><h2>روند امتیازهای عملکردی</h2><small>قدرت، استقامت و تکنیک (۰ تا ۱۰۰)</small></div><div class="card-body"><?= $scoreChart ?></div></div>
    <div class="card"><div class="card-head"><h2>روند شاخص‌های بدنی</h2><small>وزن و درصد چربی</small></div><div class="card-body"><?= $bodyChart ?></div></div>

    <div class="card"><div class="card-head"><h2>تاریخچه اندازه‌گیری‌ها</h2></div><div class="card-body no-pad">
        <?php if (!$logs): empty_state('هنوز اندازه‌گیری‌ای ثبت نشده است.'); else: ?>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>تاریخ</th><th>عنوان</th><th>وزن</th><th>چربی</th><th>قدرت</th><th>استقامت</th><th>تکنیک</th><th>ارزیابی</th><th>توضیحات</th></tr></thead>
            <tbody>
            <?php foreach (array_reverse($logs) as $l): ?>
                <tr><td><?= e(persian_date($l['log_date'])) ?></td><td class="cell-main"><?= e($l['title'] ?: '—') ?></td>
                <td class="num"><?= e($l['weight_kg'] ?? '—') ?></td><td class="num"><?= e($l['body_fat_pct'] ?? '—') ?></td>
                <td class="num"><?= e($l['strength_score'] ?? '—') ?></td><td class="num"><?= e($l['endurance_score'] ?? '—') ?></td>
                <td class="num"><?= e($l['technique_score'] ?? '—') ?></td>
                <td class="num stars"><?= $l['rating'] ? str_repeat('★', (int) $l['rating']) : '—' ?></td>
                <td><?= e(truncate_text($l['notes'], 60) ?: '—') ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></div>
    <?php endif; ?>
    <?php layout_footer(); exit;
}

/* ------------------------------- تب اهداف -------------------------------- */
if ($tab === 'goals') {
    $where = ['1=1']; $params = [];
    if ($filterAthlete) { $where[] = 'g.athlete_id = :aid'; $params[':aid'] = $filterAthlete; }
    $goals = fetch_all('SELECT g.*, a.full_name AS athlete_name FROM {prefix}goals g
        JOIN {prefix}athletes a ON a.id = g.athlete_id
        WHERE ' . implode(' AND ', $where) . ' ORDER BY g.status, g.deadline DESC LIMIT 200', $params);
    ?>
    <?php if (!$scope): ?>
    <form class="filter-bar" method="get">
        <input type="hidden" name="page" value="progress"><input type="hidden" name="tab" value="goals">
        <div class="field"><label>ورزشکار</label><select name="athlete_id"><?= option_list($athletes, $filterAthlete, 'full_name', 'id', 'همه ورزشکاران') ?></select></div>
        <button class="btn btn-primary" type="submit">فیلتر</button>
        <a class="btn btn-secondary" href="<?= e(url('progress', ['tab' => 'goals'])) ?>">همه</a>
    </form>
    <?php endif; ?>
    <div class="card"><div class="card-head"><h2>اهداف ورزشکاران</h2><small><?= persian_digits(count($goals)) ?> هدف</small></div><div class="card-body no-pad">
        <?php if (!$goals): empty_state('هدفی ثبت نشده است.'); else: ?>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>ورزشکار</th><th>هدف</th><th>مقدار فعلی / هدف</th><th>پیشرفت</th><th>مهلت</th><th>وضعیت</th><?php if (has_perm('manage_goals')): ?><th>عملیات</th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($goals as $g):
                $pct = $g['target_value'] > 0 ? min(100, max(0, (int) round($g['current_value'] * 100 / $g['target_value']))) : 0;
            ?>
                <tr><td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $g['athlete_id']])) ?>"><?= e($g['athlete_name']) ?></a></td>
                <td class="cell-main"><?= e($g['title']) ?></td>
                <td class="num"><?= e($g['current_value']) ?> / <?= e($g['target_value'] ?? '—') ?> <?= e($g['unit']) ?></td>
                <td style="min-width:130px"><div class="progress-track"><div class="progress-fill<?= $pct >= 100 ? ' full' : '' ?>" style="width:<?= $pct ?>%"></div></div><small class="cell-sub"><?= persian_digits($pct) ?>٪</small></td>
                <td><?= e(persian_date($g['deadline'])) ?></td>
                <td><?= status_badge($g['status']) ?></td>
                <?php if (has_perm('manage_goals')): ?>
                <td><div class="table-actions">
                    <a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'goals', 'action' => 'edit_goal', 'id' => $g['id']])) ?>">ویرایش</a>
                    <form method="post" onsubmit="return confirm('حذف هدف انجام شود؟')">
                        <?= csrf_field() ?><input type="hidden" name="action" value="delete_goal"><input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                        <button class="btn btn-sm btn-danger" type="submit">حذف</button>
                    </form>
                </div></td>
                <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></div>
    <?php layout_footer(); exit;
}

/* ------------------------------- تب سوابق -------------------------------- */
$where = ['1=1']; $params = [];
if ($filterAthlete) { $where[] = 'p.athlete_id = :aid'; $params[':aid'] = $filterAthlete; }
if ($filterDisc) { $where[] = 'p.discipline_id = :did'; $params[':did'] = $filterDisc; }
if ($filterFrom) { $where[] = 'p.log_date >= :df'; $params[':df'] = $filterFrom; }
if ($filterTo) { $where[] = 'p.log_date <= :dt'; $params[':dt'] = $filterTo; }

$rows = fetch_all('SELECT p.*, a.full_name AS athlete_name, d.name AS discipline_name, co.full_name AS coach_name
    FROM {prefix}progress_logs p
    JOIN {prefix}athletes a ON a.id = p.athlete_id
    LEFT JOIN {prefix}disciplines d ON d.id = p.discipline_id
    LEFT JOIN {prefix}coaches co ON co.id = p.coach_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY p.log_date DESC, p.id DESC LIMIT 200', $params);
?>
<?php if (!$scope): ?>
<form class="filter-bar" method="get">
    <input type="hidden" name="page" value="progress"><input type="hidden" name="tab" value="logs">
    <div class="field"><label>ورزشکار</label><select name="athlete_id"><?= option_list($athletes, $filterAthlete, 'full_name', 'id', 'همه ورزشکاران') ?></select></div>
    <div class="field"><label>رشته</label><select name="discipline_id"><?= option_list(disciplines_list(), $filterDisc, 'name', 'id', 'همه رشته‌ها') ?></select></div>
    <div class="field"><label>از تاریخ</label><input type="date" name="from" value="<?= e($filterFrom) ?>"></div>
    <div class="field"><label>تا تاریخ</label><input type="date" name="to" value="<?= e($filterTo) ?>"></div>
    <button class="btn btn-primary" type="submit">فیلتر</button>
    <a class="btn btn-secondary" href="<?= e(url('progress')) ?>">پاک کردن</a>
</form>
<?php endif; ?>

<div class="card"><div class="card-head"><h2>سوابق ثبت‌شده پیشرفت</h2><small><?= persian_digits(count($rows)) ?> سابقه</small></div><div class="card-body no-pad">
<?php if (!$rows): empty_state('گزارشی یافت نشد.'); else: ?>
<div class="table-wrap"><table class="data-table">
    <thead><tr><th>تاریخ</th><th>ورزشکار</th><th>عنوان / رشته</th><th>وزن</th><th>چربی</th><th>قدرت</th><th>استقامت</th><th>تکنیک</th><th>ارزیابی</th><?php if ($canManage): ?><th>عملیات</th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
        <tr><td><?= e(persian_date($r['log_date'])) ?></td>
        <td class="cell-main"><a href="<?= e(url('athletes', ['action' => 'view', 'id' => $r['athlete_id']])) ?>"><?= e($r['athlete_name']) ?></a></td>
        <td class="cell-main"><?= e($r['title'] ?: 'ارزیابی') ?><span class="cell-sub"><?= e($r['discipline_name'] ?: 'عمومی') ?><?= $r['coach_name'] ? ' · ' . e($r['coach_name']) : '' ?></span></td>
        <td class="num"><?= e($r['weight_kg'] ?? '—') ?></td><td class="num"><?= e($r['body_fat_pct'] ?? '—') ?></td>
        <td class="num"><?= e($r['strength_score'] ?? '—') ?></td><td class="num"><?= e($r['endurance_score'] ?? '—') ?></td>
        <td class="num"><?= e($r['technique_score'] ?? '—') ?></td>
        <td class="num stars"><?= $r['rating'] ? str_repeat('★', (int) $r['rating']) : '—' ?></td>
        <?php if ($canManage): ?>
        <td><div class="table-actions">
            <a class="btn btn-sm btn-secondary" href="<?= e(url('progress', ['tab' => 'logs', 'action' => 'edit_log', 'id' => $r['id'], 'athlete_id' => $filterAthlete])) ?>">ویرایش</a>
            <form method="post" onsubmit="return confirm('حذف این سابقه انجام شود؟')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete_log"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">حذف</button>
            </form>
        </div></td>
        <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php endif; ?>
</div></div>
<?php layout_footer(); ?>
