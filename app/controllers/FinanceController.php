<?php
declare(strict_types=1);

/**
 * Tuition & payments (admin only). Coaches never reach these routes (router gate 'admin'),
 * and no finance data is rendered in coach-visible screens.
 */
final class FinanceController
{
    public function index(): void
    {
        $kpis = Ledger::kpis();
        $recent = DB::all(
            "SELECT p.*, a.first_name, a.last_name FROM {payments} p JOIN {athletes} a ON a.id = p.athlete_id
             ORDER BY p.created_at DESC, p.id DESC LIMIT 8"
        );
        $old = $_SESSION['_fin_old'] ?? [];
        $errors = $_SESSION['_fin_errors'] ?? [];
        unset($_SESSION['_fin_old'], $_SESSION['_fin_errors']);
        view('finance/index', [
            'title' => t('nav.finance'), 'nav' => 'finance', 'kpis' => $kpis,
            'debtors' => Ledger::debtors(100), 'recent' => $recent,
            'daily' => Ledger::dailyIncome(30),
            'athletes' => DB::all('SELECT id, first_name, last_name, national_code FROM {athletes} WHERE is_active = 1 ORDER BY last_name, first_name'),
            'billingStart' => Ledger::billingStart(), 'old' => $old, 'errors' => $errors,
            'preAthlete' => get_int('athlete'),
        ]);
    }

    public function generate(): void
    {
        require_post();
        $n = Ledger::generateDue();
        set_setting('charges_generated_on', today_sql());
        if ($n > 0) {
            Activity::log('finance.generate', fa((string)$n) . ' صورتحساب شهریه صادر شد', 'finance');
        }
        flash('success', $n > 0 ? fa((string)$n) . ' صورتحساب شهریه صادر شد.' : 'صورتحساب سررسیدشده‌ی تازه‌ای وجود نداشت.');
        redirect('finance');
    }

