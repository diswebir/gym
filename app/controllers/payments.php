<?php
/**
 * کنترلر پرداخت‌ها
 */

function handle_payments()
{
    require_login();

    $athleteId = int_param('athlete_id', 0);
    $search = get_param('q', '');
    $from = parse_date(get_param('from', ''));
    $to = parse_date(get_param('to', ''));

    $where = array();
    $params = array();

    $scope = coach_scope_athlete_ids_sql();
    if ($scope !== null) {
        $where[] = str_replace('a.id', 'p.athlete_id', $scope['sql']);
        $params = array_merge($params, $scope['params']);
    }
    if ($athleteId > 0) {
        $where[] = 'p.athlete_id = ?';
        $params[] = $athleteId;
    }
    if ($search !== '') {
        $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR p.notes LIKE ?)';
        $like = like_param($search);
        $params = array_merge($params, array($like, $like, $like));
    }
    if ($from !== null) {
        $where[] = 'p.paid_at >= ?';
        $params[] = $from;
    }
    if ($to !== null) {
        $where[] = 'p.paid_at <= ?';
        $params[] = $to;
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $summary = db_one(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(p.amount),0) AS total
         FROM payments p JOIN athletes a ON a.id = p.athlete_id $whereSql",
        $params
    );
    $pg = paginate($summary ? (int) $summary['cnt'] : 0, 20, int_param('page', 1));

    $payments = db_all(
        "SELECT p.*, a.first_name, a.last_name, c.title AS class_title
         FROM payments p
         JOIN athletes a ON a.id = p.athlete_id
         LEFT JOIN classes c ON c.id = p.class_id
         $whereSql
         ORDER BY p.paid_at DESC, p.id DESC
         LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
        $params
    );

    $athletes = db_all("SELECT id, first_name, last_name FROM athletes WHERE status = 'active' ORDER BY last_name, first_name");
    $classes = db_all('SELECT id, title FROM classes ORDER BY title');

    view('payments/index', array(
        'pageTitle' => 'پرداخت‌ها',
        'pageSub' => 'ثبت و پیگیری شهریه و پرداخت‌های ورزشکاران',
        'payments' => $payments,
        'pg' => $pg,
        'totalAmount' => $summary ? (float) $summary['total'] : 0,
        'athletes' => $athletes,
        'classes' => $classes,
        'athleteId' => $athleteId,
        'search' => $search,
        'from' => get_param('from', ''),
        'to' => get_param('to', ''),
    ));
}

function handle_payment_save()
{
    require_login();
    if (!is_post()) {
        redirect('payments');
    }
    csrf_verify();

    $athleteId = (int) post('athlete_id', 0);
    $classId = (int) post('class_id', 0);
    $amount = (float) en_digits(post('amount', '0'));
    $paidAt = parse_date(post('paid_at', ''));
    $method = post('method', 'cash');
    $notes = limit_str(post('notes', ''), 255);

    $athlete = db_one('SELECT id, first_name, last_name FROM athletes WHERE id = ?', array($athleteId));
    if (!$athlete) {
        flash('danger', 'ورزشکار انتخاب نشده یا یافت نشد.');
        redirect('payments');
    }
    if (!can_access_athlete($athleteId)) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('payments');
    }
    if ($amount <= 0) {
        flash('danger', 'مبلغ پرداخت باید بزرگ‌تر از صفر باشد.');
        redirect('payments', array('athlete_id' => $athleteId));
    }
    if ($paidAt === null) {
        $paidAt = today_iso();
    }
    if (!in_array($method, array('cash', 'card', 'online', 'transfer', 'cheque'), true)) {
        $method = 'cash';
    }
    if ($classId > 0 && !db_one('SELECT id FROM classes WHERE id = ?', array($classId))) {
        $classId = 0;
    }

    db_insert('payments', array(
        'athlete_id' => $athleteId,
        'class_id' => $classId > 0 ? $classId : null,
        'amount' => $amount,
        'paid_at' => $paidAt,
        'method' => $method,
        'notes' => $notes !== '' ? $notes : null,
        'created_at' => date('Y-m-d H:i:s'),
    ));

    flash('success', 'پرداخت با موفقیت ثبت شد.');
    redirect('payments', array('athlete_id' => $athleteId));
}

function handle_payment_delete()
{
    require_login();
    if (!is_post()) {
        redirect('payments');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $payment = db_one('SELECT * FROM payments WHERE id = ?', array($id));
    if (!$payment) {
        flash('danger', 'پرداخت مورد نظر یافت نشد.');
        redirect('payments');
    }
    if (!can_access_athlete((int) $payment['athlete_id'])) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('payments');
    }
    db_delete('payments', 'id = ?', array($id));
    flash('success', 'پرداخت حذف شد.');
    redirect('payments');
}
