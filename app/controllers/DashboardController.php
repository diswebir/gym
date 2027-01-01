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
                    (SELECT COUNT(*) FROM {attendance} a WHERE a.class_id = c.id AND a.session_date = :today) AS marked
             FROM {classes} c
             JOIN {sports} s ON s.id = c.sport_id
             LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE c.is_active = 1 AND (c.days_mask & :bit) > 0" . $classScope . '
             ORDER BY c.start_time',
            array_merge($params, ['today' => $today, 'bit' => $dayBit])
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
        }

        view('dashboard/index', [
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
}
