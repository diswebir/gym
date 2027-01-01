<?php
declare(strict_types=1);

/**
 * Reports & analytics (v4, ADR-017). Read-only aggregate queries over the existing tables; no
 * derived tables to keep in sync. Periods are Jalali months. Definitions (shown in the UI too):
 *  - session held: a (class, date) that has at least one attendance record;
 *  - attendance rate: present + late / all records;
 *  - active athlete in a month: an enrollment (not cancelled) or a membership overlapping the
 *    month, or any attendance / check-in in it; churned in month M: active in M-1, not in M;
 *  - revenue: payments ALLOCATED (FIFO) to charges, by the payment date — the same basis as the
 *    v2 income report; unallocated money is credit (prepayment);
 *  - coach pay: per session held x rate, or percent of revenue allocated to the coach's classes.
 */
final class Analytics
{
    /** Last $n Jalali months ending with the current one (oldest first): [[start, end, label], ...]. */
    public static function months(int $n = 12, ?string $upto = null): array
    {
        $out = [];
        $d = $upto ?? today_sql();
        for ($i = 0; $i < $n; $i++) {
            [$s, $e] = Jdate::monthBounds($d);
            $out[] = [$s, $e, Jdate::monthLabel($s)];
            $d = date('Y-m-d', strtotime($s . ' -1 day'));
        }
        return array_reverse($out);
    }

