<?php
/**
 * کنترلر ورزشکاران
 */

function handle_athletes()
{
    require_login();

    $search = get_param('q', '');
    $sportId = int_param('sport', 0);
    $status = get_param('status', '');
    $level = get_param('level', '');

    $where = array();
    $params = array();

    $scope = coach_scope_athlete_ids_sql();
    if ($scope !== null) {
        $where[] = $scope['sql'];
        $params = array_merge($params, $scope['params']);
    }

    if ($search !== '') {
        $where[] = '(a.first_name LIKE ? OR a.last_name LIKE ? OR a.phone LIKE ? OR a.email LIKE ?)';
        $like = like_param($search);
        $params = array_merge($params, array($like, $like, $like, $like));
    }
    if ($sportId > 0) {
        $where[] = 'a.id IN (SELECT athlete_id FROM athlete_sports WHERE sport_id = ?)';
        $params[] = $sportId;
    }
    if ($status !== '' && in_array($status, array('active', 'inactive', 'archived'), true)) {
        $where[] = 'a.status = ?';
        $params[] = $status;
    }
    if ($level !== '' && in_array($level, array('beginner', 'intermediate', 'advanced', 'pro'), true)) {
        $where[] = 'a.level = ?';
        $params[] = $level;
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $total = (int) db_val("SELECT COUNT(*) FROM athletes a $whereSql", $params, 0);
    $pg = paginate($total, 15, int_param('page', 1));

    $athletes = db_all(
        "SELECT a.*,
                (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.athlete_id = a.id AND ce.status = 'active') AS active_classes
         FROM athletes a
         $whereSql
         ORDER BY a.last_name, a.first_name
         LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
        $params
    );

    // رشته‌های هر ورزشکار در یک پرس‌وجو
    $sportsByAthlete = array();
    if ($athletes) {
        $ids = array();
        foreach ($athletes as $a) {
            $ids[] = (int) $a['id'];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $rows = db_all(
            "SELECT asx.athlete_id, s.name, s.id AS sport_id, s.is_active
             FROM athlete_sports asx
             JOIN sports s ON s.id = asx.sport_id
             WHERE asx.athlete_id IN ($in)
             ORDER BY s.name",
            $ids
        );
        foreach ($rows as $r) {
            $sportsByAthlete[(int) $r['athlete_id']][] = $r;
        }
    }

    $sports = db_all('SELECT id, name FROM sports ORDER BY name');

    view('athletes/index', array(
        'pageTitle' => 'ورزشکاران',
        'pageSub' => 'مدیریت ثبت‌نام و اطلاعات ورزشکاران',
        'athletes' => $athletes,
        'sportsByAthlete' => $sportsByAthlete,
        'sports' => $sports,
        'pg' => $pg,
        'search' => $search,
        'sportId' => $sportId,
        'status' => $status,
        'level' => $level,
    ));
}

function handle_athlete_form()
{
    require_login();

    $id = int_param('id', 0);
    $athlete = null;
    $athleteSports = array();
    $athleteClassIds = array();

    if ($id > 0) {
        $athlete = db_one('SELECT * FROM athletes WHERE id = ?', array($id));
        if (!$athlete) {
            flash('danger', 'ورزشکار مورد نظر یافت نشد.');
            redirect('athletes');
        }
        if (!can_access_athlete($id)) {
            http_response_code(403);
            flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
            redirect('athletes');
        }
        foreach (db_all('SELECT * FROM athlete_sports WHERE athlete_id = ?', array($id)) as $r) {
            $athleteSports[(int) $r['sport_id']] = $r;
        }
        foreach (db_all('SELECT class_id FROM class_enrollments WHERE athlete_id = ? AND status <> ?', array($id, 'cancelled')) as $r) {
            $athleteClassIds[(int) $r['class_id']] = true;
        }
    }

    $sports = db_all('SELECT * FROM sports ORDER BY is_active DESC, name');
    $classes = db_all(
        "SELECT c.id, c.title, c.status, s.name AS sport_name
         FROM classes c
         LEFT JOIN sports s ON s.id = c.sport_id
         WHERE c.status IN ('active','planned')
         ORDER BY c.title"
    );

    view('athletes/form', array(
        'pageTitle' => $athlete ? 'ویرایش ورزشکار' : 'ثبت ورزشکار جدید',
        'pageSub' => $athlete ? 'ویرایش اطلاعات ' . full_name($athlete['first_name'], $athlete['last_name']) : 'افزودن ورزشکار به باشگاه',
        'athlete' => $athlete,
        'athleteSports' => $athleteSports,
        'athleteClassIds' => $athleteClassIds,
        'sports' => $sports,
        'classes' => $classes,
    ));
}

function handle_athlete_save()
{
    require_login();
    if (!is_post()) {
        redirect('athletes');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $firstName = limit_str(post('first_name', ''), 80);
    $lastName = limit_str(post('last_name', ''), 80);
    $gender = post('gender', 'male') === 'female' ? 'female' : 'male';
    $birthDate = parse_date(post('birth_date', ''));
    $phone = limit_str(en_digits(post('phone', '')), 30);
    $memberPhone = limit_str(en_digits(post('member_phone', '')), 30);
    $email = limit_str(post('email', ''), 150);
    $address = limit_str(post('address', ''), 255);
    $emergency = limit_str(post('emergency_contact', ''), 150);
    $medical = limit_str(post('medical_notes', ''), 2000);
    $level = post('level', 'beginner');
    $status = post('status', 'active');
    $notes = limit_str(post('notes', ''), 2000);
    $joinedAt = parse_date(post('joined_at', ''));

    if (!in_array($level, array('beginner', 'intermediate', 'advanced', 'pro'), true)) {
        $level = 'beginner';
    }
    if (!in_array($status, array('active', 'inactive', 'archived'), true)) {
        $status = 'active';
    }

    $errors = array();
    if ($firstName === '' || $lastName === '') {
        $errors[] = 'نام و نام خانوادگی ورزشکار را وارد کنید.';
    }
    if ($birthDate === null && trim((string) post('birth_date', '')) !== '') {
        $errors[] = 'تاریخ تولد معتبر نیست. لطفاً به شکل ۱۳۸۰/۰۵/۱۲ وارد کنید.';
    }
    if ($joinedAt === null && trim((string) post('joined_at', '')) !== '') {
        $errors[] = 'تاریخ عضویت معتبر نیست. لطفاً به شکل ۱۴۰۴/۰۱/۰۱ وارد کنید.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'آدرس ایمیل معتبر نیست.';
    }

    if ($errors) {
        foreach ($errors as $er) {
            flash('danger', $er);
        }
        redirect('athlete_form', $id > 0 ? array('id' => $id) : array());
    }

    $data = array(
        'first_name' => $firstName,
        'last_name' => $lastName,
        'gender' => $gender,
        'birth_date' => $birthDate,
        'phone' => $phone !== '' ? $phone : null,
        'member_phone' => $memberPhone !== '' ? $memberPhone : null,
        'email' => $email !== '' ? $email : null,
        'address' => $address !== '' ? $address : null,
        'emergency_contact' => $emergency !== '' ? $emergency : null,
        'medical_notes' => $medical !== '' ? $medical : null,
        'level' => $level,
        'status' => $status,
        'joined_at' => $joinedAt !== null ? $joinedAt : today_iso(),
        'notes' => $notes !== '' ? $notes : null,
    );

    if ($id > 0) {
        $existing = db_one('SELECT * FROM athletes WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'ورزشکار مورد نظر یافت نشد.');
            redirect('athletes');
        }
        if (!can_access_athlete($id)) {
            http_response_code(403);
            flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
            redirect('athletes');
        }
        db_update('athletes', $data, 'id = ?', array($id));
        $athleteId = $id;
        flash('success', 'اطلاعات ورزشکار با موفقیت به‌روزرسانی شد.');
    } else {
        if (is_coach_only()) {
            http_response_code(403);
            flash('danger', 'فقط مدیر باشگاه می‌تواند ورزشکار جدید ثبت کند.');
            redirect('athletes');
        }
        $data['created_at'] = date('Y-m-d H:i:s');
        $athleteId = db_insert('athletes', $data);
        flash('success', 'ورزشکار جدید با موفقیت ثبت شد.');
    }

    // رشته‌های ورزشی
    $sportIds = isset($_POST['sports']) && is_array($_POST['sports']) ? $_POST['sports'] : array();
    $sportLevels = isset($_POST['sport_level']) && is_array($_POST['sport_level']) ? $_POST['sport_level'] : array();
    $cleanSportIds = array();
    foreach ($sportIds as $sid) {
        $sid = (int) $sid;
        if ($sid > 0) {
            $cleanSportIds[$sid] = true;
        }
    }
    $validSports = array();
    foreach (db_all('SELECT id FROM sports') as $s) {
        $validSports[(int) $s['id']] = true;
    }
    foreach (array_keys($cleanSportIds) as $sid) {
        if (!isset($validSports[$sid])) {
            unset($cleanSportIds[$sid]);
        }
    }

    $existingSp = array();
    foreach (db_all('SELECT * FROM athlete_sports WHERE athlete_id = ?', array($athleteId)) as $r) {
        $existingSp[(int) $r['sport_id']] = $r;
    }
    foreach (db_all('SELECT id FROM sports') as $s) {
        $sid = (int) $s['id'];
        $selected = isset($cleanSportIds[$sid]);
        $exists = isset($existingSp[$sid]);
        if ($selected && !$exists) {
            $lvl = isset($sportLevels[$sid]) && in_array($sportLevels[$sid], array('beginner', 'intermediate', 'advanced', 'pro'), true) ? $sportLevels[$sid] : $level;
            db_insert('athlete_sports', array(
                'athlete_id' => $athleteId,
                'sport_id' => $sid,
                'level' => $lvl,
                'registered_at' => today_iso(),
            ));
        } elseif ($selected && $exists) {
            $lvl = isset($sportLevels[$sid]) && in_array($sportLevels[$sid], array('beginner', 'intermediate', 'advanced', 'pro'), true) ? $sportLevels[$sid] : $existingSp[$sid]['level'];
            if ($lvl !== $existingSp[$sid]['level']) {
                db_update('athlete_sports', array('level' => $lvl), 'athlete_id = ? AND sport_id = ?', array($athleteId, $sid));
            }
        } elseif (!$selected && $exists) {
            db_delete('athlete_sports', 'athlete_id = ? AND sport_id = ?', array($athleteId, $sid));
        }
    }

    // کلاس‌ها (اختیاری، فقط برای مدیر)
    if (!is_coach_only() && isset($_POST['classes']) && is_array($_POST['classes'])) {
        $classIds = array();
        foreach ($_POST['classes'] as $cid) {
            $cid = (int) $cid;
            if ($cid > 0) {
                $classIds[$cid] = true;
            }
        }
        $validClasses = array();
        foreach (db_all("SELECT id FROM classes WHERE status IN ('active','planned')") as $c) {
            $validClasses[(int) $c['id']] = true;
        }
        $currentEnroll = array();
        foreach (db_all('SELECT * FROM class_enrollments WHERE athlete_id = ?', array($athleteId)) as $r) {
            $currentEnroll[(int) $r['class_id']] = $r;
        }
        foreach (array_keys($validClasses) as $cid) {
            $selected = isset($classIds[$cid]);
            $exists = isset($currentEnroll[$cid]);
            if ($selected && !$exists) {
                $cap = (int) db_val('SELECT capacity FROM classes WHERE id = ?', array($cid), 0);
                $cnt = (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND status = 'active'", array($cid), 0);
                if ($cap > 0 && $cnt >= $cap) {
                    continue;
                }
                db_insert('class_enrollments', array(
                    'class_id' => $cid,
                    'athlete_id' => $athleteId,
                    'status' => 'active',
                    'enrolled_at' => today_iso(),
                ));
            } elseif (!$selected && $exists) {
                db_delete('class_enrollments', 'class_id = ? AND athlete_id = ?', array($cid, $athleteId));
            }
        }
    }

    redirect('athlete_view', array('id' => $athleteId));
}

function handle_athlete_view()
{
    require_login();

    $id = int_param('id', 0);
    $athlete = db_one('SELECT * FROM athletes WHERE id = ?', array($id));
    if (!$athlete) {
        http_response_code(404);
        flash('danger', 'ورزشکار مورد نظر یافت نشد.');
        redirect('athletes');
    }
    if (!can_access_athlete($id)) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('athletes');
    }

    $sports = db_all(
        'SELECT asx.*, s.name AS sport_name FROM athlete_sports asx JOIN sports s ON s.id = asx.sport_id WHERE asx.athlete_id = ? ORDER BY s.name',
        array($id)
    );
    $allSports = db_all('SELECT id, name FROM sports ORDER BY is_active DESC, name');

    $enrollments = db_all(
        "SELECT ce.*, c.title, c.status AS class_status, c.start_time, c.end_time, c.days_of_week, c.capacity,
                s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full
         FROM class_enrollments ce
         JOIN classes c ON c.id = ce.class_id
         LEFT JOIN sports s ON s.id = c.sport_id
         LEFT JOIN coaches co ON co.id = c.coach_id
         WHERE ce.athlete_id = ?
         ORDER BY ce.id DESC",
        array($id)
    );

    $progress = db_all(
        'SELECT pr.*, s.name AS sport_name, c.title AS class_title
         FROM progress_records pr
         LEFT JOIN sports s ON s.id = pr.sport_id
         LEFT JOIN classes c ON c.id = pr.class_id
         WHERE pr.athlete_id = ?
         ORDER BY pr.recorded_at DESC, pr.id DESC',
        array($id)
    );

    $attStats = db_one(
        "SELECT COUNT(*) AS total,
                SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present,
                SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent,
                SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) AS excused
         FROM attendance WHERE athlete_id = ?",
        array($id)
    );
    if (!$attStats || $attStats['total'] === null) {
        $attStats = array('total' => 0, 'present' => 0, 'absent' => 0, 'excused' => 0);
    }

    $payments = db_all(
        'SELECT p.*, c.title AS class_title FROM payments p LEFT JOIN classes c ON c.id = p.class_id WHERE p.athlete_id = ? ORDER BY p.paid_at DESC, p.id DESC',
        array($id)
    );
    $totalPaid = 0;
    foreach ($payments as $p) {
        $totalPaid += (float) $p['amount'];
    }

    $attendance = db_all(
        'SELECT at.*, c.title AS class_title FROM attendance at LEFT JOIN classes c ON c.id = at.class_id WHERE at.athlete_id = ? ORDER BY at.session_date DESC, at.id DESC LIMIT 20',
        array($id)
    );

    view('athletes/view', array(
        'pageTitle' => 'پرونده ورزشکار',
        'pageSub' => full_name($athlete['first_name'], $athlete['last_name']),
        'athlete' => $athlete,
        'sports' => $sports,
        'allSports' => $allSports,
        'enrollments' => $enrollments,
        'progress' => $progress,
        'attStats' => $attStats,
        'payments' => $payments,
        'totalPaid' => $totalPaid,
        'attendance' => $attendance,
    ));
}

function handle_athlete_sports_save()
{
    require_login();
    if (!is_post()) {
        redirect('athletes');
    }
    csrf_verify();

    $athleteId = (int) post('athlete_id', 0);
    $athlete = db_one('SELECT * FROM athletes WHERE id = ?', array($athleteId));
    if (!$athlete) {
        flash('danger', 'ورزشکار مورد نظر یافت نشد.');
        redirect('athletes');
    }
    if (!can_access_athlete($athleteId)) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('athletes');
    }

    $sportId = (int) post('sport_id', 0);
    $level = post('level', 'beginner');
    if (!in_array($level, array('beginner', 'intermediate', 'advanced', 'pro'), true)) {
        $level = 'beginner';
    }
    $action = post('action', 'add');

    if ($action === 'remove') {
        db_delete('athlete_sports', 'athlete_id = ? AND sport_id = ?', array($athleteId, $sportId));
        flash('success', 'رشته ورزشی از پرونده ورزشکار حذف شد.');
    } else {
        $sport = db_one('SELECT id, name FROM sports WHERE id = ?', array($sportId));
        if (!$sport) {
            flash('danger', 'رشته ورزشی انتخاب نشده است.');
            redirect('athlete_view', array('id' => $athleteId));
        }
        $exists = db_one('SELECT athlete_id FROM athlete_sports WHERE athlete_id = ? AND sport_id = ?', array($athleteId, $sportId));
        if ($exists) {
            db_update('athlete_sports', array('level' => $level), 'athlete_id = ? AND sport_id = ?', array($athleteId, $sportId));
            flash('success', 'سطح ورزشکار در رشته ' . $sport['name'] . ' به‌روزرسانی شد.');
        } else {
            db_insert('athlete_sports', array(
                'athlete_id' => $athleteId,
                'sport_id' => $sportId,
                'level' => $level,
                'registered_at' => today_iso(),
            ));
            flash('success', 'ورزشکار در رشته ' . $sport['name'] . ' ثبت شد.');
        }
    }
    redirect('athlete_view', array('id' => $athleteId));
}

function handle_athlete_delete()
{
    require_admin();
    if (!is_post()) {
        redirect('athletes');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $athlete = db_one('SELECT * FROM athletes WHERE id = ?', array($id));
    if (!$athlete) {
        flash('danger', 'ورزشکار مورد نظر یافت نشد.');
        redirect('athletes');
    }
    db_delete('class_enrollments', 'athlete_id = ?', array($id));
    db_delete('athlete_sports', 'athlete_id = ?', array($id));
    db_delete('progress_records', 'athlete_id = ?', array($id));
    db_delete('attendance', 'athlete_id = ?', array($id));
    db_delete('payments', 'athlete_id = ?', array($id));
    db_delete('athletes', 'id = ?', array($id));
    flash('success', 'ورزشکار و تمام سوابق مربوط به او حذف شد.');
    redirect('athletes');
}
