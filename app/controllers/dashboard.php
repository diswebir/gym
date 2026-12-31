<?php
/**
 * داشبورد اصلی
 */

function handle_dashboard()
{
    require_login();

    $totalAthletes = (int) db_val("SELECT COUNT(*) FROM athletes WHERE status = 'active'", array(), 0);
    $totalClasses = (int) db_val("SELECT COUNT(*) FROM classes WHERE status IN ('active','planned')", array(), 0);
    $totalCoaches = (int) db_val("SELECT COUNT(*) FROM coaches WHERE is_active = 1", array(), 0);
    $totalSports = (int) db_val("SELECT COUNT(*) FROM sports WHERE is_active = 1", array(), 0);
    $totalEnrollments = (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE status = 'active'", array(), 0);
    $monthIncome = (float) db_val(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE paid_at >= ?",
        array(date('Y-m-01')),
        0
    );

    $today = today_dow();
    $allClasses = db_all(
        "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full,
                (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id = c.id AND ce.status = 'active') AS enrolled_count
         FROM classes c
         LEFT JOIN sports s ON s.id = c.sport_id
         LEFT JOIN coaches co ON co.id = c.coach_id
         WHERE c.status IN ('active','planned')
         ORDER BY c.start_time"
    );

    $weekGrid = array();
    for ($d = 0; $d <= 6; $d++) {
        $weekGrid[$d] = array();
    }
    $todayClasses = array();
    foreach ($allClasses as $c) {
        $days = normalize_days($c['days_of_week']);
        foreach ($days as $d) {
            if (isset($weekGrid[$d])) {
                $weekGrid[$d][] = $c;
            }
        }
        if (in_array($today, $days, true)) {
            $todayClasses[] = $c;
        }
    }

    $recentEnrollments = db_all(
        "SELECT ce.id, ce.enrolled_at, ce.status, a.first_name, a.last_name, c.title AS class_title
         FROM class_enrollments ce
         JOIN athletes a ON a.id = ce.athlete_id
         JOIN classes c ON c.id = ce.class_id
         ORDER BY ce.id DESC LIMIT 8"
    );

    $newAthletes = db_all("SELECT * FROM athletes ORDER BY id DESC LIMIT 6");

    $sportStats = db_all(
        "SELECT s.id, s.name, COUNT(DISTINCT ce.athlete_id) AS athletes_count
         FROM sports s
         LEFT JOIN classes c ON c.sport_id = s.id
         LEFT JOIN class_enrollments ce ON ce.class_id = c.id AND ce.status = 'active'
         WHERE s.is_active = 1
         GROUP BY s.id, s.name
         ORDER BY athletes_count DESC"
    );
    $maxSportCount = 1;
    foreach ($sportStats as $row) {
        if ((int) $row['athletes_count'] > $maxSportCount) {
            $maxSportCount = (int) $row['athletes_count'];
        }
    }

    $almostFull = array();
    foreach ($allClasses as $c) {
        $cap = (int) $c['capacity'];
        $en = (int) $c['enrolled_count'];
        if ($cap > 0 && $en >= $cap * 0.85) {
            $almostFull[] = array('class' => $c, 'percent' => min(100, (int) round($en / $cap * 100)));
        }
    }

    $isDemo = ((int) db_val("SELECT COUNT(*) FROM athletes WHERE phone LIKE '0913000000%'", array(), 0)) >= 6;

    view('dashboard/index', array(
        'pageTitle' => 'داشبورد',
        'pageSub' => 'خلاصه وضعیت باشگاه',
        'totalAthletes' => $totalAthletes,
        'totalClasses' => $totalClasses,
        'totalCoaches' => $totalCoaches,
        'totalSports' => $totalSports,
        'totalEnrollments' => $totalEnrollments,
        'monthIncome' => $monthIncome,
        'weekGrid' => $weekGrid,
        'today' => $today,
        'todayClasses' => $todayClasses,
        'recentEnrollments' => $recentEnrollments,
        'newAthletes' => $newAthletes,
        'sportStats' => $sportStats,
        'maxSportCount' => $maxSportCount,
        'almostFull' => $almostFull,
        'isDemo' => $isDemo,
    ));
}
