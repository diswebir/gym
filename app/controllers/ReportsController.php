<?php
declare(strict_types=1);

/**
 * Financial reports (admin only): income by Jalali month, by sport and by class, with CSV export.
 * Income = payments received (cash basis). Per class/sport the amount is what the FIFO
 * allocation assigned to that class's charges; unallocated money is shown as credit.
 */
final class ReportsController
{
    public function index(): void
    {
        [$jy, $from, $to, $fromJ, $toJ] = $this->range();
        view('reports/index', [
            'title' => t('nav.reports'), 'nav' => 'reports',
            'jy' => $jy, 'years' => $this->years(), 'months' => $this->monthly($jy),
            'fromJ' => $fromJ, 'toJ' => $toJ,
            'bySport' => $this->bySport($from, $to), 'byClass' => $this->byClass($from, $to),
            'credit' => $this->unallocated($from, $to),
            'rangeTotal' => (int)DB::value("SELECT COALESCE(SUM(amount), 0) FROM {payments} WHERE status = 'ok' AND paid_on BETWEEN ? AND ?", [$from, $to]),
        ]);
    }

    public function csv(): void
    {
        $type = get_str('type', 20);
        [$jy, $from, $to, $fromJ, $toJ] = $this->range();
        $unit = currency_label();
        $amt = static fn(int $toman): string => (string)(currency_unit() === 'rial' ? $toman * 10 : $toman);
        switch ($type) {
            case 'monthly':
                $rows = [];
                foreach ($this->monthly($jy) as $m) {
                    $rows[] = [$m['label'], $amt($m['income']), $amt($m['billed']), (string)$m['count']];
                }
                send_csv("income-monthly-$jy.csv", ['ماه', "دریافتی ($unit)", "صورتحساب صادرشده ($unit)", 'تعداد پرداخت'], $rows);
                break;
            case 'sport':
                $rows = array_map(static fn($r) => [$r['name'], $amt((int)$r['income'])], $this->bySport($from, $to));
                send_csv('income-by-sport.csv', ['رشته', "دریافتی ($unit)"], $rows);
                break;
            case 'class':
                $rows = array_map(static fn($r) => [$r['title'], $r['sport'] ?? '', $amt((int)$r['income'])], $this->byClass($from, $to));
                send_csv('income-by-class.csv', ['کلاس', 'رشته', "دریافتی ($unit)"], $rows);
                break;
            case 'debtors':
                $rows = array_map(static fn($r) => [$r['first_name'] . ' ' . $r['last_name'], $r['mobile'] ?? '', $amt($r['balance']), $amt($r['overdue']), Jdate::fromSql($r['oldest_due'])], Ledger::debtors(5000));
                send_csv('debtors-' . date('Ymd') . '.csv', ['ورزشکار', 'موبایل', "مانده بدهی ($unit)", "معوق ($unit)", 'قدیمی‌ترین سررسید'], $rows);
                break;
            default: // payments
                $list = DB::all(
                    "SELECT p.*, a.first_name, a.last_name, a.national_code, u.full_name AS recorder FROM {payments} p
                     JOIN {athletes} a ON a.id = p.athlete_id LEFT JOIN {users} u ON u.id = p.recorded_by
                     WHERE p.paid_on BETWEEN ? AND ? ORDER BY p.paid_on, p.id",
                    [$from, $to]
                );
                $rows = array_map(static fn($p) => [
                    (string)$p['id'], Jdate::fromSql($p['paid_on']), $p['first_name'] . ' ' . $p['last_name'], $p['national_code'] ?? '',
                    $amt((int)$p['amount']), t('pay.' . $p['method']), $p['reference'] ?? '', $p['status'] === 'ok' ? 'معتبر' : 'باطل', $p['recorder'] ?? '', $p['note'] ?? '',
                ], $list);
                send_csv('payments-' . str_replace('/', '', $fromJ) . '-' . str_replace('/', '', $toJ) . '.csv',
                    ['شماره رسید', 'تاریخ', 'ورزشکار', 'کد ملی', "مبلغ ($unit)", 'روش', 'شماره پیگیری', 'وضعیت', 'ثبت‌کننده', 'یادداشت'], $rows);
        }
    }

