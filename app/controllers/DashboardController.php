<?php
declare(strict_types=1);

final class DashboardController
{
    public function index(): void
    {
        $today = today_sql();
        $dayBit = 1 << Jdate::weekdayIndex($today);
        $coachId = Auth::coachId();
        $admin = Auth::isAdmin();

        // Scope: admin sees the whole club, a coach sees only their own classes.
        $classScope = $admin ? '' : ' AND c.coach_id = :coach';
        $params = $admin ? [] : ['coach' => $coachId];

        $stats = [];
        if ($admin) {
            $stats['athletes'] = (int)DB::value('SELECT COUNT(*) FROM {athletes} WHERE is_active = 1');
            $stats['classes'] = (int)DB::value('SELECT COUNT(*) FROM {classes} WHERE is_active = 1');
            $stats['coaches'] = (int)DB::value('SELECT COUNT(*) FROM {coaches} WHERE is_active = 1');
            $stats['sports'] = (int)DB::value('SELECT COUNT(*) FROM {sports} WHERE is_active = 1');
        } else {
            $stats['classes'] = (int)DB::value('SELECT COUNT(*) FROM {classes} c WHERE c.is_active = 1' . $classScope, $params);
            $stats['athletes'] = (int)DB::value(
                "SELECT COUNT(DISTINCT e.athlete_id) FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id
                 WHERE e.status = 'active'" . $classScope,
                $params
            );
        }
        $stats['enrollments'] = (int)DB::value(
            "SELECT COUNT(*) FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE e.status = 'active'" . $classScope,
            $params
        );

        $todayClasses = DB::all(
            "SELECT c.*, s.name AS sport_name, co.full_name AS coach_name,
                    (SELECT COUNT(*) FROM {enrollments} e WHERE e.class_id = c.id AND e.status = 'active') AS enrolled,
                    (SELECT COUNT(*) FROM {attendance} a WHERE a.class_id = c.id AND a.session_date = :today) AS marked,
                    (SELECT sc.reason FROM {session_cancellations} sc WHERE sc.session_date = :today2 AND (sc.class_id = c.id OR sc.class_id IS NULL) ORDER BY sc.class_id IS NULL LIMIT 1) AS cancelled
             FROM {classes} c
             JOIN {sports} s ON s.id = c.sport_id
             LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE c.is_active = 1 AND (c.days_mask & :bit) > 0" . $classScope . '
             ORDER BY c.start_time',
            array_merge($params, ['today' => $today, 'today2' => $today, 'bit' => $dayBit])
        );

        $recent = DB::all(
            "SELECT e.id, e.start_date, e.created_at, a.id AS athlete_id, a.first_name, a.last_name, c.title AS class_title, c.id AS class_id
             FROM {enrollments} e
             JOIN {athletes} a ON a.id = e.athlete_id
             JOIN {classes} c ON c.id = e.class_id
             WHERE 1 = 1" . $classScope . '
             ORDER BY e.created_at DESC, e.id DESC LIMIT 8',
            $params
        );

        // Attendance trend: last 14 days, present(+late) vs recorded, in the same scope.
        $from = date('Y-m-d', strtotime('-13 days'));
        $attRows = DB::all(
            "SELECT t.session_date, SUM(t.status IN ('present','late')) AS present, COUNT(*) AS total
             FROM {attendance} t JOIN {classes} c ON c.id = t.class_id
             WHERE t.session_date >= :from" . $classScope . ' GROUP BY t.session_date',
            array_merge($params, ['from' => $from])
        );
        $attMap = [];
        foreach ($attRows as $r) {
            $attMap[$r['session_date']] = [(int)$r['present'], (int)$r['total']];
        }
        $attTrend = [];
        $attPresent = 0;
        $attTotal = 0;
        for ($i = 13; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            [$pr, $tot] = $attMap[$d] ?? [0, 0];
            $attTrend[] = [$d, $pr, $tot];
            $attPresent += $pr;
            $attTotal += $tot;
        }

        $finance = null;
        if ($admin) {
            $finance = Ledger::kpis();
            $finance['debtors'] = Ledger::debtors(5);
            $finance['daily'] = Ledger::dailyIncome(30);
            $finance['expiring'] = Membership::expiringSoon(6);
            $finance['online_today'] = DB::one("SELECT COUNT(*) AS n, COALESCE(SUM(amount), 0) AS s FROM {gateway_transactions} WHERE status = 'paid' AND verified_at >= ?", [today_sql() . ' 00:00:00']);
            $finance['checkins_today'] = (int)DB::value("SELECT COUNT(*) FROM {checkins} WHERE check_date = ? AND status = 'ok'", [today_sql()]);
        }

        if (!$admin && $coachId > 0) {
            // v3: a coach sees who owes money among THEIR athletes (read-only, no club totals).
            $finance = ['debtors' => Ledger::debtors(6, $coachId)];
        }

        view('dashboard/index', [
            'noMobile' => $admin ? (int)DB::value("SELECT COUNT(*) FROM {athletes} WHERE is_active = 1 AND (mobile IS NULL OR mobile = '')") : 0,
            'birthdays' => self::birthdays($admin ? 0 : $coachId, $admin),
            'attTrend' => $attTrend, 'attRate' => $attTotal ? (int)round($attPresent * 100 / $attTotal) : null,
            'finance' => $finance, 'activity' => $admin ? Activity::recent(7) : [],
            'title' => t('nav.dashboard'),
            'nav' => 'dashboard',
            'stats' => $stats,
            'todayClasses' => $todayClasses,
            'recent' => $recent,
            'todayIdx' => Jdate::weekdayIndex($today),
            'admin' => $admin,
            'noCoachLink' => !$admin && $coachId === 0,
        ]);
    }

