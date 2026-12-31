<?php
/**
 * کنترلر گزارش‌ها و خروجی CSV
 */

function report_tab()
{
    $tab = get_param('tab', 'overview');
    $valid = array('overview', 'athletes', 'classes', 'attendance', 'financial');
    return in_array($tab, $valid, true) ? $tab : 'overview';
}

function handle_reports()
{
    require_login();
    $tab = report_tab();

    $data = array(
        'pageTitle' => 'گزارش‌ها',
        'pageSub' => 'گزارش‌های آماری باشگاه',
        'tab' => $tab,
    );

    if ($tab === 'overview') {
        $data['sportsReport'] = db_all(
            "SELECT s.id, s.name,
                    (SELECT COUNT(*) FROM athlete_sports asx WHERE asx.sport_id = s.id) AS athletes_count,
                    (SELECT COUNT(*) FROM classes c WHERE c.sport_id = s.id) AS classes_count,
                    (SELECT COUNT(*) FROM class_enrollments ce JOIN classes c2 ON c2.id = ce.class_id WHERE c2.sport_id = s.id AND ce.status = 'active') AS enrollments_count
             FROM sports s
             ORDER BY athletes_count DESC, s.name"
        );
        $data['coachesReport'] = db_all(
            "SELECT co.id, co.first_name, co.last_name, co.specialty,
                    (SELECT COUNT(*) FROM classes c WHERE c.coach_id = co.id) AS classes_count,
                    (SELECT COUNT(*) FROM class_enrollments ce JOIN classes c2 ON c2.id = ce.class_id WHERE c2.coach_id = co.id AND ce.status = 'active') AS athletes_count
             FROM coaches co
             ORDER BY co.last_name, co.first_name"
        );
        $data['totals'] = array(
            'athletes' => (int) db_val("SELECT COUNT(*) FROM athletes", array(), 0),
            'active_athletes' => (int) db_val("SELECT COUNT(*) FROM athletes WHERE status = 'active'", array(), 0),
            'classes' => (int) db_val("SELECT COUNT(*) FROM classes", array(), 0),
            'coaches' => (int) db_val("SELECT COUNT(*) FROM coaches", array(), 0),
            'sports' => (int) db_val("SELECT COUNT(*) FROM sports", array(), 0),
            'enrollments' => (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE status = 'active'", array(), 0),
            'income' => (float) db_val("SELECT COALESCE(SUM(amount),0) FROM payments", array(), 0),
        );
        $monthly = db_all(
            "SELECT p.paid_at, p.amount FROM payments p WHERE p.paid_at >= ?",
            array(date('Y-m-d', strtotime('-180 days')))
        );
        $monthlyBuckets = array();
        for ($i = 5; $i >= 0; $i--) {
            $key = date('Y-m', strtotime('-' . $i . ' months'));
            $monthlyBuckets[$key] = 0.0;
        }
        foreach ($monthly as $m) {
            $key = substr((string) $m['paid_at'], 0, 7);
            if (isset($monthlyBuckets[$key])) {
                $monthlyBuckets[$key] += (float) $m['amount'];
            }
        }
        $data['monthlyBuckets'] = $monthlyBuckets;
    } elseif ($tab === 'athletes') {
        $sportId = int_param('sport', 0);
        $status = get_param('status', '');
        $where = array('1 = 1');
        $params = array();
        $scope = coach_scope_athlete_ids_sql();
        if ($scope !== null) {
            $where[] = $scope['sql'];
            $params = array_merge($params, $scope['params']);
        }
        if ($sportId > 0) {
            $where[] = 'a.id IN (SELECT athlete_id FROM athlete_sports WHERE sport_id = ?)';
            $params[] = $sportId;
        }
        if ($status !== '' && in_array($status, array('active', 'inactive', 'archived'), true)) {
            $where[] = 'a.status = ?';
            $params[] = $status;
        }
        $data['rows'] = db_all(
            "SELECT a.*,
                    (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.athlete_id = a.id AND ce.status = 'active') AS active_classes,
                    (SELECT COUNT(*) FROM progress_records pr WHERE pr.athlete_id = a.id) AS progress_count
             FROM athletes a
             WHERE " . implode(' AND ', $where) . "
             ORDER BY a.last_name, a.first_name",
            $params
        );
        $data['sports'] = db_all('SELECT id, name FROM sports ORDER BY name');
        $data['sportId'] = $sportId;
        $data['status'] = $status;
    } elseif ($tab === 'classes') {
        $sportId = int_param('sport', 0);
        $where = array('1 = 1');
        $params = array();
        $scope = classes_scope_sql();
        if ($scope !== null) {
            $where[] = $scope['sql'];
            $params = array_merge($params, $scope['params']);
        }
        if ($sportId > 0) {
            $where[] = 'c.sport_id = ?';
            $params[] = $sportId;
        }
        $data['rows'] = db_all(
            "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full,
                    (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id = c.id AND ce.status = 'active') AS enrolled_count,
                    (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.class_id = c.id) AS income
             FROM classes c
             LEFT JOIN sports s ON s.id = c.sport_id
             LEFT JOIN coaches co ON co.id = c.coach_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY c.title",
            $params
        );
        $data['sports'] = db_all('SELECT id, name FROM sports ORDER BY name');
        $data['sportId'] = $sportId;
    } elseif ($tab === 'attendance') {
        $classId = int_param('class_id', 0);
        $where = array('1 = 1');
        $params = array();
        if ($classId > 0) {
            $where[] = 'at.class_id = ?';
            $params[] = $classId;
        }
        $data['rows'] = db_all(
            "SELECT a.id, a.first_name, a.last_name,
                    COUNT(at.id) AS total,
                    SUM(CASE WHEN at.status = 'present' THEN 1 ELSE 0 END) AS present,
                    SUM(CASE WHEN at.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                    SUM(CASE WHEN at.status = 'excused' THEN 1 ELSE 0 END) AS excused
             FROM attendance at
             JOIN athletes a ON a.id = at.athlete_id
             WHERE " . implode(' AND ', $where) . "
             GROUP BY a.id, a.first_name, a.last_name
             ORDER BY a.last_name, a.first_name",
            $params
        );
        $data['classes'] = db_all('SELECT id, title FROM classes ORDER BY title');
        $data['classId'] = $classId;
    } else {
        $from = parse_date(get_param('from', ''));
        $to = parse_date(get_param('to', ''));
        $where = array('1 = 1');
        $params = array();
        if ($from !== null) {
            $where[] = 'p.paid_at >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where[] = 'p.paid_at <= ?';
            $params[] = $to;
        }
        $data['rows'] = db_all(
            "SELECT p.*, a.first_name, a.last_name, c.title AS class_title
             FROM payments p
             JOIN athletes a ON a.id = p.athlete_id
             LEFT JOIN classes c ON c.id = p.class_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY p.paid_at DESC, p.id DESC",
            $params
        );
        $sum = 0.0;
        $byMethod = array();
        foreach ($data['rows'] as $r) {
            $sum += (float) $r['amount'];
            $m = $r['method'] ? $r['method'] : 'cash';
            if (!isset($byMethod[$m])) {
                $byMethod[$m] = 0.0;
            }
            $byMethod[$m] += (float) $r['amount'];
        }
        $data['totalAmount'] = $sum;
        $data['byMethod'] = $byMethod;
        $data['from'] = get_param('from', '');
        $data['to'] = get_param('to', '');
    }

    view('reports/index', $data);
}

/** خروجی CSV با پشتیبانی UTF-8 برای اکسل */
function reports_csv_download($filename, array $headers, array $rows)
{
    // ساخت کل خروجی در حافظه تا در هاست‌هایی که output buffering دارند
    // (یا gzip) خروجی به‌طور کامل و با BOM ارسال شود
    $csv = "\xEF\xBB\xBF";
    $handle = fopen('php://temp', 'r+');
    if ($headers) {
        fputcsv($handle, $headers, ',', '"', '\\');
    }
    foreach ($rows as $row) {
        fputcsv($handle, $row, ',', '"', '\\');
    }
    rewind($handle);
    $csv .= stream_get_contents($handle);
    fclose($handle);

    while (ob_get_level() > 0) {
        @ob_end_clean();
    }
    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($csv));
        header('Pragma: no-cache');
        header('Expires: 0');
    }
    echo $csv;
    exit;
}

