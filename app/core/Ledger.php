<?php
declare(strict_types=1);

/**
 * Tuition & payments domain logic (ADR-008).
 *
 * Model: an athlete-level ledger. Charges (debits) come from enrollments (tuition) or are added
 * by hand; payments (credits) are recorded per athlete. Payments are allocated to open charges
 * FIFO by due date, so every charge has a paid / partial / unpaid / overdue state and income can
 * be reported per class and sport. Allocation is fully recomputed for the athlete after every
 * change (deterministic and idempotent), under a row lock on the athlete.
 *
 * Nothing financial is deleted: charges and payments are voided, with who/when.
 */
final class Ledger
{
    public const METHODS = ['cash', 'card', 'transfer', 'other'];
    public const MAX_AMOUNT = 2000000000; // fits signed INT; ~2 billion Toman
    /** Prefix of void reasons written by the system itself; such cycles may be re-opened automatically. */
    public const AUTO_VOID = 'خودکار: ';

    /** Net amount of a charge row. */
    public static function net(array $c): int
    {
        return max(0, (int)$c['amount'] - (int)$c['discount']);
    }

    /** Day from which tuition is billed (see migration 002). */
    public static function billingStart(): string
    {
        $v = (string)setting('billing_start', '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : today_sql();
    }

    // ------------------------------------------------------------------ generation

    /**
     * Create every tuition charge that is due up to $upto for active/ended enrollments
     * (optionally only for one athlete or one enrollment). Idempotent thanks to
     * UNIQUE(enrollment_id, period_start). Returns the number of charges created.
     */
    public static function generateDue(?int $athleteId = null, ?int $enrollmentId = null, ?string $upto = null): int
    {
        $upto = $upto ?? today_sql();
        $where = "e.status IN ('active','ended') AND c.fee IS NOT NULL AND c.fee > 0 AND c.fee_period IS NOT NULL AND e.start_date <= :upto";
        $params = ['upto' => $upto];
        if ($athleteId) {
            $where .= ' AND e.athlete_id = :ath';
            $params['ath'] = $athleteId;
        }
        if ($enrollmentId) {
            $where .= ' AND e.id = :enr';
            $params['enr'] = $enrollmentId;
        }
        $rows = DB::all(
            "SELECT e.id, e.athlete_id, e.class_id, e.start_date, e.end_date, e.discount_pct,
                    c.title, c.fee, c.fee_period
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE $where",
            $params
        );
        $from = self::billingStart();
        $created = 0;
        $touched = [];
        foreach ($rows as $r) {
            $n = 0;
            foreach (self::cycles($r, $from, $upto) as $cy) {
                $amount = (int)$r['fee'] * ($cy['qty'] ?? 1);
                $discount = intdiv($amount * min(100, (int)$r['discount_pct']) + 50, 100);
                $st = DB::run(
                    'INSERT INTO {charges} (athlete_id, enrollment_id, class_id, kind, title, period_start, period_end, amount, discount, due_date, status, created_at)
                     VALUES (?, ?, ?, \'tuition\', ?, ?, ?, ?, ?, ?, \'open\', ?)
                     ON DUPLICATE KEY UPDATE
                       amount = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', VALUES(amount), amount),
                       discount = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', VALUES(discount), discount),
                       period_end = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', VALUES(period_end), period_end),
                       voided_by = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', NULL, voided_by),
                       voided_at = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', NULL, voided_at),
                       void_reason = IF(status = \'void\' AND void_reason LIKE \'' . self::AUTO_VOID . '%\', NULL, void_reason),
                       status = IF(status = \'void\' AND voided_at IS NULL AND voided_by IS NULL AND void_reason IS NULL, \'open\', status)',
                    [(int)$r['athlete_id'], (int)$r['id'], (int)$r['class_id'], mb_substr($cy['title'], 0, 190),
                     $cy['start'], $cy['end'], $amount, $discount, $cy['start'], now_sql()]
                );
                // rowCount: 1 = new cycle, 2 = a cycle the system had voided itself was re-opened
                // (e.g. enrollment dates changed back), 0 = already billed or voided by a person.
                if ($st->rowCount() >= 1) {
                    $n++;
                }
            }
            if ($n) {
                $created += $n;
                $touched[(int)$r['athlete_id']] = true;
            }
        }
        foreach (array_keys($touched) as $aid) {
            self::reallocate($aid);
        }
        return $created;
    }

    /**
     * Billing cycles of one enrollment between max(start, billing_start) and min(end, upto).
     * @return array<int, array{start:string,end:?string,title:string}>
     */
    public static function cycles(array $r, string $billingStart, string $upto): array
    {
        $start = (string)$r['start_date'];
        $last = $r['end_date'] && $r['end_date'] < $upto ? (string)$r['end_date'] : $upto;
        if ($start > $last) {
            return [];
        }
        $title = (string)$r['title'];
        $out = [];
        switch ($r['fee_period']) {
            case 'monthly':
                $anchor = Jdate::parts($start)[2];
                for ($k = 0; $k < 600; $k++) {
                    $cs = Jdate::addMonths($start, $k, $anchor);
                    if ($cs > $last) {
                        break;
                    }
                    if ($cs < $billingStart) {
                        continue;
                    }
                    $next = Jdate::addMonths($start, $k + 1, $anchor);
                    $out[] = ['start' => $cs, 'end' => date('Y-m-d', strtotime($next . ' -1 day')),
                        'title' => 'شهریه ' . $title . ' — ' . fa(Jdate::monthLabel($cs))];
                }
                break;
            case 'term':
            case 'once':
                if ($start >= $billingStart) {
                    $out[] = ['start' => $start, 'end' => $r['end_date'] ?: null,
                        'title' => ($r['fee_period'] === 'term' ? 'شهریه دوره ' : 'هزینه ثبت‌نام ') . $title];
                }
                break;
            case 'session':
                $from = max($start, $billingStart);
                $sessions = DB::all(
                    "SELECT t.session_date FROM {attendance} t WHERE t.class_id = ? AND t.athlete_id = ? AND t.status IN ('present','late')
                     AND t.session_date BETWEEN ? AND ?
                     AND NOT EXISTS (SELECT 1 FROM {session_cancellations} sc WHERE sc.session_date = t.session_date AND (sc.class_id = t.class_id OR sc.class_id IS NULL))
                     ORDER BY t.session_date",
                    [(int)$r['class_id'], (int)$r['athlete_id'], $from, $last]
                );
                foreach ($sessions as $s) {
                    $out[] = ['start' => $s['session_date'], 'end' => $s['session_date'],
                        'title' => 'جلسه ' . $title . ' — ' . fa(Jdate::fromSql($s['session_date']))];
                }
                break;
        }
        return $out;
    }

    // ------------------------------------------------------------------ allocation

    /** Recompute FIFO allocation of an athlete's payments to their open charges. */
    public static function reallocate(int $athleteId): void
    {
        $run = static function () use ($athleteId): void {
            DB::value('SELECT id FROM {athletes} WHERE id = ? FOR UPDATE', [$athleteId]);
            DB::run('DELETE al FROM {payment_allocations} al JOIN {payments} p ON p.id = al.payment_id WHERE p.athlete_id = ?', [$athleteId]);
            $charges = DB::all(
                "SELECT id, amount, discount FROM {charges} WHERE athlete_id = ? AND status = 'open' ORDER BY due_date, id",
                [$athleteId]
            );
            $payments = DB::all(
                "SELECT id, amount FROM {payments} WHERE athlete_id = ? AND status = 'ok' ORDER BY paid_on, id",
                [$athleteId]
            );
            $ci = 0;
            $left = $charges ? self::net($charges[0]) : 0;
            foreach ($payments as $p) {
                $avail = (int)$p['amount'];
                while ($avail > 0 && $ci < count($charges)) {
                    if ($left <= 0) {
                        $ci++;
                        $left = $ci < count($charges) ? self::net($charges[$ci]) : 0;
                        continue;
                    }
                    $take = min($avail, $left);
                    DB::run('INSERT INTO {payment_allocations} (payment_id, charge_id, amount) VALUES (?, ?, ?)',
                        [(int)$p['id'], (int)$charges[$ci]['id'], $take]);
                    $avail -= $take;
                    $left -= $take;
                }
            }
        };
        if (DB::pdo()->inTransaction()) {
            $run();
        } else {
            DB::transaction($run);
        }
    }

    // ------------------------------------------------------------------ adjustments (v3)

    /**
     * Open tuition charges of an enrollment (or of every enrollment of a class) that belong to the
     * current or an upcoming period (period end, or due date, on/after $from) and are not fully paid.
     * These are the only charges v3 ever rewrites automatically; settled and past charges are history.
     * @return array<int, array> rows with id, athlete_id, enrollment_id, amount, discount, paid, discount_pct, period_start
     */
    public static function adjustable(?int $enrollmentId, ?int $classId = null, ?string $from = null, bool $onlyUnpaid = false): array
    {
        $where = "ch.status = 'open' AND ch.kind = 'tuition' AND COALESCE(ch.period_end, ch.due_date) >= :from";
        $params = ['from' => $from ?? today_sql()];
        if ($enrollmentId) {
            $where .= ' AND ch.enrollment_id = :enr';
            $params['enr'] = $enrollmentId;
        }
        if ($classId) {
            $where .= ' AND ch.class_id = :cls';
            $params['cls'] = $classId;
        }
        $rows = DB::all(
            "SELECT ch.id, ch.athlete_id, ch.enrollment_id, ch.amount, ch.discount, ch.period_start, ch.period_end, ch.title,
                    COALESCE(e.discount_pct, 0) AS discount_pct,
                    COALESCE((SELECT SUM(al.amount) FROM {payment_allocations} al WHERE al.charge_id = ch.id), 0) AS paid
             FROM {charges} ch LEFT JOIN {enrollments} e ON e.id = ch.enrollment_id
             WHERE $where ORDER BY ch.due_date, ch.id",
            $params
        );
        return array_values(array_filter($rows, static function ($r) use ($onlyUnpaid) {
            $paid = (int)$r['paid'];
            return $onlyUnpaid ? $paid === 0 : $paid < self::net($r);
        }));
    }

    /** Re-price adjustable charges: new base amount per cycle (null keeps it) and discount %. Returns count. */
    public static function reprice(array $charges, ?int $newAmount, ?int $pct = null): int
    {
        $n = 0;
        $touched = [];
        foreach ($charges as $c) {
            $amount = $newAmount ?? (int)$c['amount'];
            $p = $pct ?? (int)$c['discount_pct'];
            $discount = intdiv($amount * min(100, max(0, $p)) + 50, 100);
            if ($amount === (int)$c['amount'] && $discount === (int)$c['discount']) {
                continue;
            }
            DB::run("UPDATE {charges} SET amount = ?, discount = ? WHERE id = ? AND status = 'open'", [$amount, $discount, (int)$c['id']]);
            $touched[(int)$c['athlete_id']] = true;
            $n++;
        }
        foreach (array_keys($touched) as $aid) {
            self::reallocate($aid);
        }
        return $n;
    }

    /** Void charges (with a reason) and re-flow the athletes' payments. Returns count. */
    public static function voidCharges(array $ids, string $reason): int
    {
        $n = 0;
        $touched = [];
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $aid = DB::value("SELECT athlete_id FROM {charges} WHERE id = ? AND status = 'open'", [$id]);
            if ($aid === null) {
                continue;
            }
            DB::run("UPDATE {charges} SET status = 'void', voided_by = ?, voided_at = ?, void_reason = ? WHERE id = ? AND status = 'open'",
                [Auth::id() ?: null, now_sql(), mb_substr($reason, 0, 255), $id]);
            $touched[(int)$aid] = true;
            $n++;
        }
        foreach (array_keys($touched) as $aid) {
            self::reallocate($aid);
        }
        return $n;
    }

    /**
     * After an enrollment's dates change: void open tuition charges whose cycle no longer exists
     * under the new dates (money on them re-flows FIFO to the remaining charges), then issue the
     * cycles that are now due. Per-session charges follow attendance and are only voided when they
     * fall outside the new date range. @return array{voided:int, created:int}
     */
    public static function resyncEnrollment(int $enrollmentId): array
    {
        $r = DB::one(
            'SELECT e.id, e.athlete_id, e.class_id, e.start_date, e.end_date, e.discount_pct, e.status, c.title, c.fee, c.fee_period
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE e.id = ?',
            [$enrollmentId]
        );
        if (!$r) {
            return ['voided' => 0, 'created' => 0];
        }
        $open = DB::all("SELECT id, period_start FROM {charges} WHERE enrollment_id = ? AND kind = 'tuition' AND status = 'open'", [$enrollmentId]);
        $void = [];
        if ($r['fee_period'] === 'session') {
            foreach ($open as $c) {
                if ($c['period_start'] < $r['start_date'] || ($r['end_date'] && $c['period_start'] > $r['end_date'])) {
                    $void[] = (int)$c['id'];
                }
            }
        } else {
            $valid = [];
            if ((int)$r['fee'] > 0 && $r['fee_period']) {
                foreach (self::cycles($r, self::billingStart(), today_sql()) as $cy) {
                    $valid[$cy['start']] = true;
                }
            }
            foreach ($open as $c) {
                if (!isset($valid[(string)$c['period_start']])) {
                    $void[] = (int)$c['id'];
                }
            }
        }
        $voided = self::voidCharges($void, self::AUTO_VOID . 'تغییر تاریخ ثبت‌نام');
        $created = in_array($r['status'], ['active', 'ended'], true) ? self::generateDue((int)$r['athlete_id'], $enrollmentId) : 0;
        if ($voided && !$created) {
            self::reallocate((int)$r['athlete_id']);
        }
        return ['voided' => $voided, 'created' => $created];
    }

    // ------------------------------------------------------------------ reading

    /** Full statement of one athlete: charges (with paid/state), payments, totals. */
    public static function statement(int $athleteId): array
    {
        $today = today_sql();
        $charges = DB::all(
            "SELECT ch.*, COALESCE((SELECT SUM(al.amount) FROM {payment_allocations} al WHERE al.charge_id = ch.id), 0) AS paid,
                    u.full_name AS creator
             FROM {charges} ch LEFT JOIN {users} u ON u.id = ch.created_by
             WHERE ch.athlete_id = ? ORDER BY ch.due_date DESC, ch.id DESC",
            [$athleteId]
        );
        $billed = 0;
        $overdue = 0;
        foreach ($charges as &$c) {
            $net = self::net($c);
            $c['net'] = $net;
            $c['paid'] = (int)$c['paid'];
            $c['remaining'] = max(0, $net - $c['paid']);
            if ($c['status'] === 'void') {
                $c['state'] = 'void';
                continue;
            }
            $billed += $net;
            if ($c['remaining'] === 0) {
                $c['state'] = 'paid';
            } elseif ($c['due_date'] < $today) {
                $c['state'] = 'overdue';
                $overdue += $c['remaining'];
            } else {
                $c['state'] = $c['paid'] > 0 ? 'partial' : 'unpaid';
            }
            if ($c['state'] === 'overdue' && $c['paid'] > 0) {
                $c['partial'] = true;
            }
        }
        unset($c);
        $payments = DB::all(
            'SELECT p.*, u.full_name AS recorder FROM {payments} p LEFT JOIN {users} u ON u.id = p.recorded_by
             WHERE p.athlete_id = ? ORDER BY p.paid_on DESC, p.id DESC',
            [$athleteId]
        );
        $paid = 0;
        foreach ($payments as $p) {
            if ($p['status'] === 'ok') {
                $paid += (int)$p['amount'];
            }
        }
        return [
            'charges' => $charges, 'payments' => $payments,
            'billed' => $billed, 'paid' => $paid, 'balance' => $billed - $paid, 'overdue' => $overdue,
        ];
    }

    /** Balance (billed - paid) for a set of athletes, keyed by id. */
    public static function balances(array $athleteIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $athleteIds)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = DB::all(
            "SELECT a.id,
               COALESCE((SELECT SUM(c.amount - c.discount) FROM {charges} c WHERE c.athlete_id = a.id AND c.status = 'open'), 0)
             - COALESCE((SELECT SUM(p.amount) FROM {payments} p WHERE p.athlete_id = a.id AND p.status = 'ok'), 0) AS balance
             FROM {athletes} a WHERE a.id IN ($in)",
            $ids
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['id']] = (int)$r['balance'];
        }
        return $out;
    }

    /**
     * Athletes who owe money, biggest overdue first.
     * overdue = unpaid part of charges whose due date has passed.
     */
    public static function debtors(int $limit = 50, int $coachId = 0): array
    {
        // Coach scope (v3): only athletes actively enrolled in one of the coach's classes.
        $scope = $coachId > 0
            ? "AND a.id IN (SELECT e.athlete_id FROM {enrollments} e JOIN {classes} cl ON cl.id = e.class_id WHERE e.status = 'active' AND cl.coach_id = :coach)"
            : '';
        $params = ['today' => today_sql(), 'lim' => $limit];
        if ($coachId > 0) {
            $params['coach'] = $coachId;
        }
        $rows = DB::all(
            "SELECT a.id, a.first_name, a.last_name, a.mobile, a.photo,
                    COALESCE(ch.net, 0) AS billed, COALESCE(p.paid, 0) AS paid,
                    COALESCE(ch.net, 0) - COALESCE(p.paid, 0) AS balance,
                    COALESCE(od.overdue, 0) AS overdue, od.oldest_due
             FROM {athletes} a
             LEFT JOIN (SELECT athlete_id, SUM(amount - discount) AS net FROM {charges} WHERE status = 'open' GROUP BY athlete_id) ch ON ch.athlete_id = a.id
             LEFT JOIN (SELECT athlete_id, SUM(amount) AS paid FROM {payments} WHERE status = 'ok' GROUP BY athlete_id) p ON p.athlete_id = a.id
             LEFT JOIN (
                SELECT c.athlete_id, SUM(c.amount - c.discount - COALESCE(al.s, 0)) AS overdue, MIN(c.due_date) AS oldest_due
                FROM {charges} c LEFT JOIN (SELECT charge_id, SUM(amount) AS s FROM {payment_allocations} GROUP BY charge_id) al ON al.charge_id = c.id
                WHERE c.status = 'open' AND c.due_date < :today AND c.amount - c.discount > COALESCE(al.s, 0)
                GROUP BY c.athlete_id
             ) od ON od.athlete_id = a.id
             WHERE COALESCE(ch.net, 0) - COALESCE(p.paid, 0) > 0 $scope
             ORDER BY overdue DESC, balance DESC
             LIMIT :lim",
            $params
        );
        foreach ($rows as &$r) {
            foreach (['billed', 'paid', 'balance', 'overdue'] as $k) {
                $r[$k] = (int)$r[$k];
            }
        }
        return $rows;
    }

    /** Club-wide finance KPIs for the dashboard and finance overview. */
    public static function kpis(): array
    {
        [$mStart, $mEnd] = Jdate::monthBounds(today_sql());
        $prevEnd = date('Y-m-d', strtotime($mStart . ' -1 day'));
        [$pStart] = Jdate::monthBounds($prevEnd);
        $sum = static fn(string $a, string $b): int => (int)DB::value(
            "SELECT COALESCE(SUM(amount), 0) FROM {payments} WHERE status = 'ok' AND paid_on BETWEEN ? AND ?", [$a, $b]
        );
        $outstanding = (int)DB::value(
            "SELECT COALESCE((SELECT SUM(amount - discount) FROM {charges} WHERE status = 'open'), 0)
                  - COALESCE((SELECT SUM(amount) FROM {payments} WHERE status = 'ok'), 0)"
        );
        $overdueCount = (int)DB::value(
            "SELECT COUNT(DISTINCT c.athlete_id) FROM {charges} c
             LEFT JOIN (SELECT charge_id, SUM(amount) AS s FROM {payment_allocations} GROUP BY charge_id) al ON al.charge_id = c.id
             WHERE c.status = 'open' AND c.due_date < ? AND c.amount - c.discount > COALESCE(al.s, 0)",
            [today_sql()]
        );
        $overdueAmount = (int)DB::value(
            "SELECT COALESCE(SUM(c.amount - c.discount - COALESCE(al.s, 0)), 0) FROM {charges} c
             LEFT JOIN (SELECT charge_id, SUM(amount) AS s FROM {payment_allocations} GROUP BY charge_id) al ON al.charge_id = c.id
             WHERE c.status = 'open' AND c.due_date < ? AND c.amount - c.discount > COALESCE(al.s, 0)",
            [today_sql()]
        );
        return [
            'month_income' => $sum($mStart, $mEnd),
            'prev_income' => $sum($pStart, $prevEnd),
            'month_label' => Jdate::monthLabel(today_sql()),
            'outstanding' => max(0, $outstanding),
            'overdue_count' => $overdueCount,
            'overdue_amount' => $overdueAmount,
        ];
    }

    /** Daily income for the last $days days (oldest first): [[date, amount], ...]. */
    public static function dailyIncome(int $days = 30): array
    {
        $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
        $rows = DB::all(
            "SELECT paid_on, SUM(amount) AS s FROM {payments} WHERE status = 'ok' AND paid_on >= ? GROUP BY paid_on",
            [$from]
        );
        $map = array_column($rows, 's', 'paid_on');
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $out[] = [$d, (int)($map[$d] ?? 0)];
        }
        return $out;
    }
}