    /** @return array{0:int,1:string,2:string,3:string,4:string} Jalali year, Gregorian from/to, Jalali from/to */
    private function range(): array
    {
        $jyNow = Jdate::parts(today_sql())[0];
        $jy = get_int('year') ?: $jyNow;
        if ($jy < 1300 || $jy > 1500) {
            $jy = $jyNow;
        }
        $fromJ = get_str('from', 10);
        $toJ = get_str('to', 10);
        $from = $fromJ !== '' ? Jdate::toSql($fromJ) : null;
        $to = $toJ !== '' ? Jdate::toSql($toJ) : null;
        if ($from === null) {
            $from = (string)Jdate::toSql($jy . '/01/01');
        }
        if ($to === null) {
            $to = min(today_sql(), (string)Jdate::toSql($jy . '/12/' . Jdate::monthLength($jy, 12)));
        }
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        return [$jy, $from, $to, Jdate::fromSql($from), Jdate::fromSql($to)];
    }

    private function years(): array
    {
        $min = (string)(DB::value("SELECT MIN(paid_on) FROM {payments} WHERE status = 'ok'") ?? today_sql());
        $y0 = Jdate::parts($min)[0];
        $y1 = Jdate::parts(today_sql())[0];
        return range($y1, min($y0, $y1));
    }

    /** 12 Jalali months of a year with income (payments), billed (charges due) and payment count. */
    private function monthly(int $jy): array
    {
        $start = (string)Jdate::toSql($jy . '/01/01');
        $end = (string)Jdate::toSql($jy . '/12/' . Jdate::monthLength($jy, 12));
        $pay = DB::all("SELECT paid_on, amount FROM {payments} WHERE status = 'ok' AND paid_on BETWEEN ? AND ?", [$start, $end]);
        $chg = DB::all("SELECT due_date, amount - discount AS net FROM {charges} WHERE status = 'open' AND due_date BETWEEN ? AND ?", [$start, $end]);
        $out = [];
        for ($m = 1; $m <= 12; $m++) {
            $out[$m] = ['month' => $m, 'label' => Jdate::MONTHS[$m] . ' ' . $jy, 'short' => Jdate::MONTHS[$m], 'income' => 0, 'billed' => 0, 'count' => 0];
        }
        foreach ($pay as $p) {
            $m = Jdate::parts($p['paid_on'])[1];
            $out[$m]['income'] += (int)$p['amount'];
            $out[$m]['count']++;
        }
        foreach ($chg as $c) {
            $m = Jdate::parts($c['due_date'])[1];
            $out[$m]['billed'] += (int)$c['net'];
        }
        return array_values($out);
    }

    private function bySport(string $from, string $to): array
    {
        return DB::all(
            "SELECT COALESCE(s.name, 'سایر / بدون کلاس') AS name, SUM(al.amount) AS income
             FROM {payment_allocations} al
             JOIN {payments} p ON p.id = al.payment_id AND p.status = 'ok' AND p.paid_on BETWEEN ? AND ?
             JOIN {charges} c ON c.id = al.charge_id
             LEFT JOIN {classes} cl ON cl.id = c.class_id LEFT JOIN {sports} s ON s.id = cl.sport_id
             GROUP BY s.id, s.name ORDER BY income DESC",
            [$from, $to]
        );
    }

    private function byClass(string $from, string $to): array
    {
        return DB::all(
            "SELECT COALESCE(cl.title, 'سایر / بدهی دستی') AS title, s.name AS sport, SUM(al.amount) AS income
             FROM {payment_allocations} al
             JOIN {payments} p ON p.id = al.payment_id AND p.status = 'ok' AND p.paid_on BETWEEN ? AND ?
             JOIN {charges} c ON c.id = al.charge_id
             LEFT JOIN {classes} cl ON cl.id = c.class_id LEFT JOIN {sports} s ON s.id = cl.sport_id
             GROUP BY cl.id, cl.title, s.name ORDER BY income DESC",
            [$from, $to]
        );
    }

    /** Money received in the range that is not (yet) matched to any charge: credit/prepayment. */
    private function unallocated(string $from, string $to): int
    {
        return (int)DB::value(
            "SELECT COALESCE(SUM(p.amount - COALESCE(a.s, 0)), 0) FROM {payments} p
             LEFT JOIN (SELECT payment_id, SUM(amount) AS s FROM {payment_allocations} GROUP BY payment_id) a ON a.payment_id = p.id
             WHERE p.status = 'ok' AND p.paid_on BETWEEN ? AND ?",
            [$from, $to]
        );
    }
}
