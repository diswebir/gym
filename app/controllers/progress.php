<?php
/**
 * کنترلر ثبت پیشرفت ورزشکاران
 */

function handle_progress_form()
{
    require_login();

    $id = int_param('id', 0);
    $athleteId = int_param('athlete_id', 0);
    $record = null;

    if ($id > 0) {
        $record = db_one('SELECT * FROM progress_records WHERE id = ?', array($id));
        if (!$record) {
            flash('danger', 'رکورد پیشرفت مورد نظر یافت نشد.');
            redirect('athletes');
        }
        $athleteId = (int) $record['athlete_id'];
        if (!can_access_athlete($athleteId)) {
            http_response_code(403);
            flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
            redirect('athletes');
        }
    }

    $athlete = null;
    if ($athleteId > 0) {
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
    }

    // ورزشکاران قابل انتخاب
    $scope = coach_scope_athlete_ids_sql();
    if ($scope !== null) {
        $athletes = db_all(
            "SELECT a.id, a.first_name, a.last_name, a.level FROM athletes a
             WHERE a.status = 'active' AND " . $scope['sql'] . "
             ORDER BY a.last_name, a.first_name",
            $scope['params']
        );
    } else {
        $athletes = db_all("SELECT id, first_name, last_name, level FROM athletes WHERE status = 'active' ORDER BY last_name, first_name");
    }

    $classes = db_all("SELECT c.id, c.title, c.sport_id FROM classes c WHERE c.status IN ('active','planned') ORDER BY c.title");
    $sports = db_all('SELECT id, name FROM sports ORDER BY name');

    view('progress/form', array(
        'pageTitle' => $record ? 'ویرایش رکورد پیشرفت' : 'ثبت پیشرفت ورزشکار',
        'pageSub' => 'اندازه‌گیری وزن، قد، امتیاز عملکرد و یادداشت پیشرفت',
        'record' => $record,
        'athlete' => $athlete,
        'athleteId' => $athleteId,
        'athletes' => $athletes,
        'classes' => $classes,
        'sports' => $sports,
    ));
}

function handle_progress_save()
{
    require_login();
    if (!is_post()) {
        redirect('progress_form');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $athleteId = (int) post('athlete_id', 0);
    $athlete = db_one('SELECT * FROM athletes WHERE id = ?', array($athleteId));
    if (!$athlete) {
        flash('danger', 'ورزشکار مورد نظر یافت نشد.');
        redirect('progress_form');
    }
    if (!can_access_athlete($athleteId)) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('athletes');
    }

    $recordedAt = parse_date(post('recorded_at', ''));
    if ($recordedAt === null) {
        $recordedAt = today_iso();
    }
    $classId = (int) post('class_id', 0);
    $sportId = (int) post('sport_id', 0);
    $weightRaw = en_digits(post('weight', ''));
    $heightRaw = en_digits(post('height', ''));
    $scoreRaw = en_digits(post('score', ''));
    $metricName = limit_str(post('metric_name', ''), 100);
    $metricValue = limit_str(post('metric_value', ''), 100);
    $notes = limit_str(post('notes', ''), 2000);

    $weight = $weightRaw !== '' && is_numeric($weightRaw) ? (float) $weightRaw : null;
    $height = $heightRaw !== '' && is_numeric($heightRaw) ? (float) $heightRaw : null;
    $score = $scoreRaw !== '' && is_numeric($scoreRaw) ? (float) $scoreRaw : null;

    $errors = array();
    if ($weight !== null && ($weight <= 0 || $weight > 400)) {
        $errors[] = 'وزن وارد‌شده معتبر نیست.';
    }
    if ($height !== null && ($height <= 0 || $height > 300)) {
        $errors[] = 'قد وارد‌شده معتبر نیست.';
    }
    if ($score !== null && ($score < 0 || $score > 1000)) {
        $errors[] = 'امتیاز وارد‌شده معتبر نیست.';
    }
    if ($classId > 0 && !db_one('SELECT id FROM classes WHERE id = ?', array($classId))) {
        $classId = 0;
    }
    if ($sportId > 0 && !db_one('SELECT id FROM sports WHERE id = ?', array($sportId))) {
        $sportId = 0;
    }
    if ($errors) {
        foreach ($errors as $er) {
            flash('danger', $er);
        }
        redirect('progress_form', $id > 0 ? array('id' => $id, 'athlete_id' => $athleteId) : array('athlete_id' => $athleteId));
    }

    $data = array(
        'athlete_id' => $athleteId,
        'class_id' => $classId > 0 ? $classId : null,
        'sport_id' => $sportId > 0 ? $sportId : null,
        'recorded_at' => $recordedAt,
        'weight' => $weight,
        'height' => $height,
        'score' => $score,
        'metric_name' => $metricName !== '' ? $metricName : null,
        'metric_value' => $metricValue !== '' ? $metricValue : null,
        'notes' => $notes !== '' ? $notes : null,
        'recorded_by' => (int) current_user()['id'],
    );

    if ($id > 0) {
        $existing = db_one('SELECT id FROM progress_records WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'رکورد پیشرفت یافت نشد.');
            redirect('athlete_view', array('id' => $athleteId));
        }
        db_update('progress_records', $data, 'id = ?', array($id));
        flash('success', 'رکورد پیشرفت به‌روزرسانی شد.');
    } else {
        $data['created_at'] = date('Y-m-d H:i:s');
        db_insert('progress_records', $data);
        flash('success', 'رکورد پیشرفت جدید ثبت شد.');
    }
    redirect('athlete_view', array('id' => $athleteId));
}

function handle_progress_delete()
{
    require_login();
    if (!is_post()) {
        redirect('athletes');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $athleteId = (int) post('athlete_id', 0);
    $record = db_one('SELECT * FROM progress_records WHERE id = ?', array($id));
    if (!$record) {
        flash('danger', 'رکورد پیشرفت یافت نشد.');
        redirect('athletes');
    }
    if (!can_access_athlete((int) $record['athlete_id'])) {
        http_response_code(403);
        flash('danger', 'شما به این ورزشکار دسترسی ندارید.');
        redirect('athletes');
    }
    db_delete('progress_records', 'id = ?', array($id));
    flash('success', 'رکورد پیشرفت حذف شد.');
    redirect('athlete_view', array('id' => $record['athlete_id']));
}