function handle_reports_export()
{
    require_login();
    $tab = report_tab();
    $today = date('Y-m-d');

    if ($tab === 'athletes') {
        $scope = coach_scope_athlete_ids_sql();
        $where = '1 = 1';
        $params = array();
        if ($scope !== null) {
            $where .= ' AND ' . $scope['sql'];
            $params = $scope['params'];
        }
        $rows = db_all(
            "SELECT a.*,
                    (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.athlete_id = a.id AND ce.status = 'active') AS active_classes
             FROM athletes a WHERE $where ORDER BY a.last_name, a.first_name",
            $params
        );
        $out = array();
        foreach ($rows as $a) {
            $sports = array();
            foreach (db_all('SELECT s.name FROM athlete_sports asx JOIN sports s ON s.id = asx.sport_id WHERE asx.athlete_id = ?', array((int) $a['id'])) as $sp) {
                $sports[] = $sp['name'];
            }
            $out[] = array(
                $a['first_name'] . ' ' . $a['last_name'],
                gender_label($a['gender']),
                $a['birth_date'] ? $a['birth_date'] : '',
                $a['phone'] ? $a['phone'] : '',
                $a['email'] ? $a['email'] : '',
                level_label($a['level']),
                athlete_status_label($a['status']),
                implode('، ', $sports),
                $a['active_classes'],
                $a['joined_at'] ? $a['joined_at'] : '',
            );
        }
        reports_csv_download(
            'athletes-' . $today . '.csv',
            array('نام و نام خانوادگی', 'جنسیت', 'تاریخ تولد (میلادی)', 'تلفن', 'ایمیل', 'سطح', 'وضعیت', 'رشته‌ها', 'کلاس‌های فعال', 'تاریخ عضویت (میلادی)'),
            $out
        );
    }

    if ($tab === 'classes') {
        $rows = db_all(
            "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full,
                    (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id = c.id AND ce.status = 'active') AS enrolled_count,
                    (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.class_id = c.id) AS income
             FROM classes c
             LEFT JOIN sports s ON s.id = c.sport_id
             LEFT JOIN coaches co ON co.id = c.coach_id
             ORDER BY c.title"
        );
        $out = array();
        foreach ($rows as $c) {
            $out[] = array(
                $c['title'],
                $c['sport_name'] ? $c['sport_name'] : '',
                trim($c['coach_name_full']) ? trim($c['coach_name_full']) : '',
                format_days($c['days_of_week']),
                $c['start_time'] ? $c['start_time'] : '',
                $c['end_time'] ? $c['end_time'] : '',
                $c['capacity'],
                $c['enrolled_count'],
                (int) $c['fee'],
                (int) $c['income'],
                class_status_label($c['status']),
            );
        }
        reports_csv_download(
            'classes-' . $today . '.csv',
            array('عنوان کلاس', 'رشته', 'مربی', 'روزهای هفته', 'ساعت شروع', 'ساعت پایان', 'ظرفیت', 'ثبت‌نام‌شده', 'شهریه', 'درآمد کلاس', 'وضعیت'),
            $out
        );
    }

    if ($tab === 'attendance') {
        $rows = db_all(
            "SELECT a.first_name, a.last_name,
                    COUNT(at.id) AS total,
                    SUM(CASE WHEN at.status = 'present' THEN 1 ELSE 0 END) AS present,
                    SUM(CASE WHEN at.status = 'absent' THEN 1 ELSE 0 END) AS absent,
                    SUM(CASE WHEN at.status = 'excused' THEN 1 ELSE 0 END) AS excused
             FROM attendance at
             JOIN athletes a ON a.id = at.athlete_id
             GROUP BY a.id, a.first_name, a.last_name
             ORDER BY a.last_name, a.first_name"
        );
        $out = array();
        foreach ($rows as $r) {
            $rate = (int) $r['total'] > 0 ? round($r['present'] / $r['total'] * 100) : 0;
            $out[] = array($r['first_name'] . ' ' . $r['last_name'], $r['total'], $r['present'], $r['absent'], $r['excused'], $rate . '%');
        }
        reports_csv_download(
            'attendance-' . $today . '.csv',
            array('ورزشکار', 'کل جلسات', 'حاضر', 'غایب', 'موجه', 'نرخ حضور'),
            $out
        );
    }

    if ($tab === 'financial') {
        $rows = db_all(
            "SELECT p.*, a.first_name, a.last_name, c.title AS class_title
             FROM payments p
             JOIN athletes a ON a.id = p.athlete_id
             LEFT JOIN classes c ON c.id = p.class_id
             ORDER BY p.paid_at DESC, p.id DESC"
        );
        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                $r['paid_at'],
                $r['first_name'] . ' ' . $r['last_name'],
                $r['class_title'] ? $r['class_title'] : '',
                (int) $r['amount'],
                payment_method_label($r['method']),
                $r['notes'] ? $r['notes'] : '',
            );
        }
        reports_csv_download(
            'payments-' . $today . '.csv',
            array('تاریخ پرداخت (میلادی)', 'ورزشکار', 'بابت کلاس', 'مبلغ', 'روش پرداخت', 'توضیحات'),
            $out
        );
    }

    // overview
    $rows = db_all(
        "SELECT s.name,
                (SELECT COUNT(*) FROM athlete_sports asx WHERE asx.sport_id = s.id) AS athletes_count,
                (SELECT COUNT(*) FROM classes c WHERE c.sport_id = s.id) AS classes_count
         FROM sports s ORDER BY s.name"
    );
    $out = array();
    foreach ($rows as $r) {
        $out[] = array($r['name'], $r['athletes_count'], $r['classes_count']);
    }
    reports_csv_download(
        'sports-' . $today . '.csv',
        array('رشته ورزشی', 'تعداد ورزشکاران', 'تعداد کلاس‌ها'),
        $out
    );
}
