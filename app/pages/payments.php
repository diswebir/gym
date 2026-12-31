<?php
/**
 * مدیریت پرداخت‌ها و شهریه‌ها
 */
require_login();
require_cap('finance');

if (is_post()) {
    csrf_check();
    $action = post('action');

    if ($action === 'create') {
        $athleteId = int_post('athlete_id');
        $amount = num_or_null(post('amount'));
        if (!$athleteId || $amount === null || $amount <= 0) {
            flash_error('ورزشکار و مبلغ معتبر را وارد کنید.');
            redirect(url('payments'));
        }
        $paidAt = parse_date_input(post('paid_at'));
        if ($paidAt === false || $paidAt === null) {
            $paidAt = today_iso();
        }
        $enrollmentId = int_post('enrollment_id') ?: null;
        if ($enrollmentId) {
            $enrollment = db_one('SELECT * FROM enrollments WHERE id = ? AND athlete_id = ?', [$enrollmentId, $athleteId]);
            if (!$enrollment) {
                $enrollmentId = null;
            }
        }
        db_insert('payments', [
            'athlete_id' => $athleteId,
            'enrollment_id' => $enrollmentId,
            'amount' => $amount,
            'method' => array_key_exists((string) post('method'), payment_methods()) ? post('method') : 'cash',
            'ptype' => array_key_exists((string) post('ptype'), payment_types()) ? post('ptype') : 'monthly',
            'paid_at' => $paidAt,
            'note' => trim((string) post('note')) ?: null,
            'created_at' => now_iso(),
        ]);
        if ($enrollmentId) {
            db_exec('UPDATE enrollments SET paid = paid + ? WHERE id = ?', [$amount, $enrollmentId]);
        }
        flash_success('پرداخت ثبت شد.');
        redirect(url('payments'));
    }

    if ($action === 'delete') {
        $payment = db_one('SELECT * FROM payments WHERE id = ?', [int_post('id')]);
        if ($payment) {
            db_delete('payments', 'id = ?', [$payment['id']]);
            if ($payment['enrollment_id']) {
                db_exec('UPDATE enrollments SET paid = CASE WHEN paid - ? > 0 THEN paid - ? ELSE 0 END WHERE id = ?', [$payment['amount'], $payment['amount'], $payment['enrollment_id']]);
            }
            flash_success('پرداخت حذف شد.');
        }
        redirect(url('payments'));
    }
}

$q = trim((string) get('q'));
$ptype = (string) get('ptype');
$method = (string) get('method');
$fromInput = trim((string) get('from'));
$toInput = trim((string) get('to'));
$from = parse_date_input($fromInput) ?: date('Y-m-01');
$to = parse_date_input($toInput) ?: today_iso();