    /** Month bounds from a Jalali "1405/07" style key (or the current month). @return array{0:string,1:string,2:string} */
    public static function monthFromKey(string $key): array
    {
        if (preg_match('~^(\d{4})/(\d{1,2})$~', to_latin_digits($key), $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12) {
            $sql = Jdate::toSql($m[1] . '/' . $m[2] . '/01');
            if ($sql !== null) {
                [$s, $e] = Jdate::monthBounds($sql);
                return [$s, $e, Jdate::monthLabel($s)];
            }
        }
        [$s, $e] = Jdate::monthBounds(today_sql());
        return [$s, $e, Jdate::monthLabel($s)];
    }

    public static function monthKey(string $sqlDate): string
    {
        [$y, $m] = Jdate::parts($sqlDate);
        return $y . '/' . str_pad((string)$m, 2, '0', STR_PAD_LEFT);
    }

    /** Attendance per class in a range. */
    public static function attendanceByClass(string $from, string $to): array
    {
        $rows = DB::all(
            "SELECT c.id, c.title, s.name AS sport_name, co.id AS coach_id, co.full_name AS coach_name,
                    COUNT(DISTINCT t.session_date) AS sessions, COUNT(t.id) AS records,
                    COALESCE(SUM(t.status IN ('present','late')), 0) AS present, COALESCE(SUM(t.status = 'absent'), 0) AS absent
             FROM {classes} c JOIN {sports} s ON s.id = c.sport_id LEFT JOIN {coaches} co ON co.id = c.coach_id
             LEFT JOIN {attendance} t ON t.class_id = c.id AND t.session_date BETWEEN :f AND :t
             GROUP BY c.id, c.title, s.name, co.id, co.full_name
             HAVING records > 0 OR MAX(c.is_active) = 1
             ORDER BY c.title",
            ['f' => $from, 't' => $to]
        );
        foreach ($rows as &$r) {
            foreach (['sessions', 'records', 'present', 'absent'] as $k) {
                $r[$k] = (int)$r[$k];
            }
            $r['rate'] = $r['records'] ? (int)round($r['present'] * 100 / $r['records']) : null;
        }
        return $rows;
    }

    /** The same, rolled up per coach. */
    public static function attendanceByCoach(string $from, string $to): array
    {
        $out = [];
        foreach (self::attendanceByClass($from, $to) as $r) {
            $k = (int)($r['coach_id'] ?? 0);
            $out[$k] = $out[$k] ?? ['coach_id' => $k, 'coach_name' => $r['coach_name'] ?? 'بدون مربی', 'classes' => 0, 'sessions' => 0, 'records' => 0, 'present' => 0];
            $out[$k]['classes']++;
            $out[$k]['sessions'] += $r['sessions'];
            $out[$k]['records'] += $r['records'];
            $out[$k]['present'] += $r['present'];
        }
        foreach ($out as &$o) {
            $o['rate'] = $o['records'] ? (int)round($o['present'] * 100 / $o['records']) : null;
        }
        unset($o);
        usort($out, static fn($a, $b) => strcmp((string)$a['coach_name'], (string)$b['coach_name']));
        return $out;
    }

    /** Set of athlete ids active in [s, e]. @return array<int, true> */
    private static function activeIds(string $s, string $e): array
    {
        $ids = [];
        $sets = [
            ["SELECT DISTINCT athlete_id FROM {enrollments} WHERE status <> 'cancelled' AND start_date <= ? AND (end_date IS NULL OR end_date >= ?)", [$e, $s]],
            ["SELECT DISTINCT athlete_id FROM {memberships} WHERE status = 'active' AND start_date <= ? AND end_date >= ?", [$e, $s]],
            ['SELECT DISTINCT athlete_id FROM {attendance} WHERE session_date BETWEEN ? AND ?', [$s, $e]],
            ["SELECT DISTINCT athlete_id FROM {checkins} WHERE status = 'ok' AND check_date BETWEEN ? AND ?", [$s, $e]],
        ];
        foreach ($sets as [$sql, $p]) {
            foreach (DB::all($sql, $p) as $r) {
                $ids[(int)$r['athlete_id']] = true;
            }
        }
        return $ids;
    }

    /** Active / new / churned athletes per month (oldest first). */
    public static function members(int $n = 12): array
    {
        $months = self::months($n + 1);
        $prev = null;
        $out = [];
        foreach ($months as $i => [$s, $e, $label]) {
            $active = self::activeIds($s, $e);
            if ($i > 0) {
                $churned = $prev === null ? 0 : count(array_diff_key($prev, $active));
                $new = (int)DB::value('SELECT COUNT(*) FROM {athletes} WHERE created_at BETWEEN ? AND ?', [$s . ' 00:00:00', $e . ' 23:59:59']);
                $out[] = ['start' => $s, 'end' => $e, 'label' => $label, 'active' => count($active), 'new' => $new, 'churned' => $churned,
                    'current' => $e >= today_sql()];
            }
            $prev = $active;
        }
        return $out;
    }

    /**
     * Revenue by source (class / plan / other) for payments dated in the range.
     * @return array{rows:array, allocated:int, received:int, credit:int}
     */
    public static function revenue(string $from, string $to): array
    {
        $rows = DB::all(
            "SELECT CASE WHEN ch.membership_id IS NOT NULL OR ch.kind = 'plan' THEN 'plan' WHEN ch.class_id IS NOT NULL THEN 'class' ELSE 'other' END AS src,
                    COALESCE(pl.id, cl.id, 0) AS ref_id,
                    COALESCE(MAX(pl.title), MAX(m.title), MAX(cl.title), 'سایر (دستی)') AS name,
                    SUM(al.amount) AS amount, COUNT(DISTINCT ch.athlete_id) AS payers
             FROM {payment_allocations} al
             JOIN {payments} p ON p.id = al.payment_id AND p.status = 'ok' AND p.paid_on BETWEEN :f AND :t
             JOIN {charges} ch ON ch.id = al.charge_id
             LEFT JOIN {memberships} m ON m.id = ch.membership_id
             LEFT JOIN {plans} pl ON pl.id = m.plan_id
             LEFT JOIN {classes} cl ON cl.id = ch.class_id
             GROUP BY src, ref_id
             ORDER BY amount DESC",
            ['f' => $from, 't' => $to]
        );
        $allocated = 0;
        foreach ($rows as &$r) {
            $r['amount'] = (int)$r['amount'];
            $r['payers'] = (int)$r['payers'];
            $allocated += $r['amount'];
        }
        unset($r);
        $received = (int)DB::value("SELECT COALESCE(SUM(amount), 0) FROM {payments} WHERE status = 'ok' AND paid_on BETWEEN ? AND ?", [$from, $to]);
        $online = (int)DB::value("SELECT COALESCE(SUM(amount), 0) FROM {payments} WHERE status = 'ok' AND method = 'online' AND paid_on BETWEEN ? AND ?", [$from, $to]);
        return ['rows' => $rows, 'allocated' => $allocated, 'received' => $received, 'credit' => max(0, $received - $allocated), 'online' => $online];
    }

    /** Revenue per month split by class / plan / other (oldest first). */
    public static function revenueTrend(int $n = 6): array
    {
        $out = [];
        foreach (self::months($n) as [$s, $e, $label]) {
            $r = self::revenue($s, $e);
            $by = ['class' => 0, 'plan' => 0, 'other' => 0];
            foreach ($r['rows'] as $row) {
                $by[$row['src']] += $row['amount'];
            }
            $out[] = ['label' => $label, 'start' => $s, 'received' => $r['received']] + $by;
        }
        return $out;
    }

    /**
     * Coach payroll for one month. Rows per coach: sessions held, attendance, revenue of their classes,
     * pay by their pay settings. With $coachId, also the per-class breakdown.
     */
    public static function payroll(string $from, string $to, int $coachId = 0): array
    {
        $where = $coachId ? 'WHERE co.id = :coach' : '';
        $params = ['f' => $from, 't' => $to, 'f2' => $from, 't2' => $to, 'f3' => $from, 't3' => $to];
        if ($coachId) {
            $params['coach'] = $coachId;
        }
        $rows = DB::all(
            "SELECT co.id AS coach_id, co.full_name, co.pay_mode, co.pay_rate, c.id AS class_id, c.title,
                    (SELECT COUNT(DISTINCT t.session_date) FROM {attendance} t WHERE t.class_id = c.id AND t.session_date BETWEEN :f AND :t) AS sessions,
                    (SELECT COALESCE(SUM(t.status IN ('present','late')), 0) FROM {attendance} t WHERE t.class_id = c.id AND t.session_date BETWEEN :f2 AND :t2) AS present,
                    (SELECT COALESCE(SUM(al.amount), 0) FROM {payment_allocations} al JOIN {payments} p ON p.id = al.payment_id AND p.status = 'ok'
                       JOIN {charges} ch ON ch.id = al.charge_id WHERE ch.class_id = c.id AND p.paid_on BETWEEN :f3 AND :t3) AS revenue
             FROM {coaches} co LEFT JOIN {classes} c ON c.coach_id = co.id
             $where
             ORDER BY co.full_name, c.title",
            $params
        );
        $out = [];
        foreach ($rows as $r) {
            $k = (int)$r['coach_id'];
            $out[$k] = $out[$k] ?? ['coach_id' => $k, 'full_name' => $r['full_name'], 'pay_mode' => $r['pay_mode'], 'pay_rate' => (int)$r['pay_rate'],
                'sessions' => 0, 'present' => 0, 'revenue' => 0, 'classes' => []];
            if ($r['class_id'] !== null) {
                $c = ['class_id' => (int)$r['class_id'], 'title' => $r['title'], 'sessions' => (int)$r['sessions'], 'present' => (int)$r['present'], 'revenue' => (int)$r['revenue']];
                $c['pay'] = self::pay($r['pay_mode'], (int)$r['pay_rate'], $c['sessions'], $c['revenue']);
                $out[$k]['classes'][] = $c;
                $out[$k]['sessions'] += $c['sessions'];
                $out[$k]['present'] += $c['present'];
                $out[$k]['revenue'] += $c['revenue'];
            }
        }
        foreach ($out as &$o) {
            $o['pay'] = self::pay($o['pay_mode'], $o['pay_rate'], $o['sessions'], $o['revenue']);
        }
        unset($o);
        return array_values($out);
    }

    public static function pay(string $mode, int $rate, int $sessions, int $revenue): int
    {
        if ($mode === 'session') {
            return $sessions * max(0, $rate);
        }
        if ($mode === 'percent') {
            return (int)floor($revenue * max(0, min(100, $rate)) / 100);
        }
        return 0;
    }
}