    public function chargeSave(): void
    {
        require_post();
        $athleteId = (int)post_num('athlete_id');
        $a = DB::one('SELECT id, first_name, last_name FROM {athletes} WHERE id = ?', [$athleteId]) ?? abort(404);
        $title = post_str('title', 190);
        $amount = parse_amount(post_num('amount'));
        $discountRaw = post_num('discount');
        $discount = $discountRaw === '' ? 0 : parse_amount($discountRaw);
        $dueJ = post_num('due_j');
        $due = $dueJ === '' ? today_sql() : Jdate::toSql($dueJ);
        $note = post_str('note', 500);

        $errors = [];
        if ($title === '') {
            $errors['title'] = t('v.required');
        }
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = t('v.amount');
        }
        if ($discount === null) {
            $errors['discount'] = t('v.amount');
        } elseif ($amount !== null && $discount > $amount) {
            $errors['discount'] = t('v.discount');
        }
        if ($due === null) {
            $errors['due_j'] = t('v.date');
        }
        if ($errors) {
            $this->back($athleteId, 'charge', $errors, ['title' => $title, 'amount' => post_num('amount'), 'discount' => $discountRaw, 'due_j' => $dueJ, 'note' => $note]);
        }
        $id = DB::transaction(function () use ($athleteId, $title, $amount, $discount, $due, $note) {
            $id = DB::insert('charges', [
                'athlete_id' => $athleteId, 'kind' => 'manual', 'title' => $title, 'amount' => $amount,
                'discount' => $discount, 'due_date' => $due, 'status' => 'open', 'note' => $note ?: null,
                'created_by' => Auth::id(), 'created_at' => now_sql(),
            ]);
            Ledger::reallocate($athleteId);
            return $id;
        });
        Activity::log('charge.create', 'بدهی «' . $title . '» برای ' . $a['first_name'] . ' ' . $a['last_name'] . ' (' . money($amount - $discount) . ')', 'athletes/show', $athleteId);
        flash('success', 'بدهی ثبت شد.');
        redirect('athletes/show', ['id' => $athleteId, 'tab' => 'finance']);
    }

    public function chargeVoid(): void
    {
        require_post();
        $id = get_int('id');
        $c = DB::one('SELECT * FROM {charges} WHERE id = ?', [$id]) ?? abort(404);
        $reason = post_str('reason', 255);
        if (mb_strlen($reason) < 3) {
            $_SESSION['_void_errors'] = ['reason' => 'علت ابطال را بنویسید (حداقل ۳ حرف).'];
            flash('error', 'برای ابطال، علت را وارد کنید.');
            redirect('finance/void', ['type' => 'charge', 'id' => $id]);
        }
        if ($c['status'] === 'open') {
            DB::transaction(function () use ($id, $reason) {
                Ledger::voidCharges([$id], $reason);
            });
            Activity::log('charge.void', 'صورتحساب «' . $c['title'] . '» باطل شد — علت: ' . $reason, 'athletes/show', (int)$c['athlete_id']);
            flash('success', 'صورتحساب باطل شد.');
        }
        redirect('athletes/show', ['id' => (int)$c['athlete_id'], 'tab' => 'finance']);
    }

    /** Full-page void form (used when JavaScript / <dialog> is not available). */
    public function voidForm(): void
    {
        $type = get_str('type', 10) === 'charge' ? 'charge' : 'payment';
        $id = get_int('id');
        $row = $type === 'charge'
            ? DB::one("SELECT c.id, c.athlete_id, c.title AS label, c.amount - c.discount AS amount, c.status = 'open' AS is_open, a.first_name, a.last_name FROM {charges} c JOIN {athletes} a ON a.id = c.athlete_id WHERE c.id = ?", [$id])
            : DB::one("SELECT p.id, p.athlete_id, CONCAT('رسید ', p.id) AS label, p.amount, p.status = 'ok' AS is_open, a.first_name, a.last_name FROM {payments} p JOIN {athletes} a ON a.id = p.athlete_id WHERE p.id = ?", [$id]);
        $row ?? abort(404);
        $errors = $_SESSION['_void_errors'] ?? [];
        unset($_SESSION['_void_errors']);
        view('finance/void', [
            'title' => $type === 'charge' ? 'ابطال صورتحساب' : 'ابطال رسید پرداخت', 'nav' => 'finance', 'type' => $type, 'row' => $row, 'errors' => $errors,
            'crumbs' => [[$row['first_name'] . ' ' . $row['last_name'], url('athletes/show', ['id' => $row['athlete_id'], 'tab' => 'finance'])]],
        ]);
    }

    public function paymentSave(): void
    {
        require_post();
        $athleteId = (int)post_num('athlete_id');
        $from = post_str('from', 20) === 'finance' ? 'finance' : 'athlete';
        $a = DB::one('SELECT id, first_name, last_name FROM {athletes} WHERE id = ?', [$athleteId]);
        $amount = parse_amount(post_num('amount'));
        $method = post_str('method', 20);
        $reference = post_str('reference', 80);
        $paidJ = post_num('paid_j');
        $paidOn = $paidJ === '' ? today_sql() : Jdate::toSql($paidJ);
        $note = post_str('note', 500);

        $errors = [];
        if (!$a) {
            $errors['athlete_id'] = t('v.required');
        }
        if ($amount === null || $amount <= 0) {
            $errors['amount'] = t('v.amount');
        }
        if (!in_array($method, Ledger::METHODS, true)) {
            $errors['method'] = t('v.choice');
        }
        if ($paidOn === null) {
            $errors['paid_j'] = t('v.date');
        } elseif ($paidOn > today_sql()) {
            $errors['paid_j'] = 'تاریخ پرداخت نمی‌تواند در آینده باشد.';
        }
        if (in_array($method, ['card', 'transfer'], true) && $reference === '') {
            $errors['reference'] = 'برای پرداخت کارتی یا انتقالی، شماره پیگیری را وارد کنید.';
        }
        if ($errors) {
            $old = ['athlete_id' => $athleteId, 'amount' => post_num('amount'), 'method' => $method, 'reference' => $reference, 'paid_j' => $paidJ, 'note' => $note];
            if ($from === 'finance' || !$a) {
                $_SESSION['_fin_errors'] = $errors;
                $_SESSION['_fin_old'] = $old;
                flash('error', t('v.form'));
                redirect('finance');
            }
            $this->back($athleteId, 'payment', $errors, $old);
        }
        $id = DB::transaction(function () use ($athleteId, $amount, $method, $reference, $paidOn, $note) {
            $id = DB::insert('payments', [
                'athlete_id' => $athleteId, 'amount' => $amount, 'method' => $method,
                'reference' => $reference ?: null, 'paid_on' => $paidOn, 'note' => $note ?: null,
                'status' => 'ok', 'recorded_by' => Auth::id(), 'created_at' => now_sql(),
            ]);
            Ledger::reallocate($athleteId);
            return $id;
        });
        Activity::log('payment.create', 'دریافت ' . money($amount) . ' از ' . $a['first_name'] . ' ' . $a['last_name'], 'finance/receipt', $id);
        $smsNote = '';
        if (Sms::enabled('payment')) {
            $bal = Ledger::balances([$athleteId])[$athleteId] ?? 0;
            $st = Sms::toAthlete($athleteId, 'payment', ['amount' => money($amount), 'receipt' => (string)$id, 'date' => Jdate::fromSql($paidOn),
                'balance' => $bal > 0 ? money($bal) : 'تسویه']);
            $smsNote = $st === 'failed' ? ' (پیامک رسید ارسال نشد)' : ' — پیامک رسید ارسال شد';
        }
        flash('success', 'پرداخت ثبت شد — رسید شماره ' . fa((string)$id) . $smsNote);
        if (isset($_POST['print'])) {
            redirect('finance/receipt', ['id' => $id]);
        }
        if ($from === 'finance') {
            redirect('finance');
        }
        redirect('athletes/show', ['id' => $athleteId, 'tab' => 'finance']);
    }

    public function paymentVoid(): void
    {
        require_post();
        $id = get_int('id');
        $p = DB::one('SELECT * FROM {payments} WHERE id = ?', [$id]) ?? abort(404);
        $reason = post_str('reason', 255);
        if (mb_strlen($reason) < 3) {
            $_SESSION['_void_errors'] = ['reason' => 'علت ابطال را بنویسید (حداقل ۳ حرف).'];
            flash('error', 'برای ابطال، علت را وارد کنید.');
            redirect('finance/void', ['type' => 'payment', 'id' => $id]);
        }
        if ($p['status'] === 'ok') {
            DB::transaction(function () use ($p, $id, $reason) {
                DB::run("UPDATE {payments} SET status = 'void', voided_by = ?, voided_at = ?, void_reason = ? WHERE id = ? AND status = 'ok'",
                    [Auth::id(), now_sql(), $reason, $id]);
                Ledger::reallocate((int)$p['athlete_id']);
            });
            Activity::log('payment.void', 'رسید شماره ' . fa((string)$id) . ' (' . money((int)$p['amount']) . ') باطل شد — علت: ' . $reason, 'athletes/show', (int)$p['athlete_id']);
            flash('success', 'پرداخت باطل شد.');
        }
        redirect('athletes/show', ['id' => (int)$p['athlete_id'], 'tab' => 'finance']);
    }

    public function payments(): void
    {
        $fromJ = get_str('from', 10);
        $toJ = get_str('to', 10);
        $method = get_str('method', 10);
        $from = $fromJ !== '' ? Jdate::toSql($fromJ) : null;
        $to = $toJ !== '' ? Jdate::toSql($toJ) : null;
        if ($from === null) {
            $from = Jdate::monthBounds(today_sql())[0];
            $fromJ = Jdate::fromSql($from);
        }
        if ($to === null) {
            $to = today_sql();
            $toJ = Jdate::fromSql($to);
        }
        $where = 'p.paid_on BETWEEN :f AND :t';
        $params = ['f' => $from, 't' => $to];
        if (in_array($method, Ledger::METHODS, true)) {
            $where .= ' AND p.method = :m';
            $params['m'] = $method;
        }
        $rows = DB::all(
            "SELECT p.*, a.first_name, a.last_name, u.full_name AS recorder FROM {payments} p
             JOIN {athletes} a ON a.id = p.athlete_id LEFT JOIN {users} u ON u.id = p.recorded_by
             WHERE $where ORDER BY p.paid_on DESC, p.id DESC LIMIT 500",
            $params
        );
        $total = 0;
        $byMethod = [];
        foreach ($rows as $r) {
            if ($r['status'] === 'ok') {
                $total += (int)$r['amount'];
                $byMethod[$r['method']] = ($byMethod[$r['method']] ?? 0) + (int)$r['amount'];
            }
        }
        view('finance/payments', [
            'title' => 'دریافتی‌ها', 'nav' => 'finance', 'rows' => $rows, 'total' => $total, 'byMethod' => $byMethod,
            'fromJ' => $fromJ, 'toJ' => $toJ, 'method' => $method,
        ]);
    }

    public function receipt(): void
    {
        $id = get_int('id');
        $p = DB::one(
            'SELECT p.*, a.first_name, a.last_name, a.national_code, a.mobile, u.full_name AS recorder
             FROM {payments} p JOIN {athletes} a ON a.id = p.athlete_id LEFT JOIN {users} u ON u.id = p.recorded_by WHERE p.id = ?',
            [$id]
        ) ?? abort(404);
        $allocs = DB::all(
            'SELECT al.amount, c.title, c.due_date FROM {payment_allocations} al JOIN {charges} c ON c.id = al.charge_id
             WHERE al.payment_id = ? ORDER BY c.due_date, c.id',
            [$id]
        );
        $balance = Ledger::balances([(int)$p['athlete_id']])[(int)$p['athlete_id']] ?? 0;
        header('Cache-Control: private, no-store');
        view('finance/receipt', [
            'title' => 'رسید پرداخت ' . fa((string)$id), 'p' => $p, 'allocs' => $allocs, 'balance' => $balance,
            'club' => ['phone' => (string)setting('club_phone', ''), 'address' => (string)setting('club_address', ''), 'note' => (string)setting('receipt_note', '')],
        ], 'layout/print');
    }

    /** Redirect back to the athlete finance tab with form errors kept in the session. */
    private function back(int $athleteId, string $form, array $errors, array $old): void
    {
        $_SESSION['_fin_errors'] = $errors;
        $_SESSION['_fin_old'] = $old + ['_form' => $form];
        flash('error', t('v.form'));
        redirect('athletes/show', ['id' => $athleteId, 'tab' => 'finance']);
    }
}
