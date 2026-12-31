<?php
/**
 * کنترلر کلاس‌ها و ثبت‌نام‌ها
 */

function handle_classes()
{
    require_login();

    $search = get_param('q', '');
    $sportId = int_param('sport', 0);
    $coachId = int_param('coach', 0);
    $status = get_param('status', '');
    $day = get_param('day', '');

    $where = array();
    $params = array();

    $scope = classes_scope_sql();
    if ($scope !== null) {
        $where[] = $scope['sql'];
        $params = array_merge($params, $scope['params']);
    }

    if ($search !== '') {
        $where[] = '(c.title LIKE ? OR c.room LIKE ? OR c.description LIKE ?)';
        $like = like_param($search);
        $params = array_merge($params, array($like, $like, $like));
    }
    if ($sportId > 0) {
        $where[] = 'c.sport_id = ?';
        $params[] = $sportId;
    }
    if ($coachId > 0 && is_admin()) {
        $where[] = 'c.coach_id = ?';
        $params[] = $coachId;
    }
    if ($status !== '' && in_array($status, array('planned', 'active', 'finished', 'cancelled'), true)) {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    if ($day !== '' && ctype_digit((string) $day) && (int) $day >= 0 && (int) $day <= 6) {
        $where[] = "(',' || c.days_of_week || ',') LIKE ?";
        if (Database::driver() === 'mysql') {
            $where[count($where) - 1] = "CONCAT(',', c.days_of_week, ',') LIKE ?";
        }
        $params[] = '%,' . (int) $day . ',%';
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $total = (int) db_val("SELECT COUNT(*) FROM classes c $whereSql", $params, 0);
    $pg = paginate($total, 15, int_param('page', 1));

    $classes = db_all(
        "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full,
                (SELECT COUNT(*) FROM class_enrollments ce WHERE ce.class_id = c.id AND ce.status = 'active') AS enrolled_count
         FROM classes c
         LEFT JOIN sports s ON s.id = c.sport_id
         LEFT JOIN coaches co ON co.id = c.coach_id
         $whereSql
         ORDER BY c.status = 'active' DESC, c.start_time, c.title
         LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
        $params
    );

    $sports = db_all('SELECT id, name FROM sports ORDER BY name');
    $coaches = db_all('SELECT id, first_name, last_name FROM coaches ORDER BY last_name');

    view('classes/index', array(
        'pageTitle' => 'کلاس‌ها',
        'pageSub' => 'مدیریت کلاس‌ها و ثبت‌نام ورزشکاران',
        'classes' => $classes,
        'sports' => $sports,
        'coaches' => $coaches,
        'pg' => $pg,
        'search' => $search,
        'sportId' => $sportId,
        'coachId' => $coachId,
        'status' => $status,
        'day' => $day,
    ));
}

function handle_class_form()
{
    require_login();

    $id = int_param('id', 0);
    $class = null;
    if ($id > 0) {
        $class = db_one('SELECT * FROM classes WHERE id = ?', array($id));
        if (!$class) {
            flash('danger', 'کلاس مورد نظر یافت نشد.');
            redirect('classes');
        }
        if (!can_access_class($id)) {
            http_response_code(403);
            flash('danger', 'شما به این کلاس دسترسی ندارید.');
            redirect('classes');
        }
    }

    $sports = db_all('SELECT * FROM sports ORDER BY is_active DESC, name');
    $coaches = db_all('SELECT * FROM coaches WHERE is_active = 1 OR id IN (SELECT coach_id FROM classes WHERE id = ?) ORDER BY last_name', array($id));

    if (!is_admin()) {
        $u = current_user();
        if ($u['role'] === 'coach') {
            flash('danger', 'فقط مدیر باشگاه می‌تواند کلاس‌ها را تعریف یا ویرایش کند.');
            redirect('classes');
        }
    }

    view('classes/form', array(
        'pageTitle' => $class ? 'ویرایش کلاس' : 'تعریف کلاس جدید',
        'pageSub' => $class ? 'ویرایش ' . $class['title'] : 'اطلاعات کلاس را وارد کنید',
        'class' => $class,
        'sports' => $sports,
        'coaches' => $coaches,
    ));
}

function handle_class_save()
{
    require_admin();
    if (!is_post()) {
        redirect('classes');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $title = limit_str(post('title', ''), 150);
    $sportId = (int) post('sport_id', 0);
    $coachId = (int) post('coach_id', 0);
    $capacity = (int) en_digits(post('capacity', '20'));
    $days = normalize_days(post('days_of_week', ''));
    $startTime = parse_time(post('start_time', ''));
    $endTime = parse_time(post('end_time', ''));
    $room = limit_str(post('room', ''), 100);
    $level = post('level', 'beginner');
    $fee = (float) en_digits(post('fee', '0'));
    $startDate = parse_date(post('start_date', ''));
    $endDate = parse_date(post('end_date', ''));
    $status = post('status', 'active');
    $description = limit_str(post('description', ''), 2000);

    if (!in_array($level, array('beginner', 'intermediate', 'advanced', 'pro'), true)) {
        $level = 'beginner';
    }
    if (!in_array($status, array('planned', 'active', 'finished', 'cancelled'), true)) {
        $status = 'active';
    }
    if ($capacity < 1) {
        $capacity = 1;
    }

    $errors = array();
    if ($title === '') {
        $errors[] = 'عنوان کلاس را وارد کنید.';
    }
    if ($sportId <= 0 || !db_one('SELECT id FROM sports WHERE id = ?', array($sportId))) {
        $errors[] = 'رشته ورزشی کلاس را انتخاب کنید.';
    }
    if (!$days) {
        $errors[] = 'حداقل یک روز هفته برای کلاس انتخاب کنید.';
    }
    if ($startTime !== null && $endTime !== null && $endTime <= $startTime) {
        $errors[] = 'ساعت پایان کلاس باید بعد از ساعت شروع باشد.';
    }
    if (trim((string) post('start_date', '')) !== '' && $startDate === null) {
        $errors[] = 'تاریخ شروع معتبر نیست.';
    }
    if (trim((string) post('end_date', '')) !== '' && $endDate === null) {
        $errors[] = 'تاریخ پایان معتبر نیست.';
    }
    if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
        $errors[] = 'تاریخ پایان کلاس باید بعد از تاریخ شروع باشد.';
    }
    if ($coachId > 0 && !db_one('SELECT id FROM coaches WHERE id = ?', array($coachId))) {
        $coachId = 0;
    }

    if ($errors) {
        foreach ($errors as $er) {
            flash('danger', $er);
        }
        redirect('class_form', $id > 0 ? array('id' => $id) : array());
    }

    $data = array(
        'title' => $title,
        'sport_id' => $sportId,
        'coach_id' => $coachId > 0 ? $coachId : null,
        'capacity' => $capacity,
        'days_of_week' => implode(',', $days),
        'start_time' => $startTime,
        'end_time' => $endTime,
        'room' => $room !== '' ? $room : null,
        'level' => $level,
        'fee' => $fee,
        'start_date' => $startDate,
        'end_date' => $endDate,
        'status' => $status,
        'description' => $description !== '' ? $description : null,
    );

    if ($id > 0) {
        $existing = db_one('SELECT id FROM classes WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'کلاس مورد نظر یافت نشد.');
            redirect('classes');
        }
        db_update('classes', $data, 'id = ?', array($id));
        flash('success', 'اطلاعات کلاس با موفقیت به‌روزرسانی شد.');
        redirect('class_view', array('id' => $id));
    }

    $data['created_at'] = date('Y-m-d H:i:s');
    $newId = db_insert('classes', $data);
    flash('success', 'کلاس جدید با موفقیت ثبت شد. اکنون می‌توانید ورزشکاران را در آن ثبت‌نام کنید.');
    redirect('class_view', array('id' => $newId));
}

function handle_class_view()
{
    require_login();

    $id = int_param('id', 0);
    $class = db_one(
        "SELECT c.*, s.name AS sport_name, " . sql_full_name('co') . " AS coach_name_full
         FROM classes c
         LEFT JOIN sports s ON s.id = c.sport_id
         LEFT JOIN coaches co ON co.id = c.coach_id
         WHERE c.id = ?",
        array($id)
    );
    if (!$class) {
        http_response_code(404);
        flash('danger', 'کلاس مورد نظر یافت نشد.');
        redirect('classes');
    }
    if (!can_access_class($id)) {
        http_response_code(403);
        flash('danger', 'شما به این کلاس دسترسی ندارید.');
        redirect('classes');
    }

    $enrollments = db_all(
        "SELECT ce.*, a.first_name, a.last_name, a.phone, a.level AS athlete_level, a.gender, a.birth_date
         FROM class_enrollments ce
         JOIN athletes a ON a.id = ce.athlete_id
         WHERE ce.class_id = ?
         ORDER BY ce.id DESC",
        array($id)
    );
    $activeCount = 0;
    foreach ($enrollments as $en) {
        if ($en['status'] === 'active') {
            $activeCount++;
        }
    }

    // ورزشکاران قابل ثبت‌نام: فعال و عضو این کلاس نیستند
    $enrolledIds = array();
    foreach ($enrollments as $en) {
        $enrolledIds[(int) $en['athlete_id']] = true;
    }
    $candidates = db_all("SELECT id, first_name, last_name, phone, level FROM athletes WHERE status = 'active' ORDER BY last_name, first_name");
    $available = array();
    foreach ($candidates as $a) {
        if (!isset($enrolledIds[(int) $a['id']])) {
            $available[] = $a;
        }
    }

    $sessionsCount = (int) db_val('SELECT COUNT(DISTINCT session_date) FROM attendance WHERE class_id = ?', array($id), 0);

    view('classes/view', array(
        'pageTitle' => 'جزئیات کلاس',
        'pageSub' => $class['title'],
        'class' => $class,
        'enrollments' => $enrollments,
        'activeCount' => $activeCount,
        'available' => $available,
        'sessionsCount' => $sessionsCount,
    ));
}

function handle_class_enroll()
{
    require_login();
    if (!is_post()) {
        redirect('classes');
    }
    csrf_verify();

    $classId = (int) post('class_id', 0);
    $class = db_one('SELECT * FROM classes WHERE id = ?', array($classId));
    if (!$class) {
        flash('danger', 'کلاس مورد نظر یافت نشد.');
        redirect('classes');
    }
    if (!can_access_class($classId)) {
        http_response_code(403);
        flash('danger', 'شما به این کلاس دسترسی ندارید.');
        redirect('classes');
    }

    // ثبت‌نام گروهی یا تکی
    $athleteIds = array();
    if (isset($_POST['athlete_ids']) && is_array($_POST['athlete_ids'])) {
        foreach ($_POST['athlete_ids'] as $aid) {
            $aid = (int) $aid;
            if ($aid > 0) {
                $athleteIds[$aid] = true;
            }
        }
    }
    $single = (int) post('athlete_id', 0);
    if ($single > 0) {
        $athleteIds[$single] = true;
    }

    if (!$athleteIds) {
        flash('danger', 'هیچ ورزشکاری برای ثبت‌نام انتخاب نشده است.');
        redirect('class_view', array('id' => $classId));
    }

    $capacity = (int) $class['capacity'];
    $currentActive = (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND status = 'active'", array($classId), 0);

    $added = 0;
    $skipped = 0;
    $full = 0;
    foreach (array_keys($athleteIds) as $aid) {
        $athlete = db_one('SELECT id, first_name, last_name, status FROM athletes WHERE id = ?', array($aid));
        if (!$athlete) {
            $skipped++;
            continue;
        }
        $existing = db_one('SELECT * FROM class_enrollments WHERE class_id = ? AND athlete_id = ?', array($classId, $aid));
        if ($existing) {
            if ($existing['status'] !== 'active') {
                if ($capacity > 0 && $currentActive >= $capacity) {
                    $full++;
                    continue;
                }
                db_update('class_enrollments', array('status' => 'active', 'enrolled_at' => today_iso()), 'id = ?', array($existing['id']));
                $currentActive++;
                $added++;
            } else {
                $skipped++;
            }
            continue;
        }
        if ($capacity > 0 && $currentActive >= $capacity) {
            $full++;
            continue;
        }
        db_insert('class_enrollments', array(
            'class_id' => $classId,
            'athlete_id' => $aid,
            'status' => 'active',
            'enrolled_at' => today_iso(),
        ));
        $currentActive++;
        $added++;
    }

    $msg = array();
    if ($added > 0) {
        $msg[] = fa_num($added) . ' ورزشکار با موفقیت ثبت‌نام شد' . ($added > 1 ? 'ند' : '') . '.';
    }
    if ($skipped > 0) {
        $msg[] = fa_num($skipped) . ' مورد قبلاً ثبت‌نام شده بود.';
    }
    if ($full > 0) {
        $msg[] = 'ظرفیت کلاس تکمیل است؛ ' . fa_num($full) . ' نفر ثبت‌نام نشدند.';
    }
    flash($added > 0 ? 'success' : 'warn', implode(' ', $msg));
    redirect('class_view', array('id' => $classId));
}

function handle_enrollment_update()
{
    require_login();
    if (!is_post()) {
        redirect('classes');
    }
    csrf_verify();

    $enrollmentId = (int) post('id', 0);
    $enrollment = db_one('SELECT * FROM class_enrollments WHERE id = ?', array($enrollmentId));
    if (!$enrollment) {
        flash('danger', 'ثبت‌نام مورد نظر یافت نشد.');
        redirect('classes');
    }
    if (!can_access_class((int) $enrollment['class_id'])) {
        http_response_code(403);
        flash('danger', 'شما به این کلاس دسترسی ندارید.');
        redirect('classes');
    }

    $status = post('status', 'active');
    if (!in_array($status, array('active', 'completed', 'cancelled'), true)) {
        $status = 'active';
    }
    if ($status === 'active' && $enrollment['status'] !== 'active') {
        $class = db_one('SELECT capacity FROM classes WHERE id = ?', array((int) $enrollment['class_id']));
        $cap = $class ? (int) $class['capacity'] : 0;
        $current = (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND status = 'active'", array((int) $enrollment['class_id']), 0);
        if ($cap > 0 && $current >= $cap) {
            flash('danger', 'ظرفیت کلاس تکمیل است. امکان فعال‌سازی مجدد وجود ندارد.');
            redirect('class_view', array('id' => $enrollment['class_id']));
        }
    }
    db_update('class_enrollments', array('status' => $status), 'id = ?', array($enrollmentId));
    flash('success', 'وضعیت ثبت‌نام به‌روزرسانی شد.');
    redirect('class_view', array('id' => $enrollment['class_id']));
}

function handle_enrollment_delete()
{
    require_login();
    if (!is_post()) {
        redirect('classes');
    }
    csrf_verify();

    $enrollmentId = (int) post('id', 0);
    $enrollment = db_one('SELECT * FROM class_enrollments WHERE id = ?', array($enrollmentId));
    if (!$enrollment) {
        flash('danger', 'ثبت‌نام مورد نظر یافت نشد.');
        redirect('classes');
    }
    if (!can_access_class((int) $enrollment['class_id'])) {
        http_response_code(403);
        flash('danger', 'شما به این کلاس دسترسی ندارید.');
        redirect('classes');
    }
    db_delete('class_enrollments', 'id = ?', array($enrollmentId));
    flash('success', 'ثبت‌نام ورزشکار از کلاس حذف شد.');
    redirect('class_view', array('id' => $enrollment['class_id']));
}

function handle_enroll_bulk()
{
    redirect('classes');
}

function handle_class_delete()
{
    require_admin();
    if (!is_post()) {
        redirect('classes');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $class = db_one('SELECT * FROM classes WHERE id = ?', array($id));
    if (!$class) {
        flash('danger', 'کلاس مورد نظر یافت نشد.');
        redirect('classes');
    }
    db_delete('class_enrollments', 'class_id = ?', array($id));
    db_delete('attendance', 'class_id = ?', array($id));
    db_delete('progress_records', 'class_id = ?', array($id));
    db_delete('classes', 'id = ?', array($id));
    flash('success', 'کلاس و ثبت‌نام‌های آن حذف شد.');
    redirect('classes');
}
