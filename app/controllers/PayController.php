<?php
declare(strict_types=1);

/**
 * Online payment endpoints (v4, ADR-015): the gateway callback (public: the athlete's session may
 * have expired while paying; the row id + random token + stored authority identify the payment),
 * the admin transaction log and the admin re-check (reconciliation).
 */
final class PayController
{
    public function callback(): void
    {
        $txId = get_int('t');
        $token = get_str('k', 40);
        $r = Payment::callback($txId, $token, $_GET);
        header('Cache-Control: no-store');
        $tx = $r['tx'];
        // Details are shown only to the athlete the payment belongs to (or staff).
        $mine = $tx && (PortalAuth::id() === (int)$tx['athlete_id'] || Auth::isAdmin());
        view('portal/pay_result', [
            'title' => $r['status'] === 'paid' ? 'پرداخت موفق' : 'نتیجه پرداخت',
            'status' => $r['status'], 'message' => $r['message'], 'tx' => $mine ? $tx : null,
            'signedIn' => PortalAuth::id() > 0,
        ], 'layout/guest');
    }

    public function transactions(): void
    {
        $status = get_str('status', 12);
        $where = '1 = 1';
        $params = [];
        if (array_key_exists($status, Payment::STATUSES)) {
            $where .= ' AND t.status = ?';
            $params[] = $status;
        }
        $page = max(1, get_int('page'));
        $per = 30;
        $total = (int)DB::value("SELECT COUNT(*) FROM {gateway_transactions} t WHERE $where", $params);
        $rows = DB::all(
            "SELECT t.*, a.first_name, a.last_name FROM {gateway_transactions} t JOIN {athletes} a ON a.id = t.athlete_id
             WHERE $where ORDER BY t.id DESC LIMIT $per OFFSET " . (($page - 1) * $per),
            $params
        );
        $sum = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS s FROM {gateway_transactions} WHERE status = 'paid' AND verified_at >= ?",
            [Jdate::monthBounds(today_sql())[0] . ' 00:00:00']);
        $stuck = (int)DB::value("SELECT COUNT(*) FROM {gateway_transactions} WHERE status IN ('pending','verifying') AND created_at < ?",
            [date('Y-m-d H:i:s', time() - 1800)]);
        view('pay/transactions', [
            'title' => 'تراکنش‌های آنلاین', 'nav' => 'transactions', 'rows' => $rows, 'status' => $status, 'page' => $page,
            'pages' => max(1, (int)ceil($total / $per)), 'total' => $total, 'sum' => $sum, 'stuck' => $stuck,
            'enabled' => Payment::enabled(), 'gateway' => Payment::GATEWAYS[Payment::gatewayName()], 'sandbox' => Payment::sandbox(),
            'crumbs' => [[t('nav.finance'), url('finance')]],
        ]);
    }

    /** Ask the gateway again (reconciliation for pending/verifying/failed rows). */
    public function recheck(): void
    {
        require_post();
        $id = (int)post_num('id');
        $tx = DB::one('SELECT id, status, authority FROM {gateway_transactions} WHERE id = ?', [$id]) ?? abort(404);
        if ($tx['status'] === 'paid' || !$tx['authority']) {
            flash('info', 'این تراکنش نیازی به بررسی دوباره ندارد.');
            redirect('pay/transactions');
        }
        $r = Payment::verify($id, true);
        Activity::log('pay.recheck', 'بررسی دوباره تراکنش ' . fa((string)$id) . ': ' . (Payment::STATUSES[$r['status']] ?? $r['status']), 'pay/transactions', $id);
        flash($r['status'] === 'paid' ? 'success' : 'info', 'تراکنش ' . fa((string)$id) . ': ' . (Payment::STATUSES[$r['status']] ?? $r['status'])
            . ($r['status'] === 'paid' ? ' — پرداخت در حساب ورزشکار ثبت شد.' : ''));
        redirect('pay/transactions');
    }
}