    /**
     * Active athletes whose (Jalali) birthday falls in the next 7 days, today first.
     * Coaches only see their own athletes. @return array<int, array> with 'days' (0 = today) and 'age'
     */
    public static function birthdays(int $coachId, bool $admin, int $days = 7): array
    {
        if (!$admin && $coachId <= 0) {
            return [];
        }
        $scope = $admin ? '' : " AND a.id IN (SELECT e.athlete_id FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE e.status = 'active' AND c.coach_id = :coach)";
        $rows = DB::all(
            'SELECT a.id, a.first_name, a.last_name, a.birth_date, a.photo, a.mobile FROM {athletes} a
             WHERE a.is_active = 1 AND a.birth_date IS NOT NULL' . $scope . ' LIMIT 5000',
            $admin ? [] : ['coach' => $coachId]
        );
        $upcoming = [];
        for ($i = 0; $i < $days; $i++) {
            $d = date('Y-m-d', strtotime("+$i days"));
            [$jy, $jm, $jd] = Jdate::parts($d);
            $upcoming[sprintf('%02d-%02d', $jm, $jd)] = [$i, $d, $jy];
            // Esfand 30 birthdays are celebrated on Esfand 29 in common years.
            if ($jm === 12 && $jd === 29 && !Jdate::isLeap($jy)) {
                $upcoming['12-30'] = [$i, $d, $jy];
            }
        }
        $out = [];
        foreach ($rows as $r) {
            [$by, $bm, $bd] = Jdate::parts($r['birth_date']);
            $k = sprintf('%02d-%02d', $bm, $bd);
            if (isset($upcoming[$k])) {
                [$i, $d, $jy] = $upcoming[$k];
                $r['days'] = $i;
                $r['on'] = $d;
                $r['age'] = $jy - $by;
                $out[] = $r;
            }
        }
        usort($out, static fn($x, $y) => [$x['days'], $x['last_name']] <=> [$y['days'], $y['last_name']]);
        return array_slice($out, 0, 12);
    }
}
