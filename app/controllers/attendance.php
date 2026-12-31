<?php
/**
 * کنترلر حضور و غیاب
 */

function handle_attendance()
{
    require_login();

    $classId = int_param('class_id', 0);
    $dateInput = get_param('date', '');
    $sessionDate = $dateInput !== '' ? parse_date($dateInput) : today_iso();
    if ($sessionDate === null) {
        $sessionDate = today_iso();
    }

    // کلاس‌های قابل دسترس
    $scope = classes_scope_sql();
    $where = "WHERE c.status IN ('active','planned')";
    $params = array();
    if ($scope !== null) {
        $where .= ' AND ' . $scope['sql'];
        $params = $scope['params'];
    }
    $classes = db_all(
        "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full
         FROM classes c
         LEFT JOIN sports s ON s.id = c.sport_id
         LEFT JOIN coaches co ON co.id = c.coach_id
         $where
         ORDER BY c.title",
        $params
    );

    $class = null;
    if ($classId > 0) {
        foreach ($classes as $c) {
            if ((int) $c['id'] === $classId) {
                $class = $c;
                break;
            }
        }
        if (!$class) {
            flash('danger', 'کلاس مورد نظر یافت نشد یا به آن دسترسی ندارید.');
            redirect('attendance');
        }
    } elseif ($classes) {
        $class = $classes[0];
        $classId = (int) $class['id'];
    }

    $students = array();
    $existing = array();
    if ($class) {
        $students = db_all(
            "SELECT ce.id AS enrollment_id, a.id, a.first_name, a.last_name, a.phone, a.level
             FROM class_enrollments ce
             JOIN athletes a ON a.id = ce.athlete_id
             WHERE ce.class_id = ? AND ce.status = 'active'
             ORDER BY a.last_name, a.first_name",
            array($classId)
        );
        foreach (db_all('SELECT athlete_id, status, note FROM attendance WHERE class_id = ? AND session_date = ?', array($classId, $sessionDate)) as $r) {
            $existing[(int) $r['athlete_id']] = $r;
        }
    }

    $recentSessions = db_all(
        "SELECT session_date, COUNT(*) AS total,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count
         FROM attendance
         " . ($class ? 'WHERE class_id = ?' : '') . "
         GROUP BY session_date
         ORDER BY session_date DESC
         LIMIT 10",
        $class ? array($classId) : array()
    );

    view('attendance/index', array(
        'pageTitle' => 'حضور و غیاب',
        'pageSub' => 'ثبت حضور و غیاب جلسات کلاس‌ها',
        'classes' => $classes,
        'class' => $class,
        'classId' => $classId,
        'sessionDate' => $sessionDate,
        'students' => $students,
        'existing' => $existing,
        'recentSessions' => $recentSessions,
    ));
}

function handle_attendance_save()
{
    require_login();
    if (!is_post()) {
        redirect('attendance');
    }
    csrf_verify();

    $classId = (int) post('class_id', 0);
    $sessionDate = parse_date(post('session_date', ''));
    if ($sessionDate === null) {
        flash('danger', 'تاریخ جلسه معتبر نیست.');
        redirect('attendance', array('class_id' => $classId));
    }
    $class = db_one('SELECT * FROM classes WHERE id = ?', array($classId));
    if (!$class) {
        flash('danger', 'کلاس مورد نظر یافت نشد.');
        redirect('attendance');
    }
    if (!can_access_class($classId)) {
        http_response_code(403);
        flash('danger', 'شما به این کلاس دسترسی ندارید.');
        redirect('attendance');
    }

    $statuses = isset($_POST['status']) && is_array($_POST['status']) ? $_POST['status'] : array();
    $notes = isset($_POST['note']) && is_array($_POST['note']) ? $_POST['note'] : array();
    $valid = array('present', 'absent', 'excused');
    $userId = (int) current_user()['id'];
    $saved = 0;

    foreach ($statuses as $athleteId => $status) {
        $athleteId = (int) $athleteId;
        if ($athleteId <= 0) {
            continue;
        }
        $status = in_array($status, $valid, true) ? $status : 'present';
        $note = isset($notes[$athleteId]) ? limit_str(trim((string) $notes[$athleteId]), 255) : null;

        // اطمینان از ثبت‌نام فعال ورزشکار در کلاس
        $enrolled = db_one("SELECT id FROM class_enrollments WHERE class_id = ? AND athlete_id = ? AND status = 'active'", array($classId, $athleteId));
        if (!$enrolled) {
            continue;
        }
        $existing = db_one('SELECT id FROM attendance WHERE class_id = ? AND athlete_id = ? AND session_date = ?', array($classId, $athleteId, $sessionDate));
        if ($existing) {
            db_update('attendance', array(
                'status' => $status,
                'note' => $note !== '' ? $note : null,
                'recorded_by' => $userId,
            ), 'id = ?', array((int) $existing['id']));
        } else {
            db_insert('attendance', array(
                'class_id' => $classId,
                'athlete_id' => $athleteId,
                'session_date' => $sessionDate,
                'status' => $status,
                'note' => $note !== '' ? $note : null,
                'recorded_by' => $userId,
                'created_at' => date('Y-m-d H:i:s'),
            ));
        }
        $saved++;
    }

    flash('success', 'حضور و غیاب ' . fa_num($saved) . ' ورزشکار ثبت شد.');
    redirect('attendance', array('class_id' => $classId, 'date' => fa_date_input($sessionDate)));
}