$where = ['p.paid_at >= ?', 'p.paid_at <= ?'];
$params = [$from, $to];
if ($q !== '') {
    $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR p.note LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if (array_key_exists($ptype, payment_types())) {
    $where[] = 'p.ptype = ?';
    $params[] = $ptype;
}
if (array_key_exists($method, payment_methods())) {
    $where[] = 'p.method = ?';
    $params[] = $method;
}
$whereSql = implode(' AND ', $where);

if ((string) get('view') === 'export') {
    $rows = db_all(
        'SELECT p.*, a.first_name, a.last_name, c.name AS class_name FROM payments p
         INNER JOIN athletes a ON a.id = p.athlete_id
         LEFT JOIN enrollments e ON e.id = p.enrollment_id LEFT JOIN classes c ON c.id = e.class_id
         WHERE ' . $whereSql . ' ORDER BY p.paid_at DESC, p.id DESC',
        $params
    );
    $out = [];
    foreach ($rows as $row) {
        $out[] = [
            full_name($row),
            jdate($row['paid_at'], false, false),
            (float) $row['amount'],
            payment_types()[$row['ptype']] ?? $row['ptype'],
            payment_methods()[$row['method']] ?? $row['method'],
            $row['class_name'],
            $row['note'],
        ];
    }
    csv_download('payments-' . date('Ymd'), ['ورزشکار', 'تاریخ', 'مبلغ', 'نوع', 'روش', 'کلاس', 'توضیح'], $out);
}

$total = (int) db_val('SELECT COUNT(*) FROM payments p INNER JOIN athletes a ON a.id = p.athlete_id WHERE ' . $whereSql, $params);
$sum = (float) db_val('SELECT COALESCE(SUM(p.amount),0) FROM payments p INNER JOIN athletes a ON a.id = p.athlete_id WHERE ' . $whereSql, $params);
$pg = paginate($total, 15);
$rows = db_all(
    'SELECT p.*, a.first_name, a.last_name, a.photo, a.phone, c.name AS class_name, s.name AS sport_name
     FROM payments p INNER JOIN athletes a ON a.id = p.athlete_id
     LEFT JOIN enrollments e ON e.id = p.enrollment_id
     LEFT JOIN classes c ON c.id = e.class_id
     LEFT JOIN sports s ON s.id = c.sport_id
     WHERE ' . $whereSql . ' ORDER BY p.paid_at DESC, p.id DESC LIMIT ' . $pg['per_page'] . ' OFFSET ' . $pg['offset'],
    $params
);

$todayIncome = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at = ?', [today_iso()]);
$monthIncome = (float) db_val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ? AND paid_at <= ?', [date('Y-m-01'), today_iso()]);
$unpaidTotal = (float) db_val('SELECT COALESCE(SUM(CASE WHEN fee - discount - paid > 0 THEN fee - discount - paid ELSE 0 END),0) FROM enrollments WHERE status = ?', ['active']);
$debtors = (int) db_val('SELECT COUNT(DISTINCT athlete_id) FROM enrollments WHERE status = ? AND fee - discount - paid > 0', ['active']);

$athletesList = db_all('SELECT * FROM athletes WHERE status IN (\'active\',\'trial\') ORDER BY last_name');
$enrollmentsList = db_all(
    'SELECT e.*, a.first_name, a.last_name, c.name AS class_name FROM enrollments e
     INNER JOIN athletes a ON a.id = e.athlete_id INNER JOIN classes c ON c.id = e.class_id
     WHERE e.status = ? AND e.fee - e.discount - e.paid > 0 ORDER BY a.last_name',
    ['active']
);
$filterQuery = array_filter(['q' => $q, 'ptype' => $ptype, 'method' => $method, 'from' => $fromInput, 'to' => $toInput]);
$pageActions = '<a class="btn btn-outline btn-sm" href="' . e(url('payments', array_merge($filterQuery, ['view' => 'export']))) . '">' . icon('download') . ' خروجی اکسل</a>';
$pageSubtitle = 'ثبت دریافتی‌ها، مشاهده شهریه معوق و گزارش مالی';
?>

<div class="stat-grid">
    <div class="stat stat-emerald">
        <span class="stat-icon"><?= icon('payments') ?></span>
        <span class="stat-label">دریافتی بازه انتخابی</span>
        <span class="stat-value"><?= money($sum) ?></span>
        <span class="stat-meta"><?= fa_num($total) ?> تراکنش</span>
    </div>
    <div class="stat stat-blue">
        <span class="stat-icon"><?= icon('calendar') ?></span>
        <span class="stat-label">دریافتی امروز</span>
        <span class="stat-value"><?= money($todayIncome) ?></span>
        <span class="stat-meta"><?= e(jdate_long(today_iso(), true)) ?></span>
    </div>
    <div class="stat stat-violet">
        <span class="stat-icon"><?= icon('reports') ?></span>
        <span class="stat-label">درآمد ماه جاری</span>
        <span class="stat-value"><?= money($monthIncome) ?></span>
        <span class="stat-meta">از ابتدای ماه میلادی جاری</span>
    </div>
    <div class="stat stat-rose">
        <span class="stat-icon"><?= icon('alert') ?></span>
        <span class="stat-label">شهریه معوق</span>
        <span class="stat-value"><?= money($unpaidTotal) ?></span>
        <span class="stat-meta"><?= fa_num($debtors) ?> ورزشکار بدهکار</span>
    </div>
</div>

<div class="grid grid-sidebar">
    <div class="card">
        <form class="filter-bar" method="get" action="index.php">
            <input type="hidden" name="page" value="payments">
            <div class="field search-field">
                <span class="field-label">جست‌وجو</span>
                <span class="input-wrap">
                    <?= icon('search') ?>
                    <input type="search" name="q" value="<?= e($q) ?>" placeholder="نام ورزشکار یا توضیح...">
                </span>
            </div>
            <div class="field" style="max-width:130px">
                <span class="field-label">از تاریخ</span>
                <input type="text" name="from" data-jalali value="<?= e($fromInput ?: jdate_input($from)) ?>">
            </div>
            <div class="field" style="max-width:130px">
                <span class="field-label">تا تاریخ</span>
                <input type="text" name="to" data-jalali value="<?= e($toInput ?: jdate_input($to)) ?>">
            </div>
            <div class="field">
                <span class="field-label">نوع</span>
                <select name="ptype" data-auto-submit>
                    <option value="">همه</option>
                    <?php foreach (payment_types() as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= selected($ptype, $key) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <span class="field-label">روش</span>
                <select name="method" data-auto-submit>
                    <option value="">همه</option>
                    <?php foreach (payment_methods() as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= selected($method, $key) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="btn btn-soft btn-sm" type="submit"><?= icon('filter') ?> اعمال</button>
        </form>

        <?php if (!$rows): ?>
            <div class="empty-state">
                <?= icon('payments', 'icon-xl') ?>
                <h3>پرداختی در این بازه ثبت نشده است</h3>
                <p>با فرم «ثبت پرداخت جدید» دریافتی‌های باشگاه را ثبت کنید.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>ورزشکار</th>
                        <th>تاریخ</th>
                        <th>مبلغ (<?= e(setting('currency', 'تومان')) ?>)</th>
                        <th class="hide-sm">نوع</th>
                        <th class="hide-sm">روش</th>
                        <th class="hide-sm">بابت</th>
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
                                        <a class="name" href="<?= e(url('athlete_view', ['id' => $p['athlete_id'], 'tab' => 'payments'])) ?>"><?= e(full_name($p)) ?></a>
                                        <span class="sub"><?= e($p['note'] ?: fa_digits($p['phone'] ?: '')) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td class="small"><?= e(jdate_long($p['paid_at'])) ?></td>
                            <td class="num" style="font-weight:700;color:var(--emerald-dark)"><?= money($p['amount']) ?></td>
                            <td class="hide-sm"><?= badge(payment_types()[$p['ptype']] ?? $p['ptype'], 'info') ?></td>
                            <td class="hide-sm small"><?= e(payment_methods()[$p['method']] ?? $p['method']) ?></td>
                            <td class="hide-sm small"><?= e($p['class_name'] ?: '—') ?></td>
                            <td class="actions">
                                <form method="post" data-confirm="این پرداخت حذف شود؟">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                    <button class="btn-icon danger" type="submit" title="حذف"><?= icon('trash') ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-foot">
                <?= pager($pg, 'payments', $filterQuery) ?>
                <strong class="small">جمع بازه: <?= money($sum) ?></strong>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon('plus') ?> ثبت پرداخت جدید</h2>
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
                                <option value="<?= (int) $a['id'] ?>"><?= e(full_name($a)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">بابت ثبت‌نام (بدهکاران)</span>
                        <select name="enrollment_id">
                            <option value="">— عمومی —</option>
                            <?php foreach ($enrollmentsList as $e): ?>
                                <option value="<?= (int) $e['id'] ?>">
                                    <?= e(full_name($e)) ?> — <?= e($e['class_name']) ?> (مانده <?= fa_num(max(0, (float) $e['fee'] - (float) $e['discount'] - (float) $e['paid'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="form-grid">
                        <label class="field">
                            <span class="field-label">مبلغ (<?= e(setting('currency', 'تومان')) ?>) <span class="req">*</span></span>
                            <input type="text" name="amount" inputmode="numeric" required placeholder="۱۲۰۰۰۰۰">
                        </label>
                        <label class="field">
                            <span class="field-label">تاریخ (شمسی)</span>
                            <input type="text" name="paid_at" data-jalali value="<?= e(jdate_input(today_iso())) ?>">
                        </label>
                        <label class="field">
                            <span class="field-label">نوع پرداخت</span>
                            <select name="ptype">
                                <?php foreach (payment_types() as $key => $label): ?>
                                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="field-label">روش پرداخت</span>
                            <select name="method">
                                <?php foreach (payment_methods() as $key => $label): ?>
                                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <label class="field">
                        <span class="field-label">توضیح</span>
                        <input type="text" name="note" placeholder="شماره رسید، توضیح...">
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary btn-block" type="submit"><?= icon('check') ?> ثبت پرداخت</button>
            </div>
        </form>
    </div>
</div>
