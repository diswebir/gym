<?php
declare(strict_types=1);

function list_classes(): void
{
    $user = require_auth();
    $rows = db()->query('SELECT c.*, d.name AS discipline_name, co.full_name AS coach_name, (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = \'active\') AS enrolled_count FROM classes c LEFT JOIN disciplines d ON d.id = c.discipline_id LEFT JOIN coaches co ON co.id = c.coach_id ORDER BY c.created_at DESC, c.id DESC')->fetchAll();
    render('classes/index', ['title' => 'کلاس‌های باشگاه', 'user' => $user, 'rows' => $rows]);
}

function show_class_form(?int $id = null): void
{
    $user = require_auth();
    $row = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM classes WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            redirect('classes');
        }
    }
    $disciplines = db()->query("SELECT * FROM disciplines WHERE status = 'active' ORDER BY name")->fetchAll();
    $coaches = db()->query("SELECT * FROM coaches WHERE status = 'active' ORDER BY full_name")->fetchAll();
    render('classes/form', ['title' => $row ? 'ویرایش کلاس' : 'ایجاد کلاس جدید', 'user' => $user, 'row' => $row, 'disciplines' => $disciplines, 'coaches' => $coaches]);
}

function save_class(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $title = trim((string)($_POST['title'] ?? ''));
    $disciplineId = (int)($_POST['discipline_id'] ?? 0);
    $coachId = (int)($_POST['coach_id'] ?? 0) ?: null;
    $day = (string)($_POST['day_of_week'] ?? '0');
    $start = (string)($_POST['start_time'] ?? '');
    $end = (string)($_POST['end_time'] ?? '');
    $capacity = max(1, (int)($_POST['capacity'] ?? 20));
    $status = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    if ($title === '' || !$disciplineId || $start === '' || $end === '') {
        remember_old($_POST);
        set_flash('error', 'عنوان، رشته، روز و ساعت کلاس الزامی است.');
        redirect($id ? 'class_edit' : 'class_create', $id ? ['id' => $id] : []);
    }
    if ($end <= $start) {
        remember_old($_POST);
        set_flash('error', 'ساعت پایان باید بعد از ساعت شروع باشد.');
        redirect($id ? 'class_edit' : 'class_create', $id ? ['id' => $id] : []);
    }
    try {
        if ($id) {
            $stmt = db()->prepare('UPDATE classes SET title = ?, discipline_id = ?, coach_id = ?, day_of_week = ?, start_time = ?, end_time = ?, capacity = ?, location = ?, description = ?, status = ? WHERE id = ?');
            $stmt->execute([$title, $disciplineId, $coachId, $day, $start, $end, $capacity, trim((string)($_POST['location'] ?? '')), trim((string)($_POST['description'] ?? '')), $status, $id]);
            log_activity('update', 'class', $id, 'کلاس به‌روزرسانی شد: ' . $title);
            clear_old(); set_flash('success', 'کلاس ذخیره شد.');
            redirect('class_show', ['id' => $id]);
        }
        $stmt = db()->prepare('INSERT INTO classes (title, discipline_id, coach_id, day_of_week, start_time, end_time, capacity, location, description, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$title, $disciplineId, $coachId, $day, $start, $end, $capacity, trim((string)($_POST['location'] ?? '')), trim((string)($_POST['description'] ?? '')), $status, date('Y-m-d H:i:s')]);
        $newId = (int)db()->lastInsertId();
        log_activity('create', 'class', $newId, 'کلاس جدید ایجاد شد: ' . $title);
        clear_old(); set_flash('success', 'کلاس جدید ایجاد شد.');
        redirect('class_show', ['id' => $newId]);
    } catch (Throwable $e) {
        remember_old($_POST);
        set_flash('error', 'ذخیره کلاس انجام نشد. رشته و مربی انتخاب‌شده را بررسی کنید.');
        redirect($id ? 'class_edit' : 'class_create', $id ? ['id' => $id] : []);
    }
}

function show_class(int $id): void
{
    $user = require_auth();
    $stmt = db()->prepare('SELECT c.*, d.name AS discipline_name, co.full_name AS coach_name, co.phone AS coach_phone FROM classes c LEFT JOIN disciplines d ON d.id = c.discipline_id LEFT JOIN coaches co ON co.id = c.coach_id WHERE c.id = ?');
    $stmt->execute([$id]);
    $class = $stmt->fetch();
    if (!$class) {
        set_flash('error', 'کلاس مورد نظر پیدا نشد.');
        redirect('classes');
    }
    $stmt = db()->prepare('SELECT e.*, a.full_name, a.phone, a.code, (SELECT COUNT(*) FROM attendance at WHERE at.enrollment_id = e.id) AS attendance_total FROM enrollments e JOIN athletes a ON a.id = e.athlete_id WHERE e.class_id = ? ORDER BY e.registered_at DESC');
    $stmt->execute([$id]);
    $enrollments = $stmt->fetchAll();
    $athletes = db()->query('SELECT id, full_name, code FROM athletes ORDER BY full_name')->fetchAll();
    render('classes/show', ['title' => $class['title'], 'user' => $user, 'class' => $class, 'enrollments' => $enrollments, 'athletes' => $athletes]);
}

function delete_class(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    try {
        $stmt = db()->prepare('DELETE FROM classes WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'class', $id, 'کلاس حذف شد');
        clear_old(); set_flash('success', 'کلاس و ثبت‌نام‌های مرتبط حذف شدند.');
    } catch (Throwable $e) {
        set_flash('error', 'حذف کلاس انجام نشد.');
    }
    redirect('classes');
}

function save_enrollment(): void
{
    require_csrf();
    $athleteId = (int)($_POST['athlete_id'] ?? 0);
    $classId = (int)($_POST['class_id'] ?? 0);
    $fee = max(0, (float)($_POST['fee'] ?? 0));
    $payment = in_array($_POST['payment_status'] ?? '', ['paid', 'unpaid'], true) ? $_POST['payment_status'] : 'unpaid';
    try {
        $classStmt = db()->prepare('SELECT * FROM classes WHERE id = ?');
        $classStmt->execute([$classId]);
        $class = $classStmt->fetch();
        if (!$class || !$athleteId) {
            throw new InvalidArgumentException('ورزشکار یا کلاس معتبر نیست.');
        }
        $existing = db()->prepare('SELECT * FROM enrollments WHERE athlete_id = ? AND class_id = ?');
        $existing->execute([$athleteId, $classId]);
        $enrollment = $existing->fetch();
        if ($enrollment && $enrollment['status'] === 'active') {
            throw new InvalidArgumentException('این ورزشکار قبلاً در این کلاس ثبت‌نام شده است.');
        }
        if (!$enrollment) {
            $count = db()->prepare("SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status = 'active'");
            $count->execute([$classId]);
            if ((int)$count->fetchColumn() >= (int)$class['capacity']) {
                throw new InvalidArgumentException('ظرفیت این کلاس کامل است.');
            }
            $stmt = db()->prepare('INSERT INTO enrollments (athlete_id, class_id, status, payment_status, fee, registered_at, updated_at) VALUES (?, ?, \'active\', ?, ?, ?, ?)');
            $stmt->execute([$athleteId, $classId, $payment, $fee, date('Y-m-d H:i:s'), date('Y-m-d H:i:s')]);
            $enrollmentId = (int)db()->lastInsertId();
            log_activity('create', 'enrollment', $enrollmentId, 'ثبت‌نام در کلاس ' . $class['title']);
            clear_old(); set_flash('success', 'ثبت‌نام ورزشکار در کلاس انجام شد.');
        } else {
            $count = db()->prepare("SELECT COUNT(*) FROM enrollments WHERE class_id = ? AND status = 'active'");
            $count->execute([$classId]);
            if ((int)$count->fetchColumn() >= (int)$class['capacity']) {
                throw new InvalidArgumentException('ظرفیت این کلاس کامل است.');
            }
            $stmt = db()->prepare('UPDATE enrollments SET status = \'active\', payment_status = ?, fee = ?, updated_at = ? WHERE id = ?');
            $stmt->execute([$payment, $fee, date('Y-m-d H:i:s'), $enrollment['id']]);
            $enrollmentId = (int)$enrollment['id'];
            clear_old(); set_flash('success', 'ثبت‌نام ورزشکار فعال شد.');
        }
        redirect('class_show', ['id' => $classId]);
    } catch (Throwable $e) {
        if ($e instanceof InvalidArgumentException) {
            set_flash('error', $e->getMessage());
        } else {
            error_log($e->getMessage());
            set_flash('error', 'ثبت‌نام انجام نشد. لطفاً اطلاعات را بررسی کنید.');
        }
        redirect($classId ? 'class_show' : 'classes', $classId ? ['id' => $classId] : []);
    }
}

function update_enrollment(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $status = in_array($_POST['status'] ?? '', ['active', 'completed', 'cancelled'], true) ? $_POST['status'] : 'active';
    $payment = in_array($_POST['payment_status'] ?? '', ['paid', 'unpaid'], true) ? $_POST['payment_status'] : 'unpaid';
    $fee = max(0, (float)($_POST['fee'] ?? 0));
    try {
        $stmt = db()->prepare('UPDATE enrollments SET status = ?, payment_status = ?, fee = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$status, $payment, $fee, date('Y-m-d H:i:s'), $id]);
        $classId = (int)db()->query('SELECT class_id FROM enrollments WHERE id = ' . $id)->fetchColumn();
        log_activity('update', 'enrollment', $id, 'وضعیت ثبت‌نام به‌روزرسانی شد');
        clear_old(); set_flash('success', 'وضعیت ثبت‌نام ذخیره شد.');
        redirect('class_show', ['id' => $classId]);
    } catch (Throwable $e) {
        set_flash('error', 'به‌روزرسانی ثبت‌نام انجام نشد.');
        redirect('classes');
    }
}

function delete_enrollment(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $classId = (int)db()->query('SELECT class_id FROM enrollments WHERE id = ' . $id)->fetchColumn();
    $stmt = db()->prepare('DELETE FROM enrollments WHERE id = ?');
    $stmt->execute([$id]);
    clear_old(); set_flash('success', 'ثبت‌نام حذف شد.');
    redirect('class_show', ['id' => $classId]);
}

function save_attendance(): void
{
    require_csrf();
    $enrollmentId = (int)($_POST['enrollment_id'] ?? 0);
    $date = trim((string)($_POST['attendance_date'] ?? date('Y-m-d')));
    $status = in_array($_POST['status'] ?? '', ['present', 'absent', 'late', 'excused'], true) ? $_POST['status'] : 'present';
    $note = trim((string)($_POST['note'] ?? ''));
    if (!strtotime($date)) {
        set_flash('error', 'تاریخ حضور معتبر نیست.');
        redirect('classes');
    }
    try {
        $stmt = db()->prepare('SELECT id FROM attendance WHERE enrollment_id = ? AND attendance_date = ?');
        $stmt->execute([$enrollmentId, $date]);
        $existing = $stmt->fetch();
        if ($existing) {
            $stmt = db()->prepare('UPDATE attendance SET status = ?, note = ? WHERE id = ?');
            $stmt->execute([$status, $note, $existing['id']]);
        } else {
            $stmt = db()->prepare('INSERT INTO attendance (enrollment_id, attendance_date, status, note, created_at) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$enrollmentId, $date, $status, $note, date('Y-m-d H:i:s')]);
        }
        clear_old(); set_flash('success', 'حضور و غیاب ذخیره شد.');
        $athleteId = (int)db()->query('SELECT athlete_id FROM enrollments WHERE id = ' . $enrollmentId)->fetchColumn();
        $return = $_POST['return_to'] ?? '';
        if ($return === 'class') {
            $classId = (int)db()->query('SELECT class_id FROM enrollments WHERE id = ' . $enrollmentId)->fetchColumn();
            redirect('class_show', ['id' => $classId]);
        }
        redirect('athlete_show', ['id' => $athleteId]);
    } catch (Throwable $e) {
        set_flash('error', 'ثبت حضور انجام نشد.');
        redirect('classes');
    }
}

function save_progress(): void
{
    require_csrf();
    $user = require_auth();
    $athleteId = (int)($_POST['athlete_id'] ?? 0);
    $enrollmentId = (int)($_POST['enrollment_id'] ?? 0) ?: null;
    $date = trim((string)($_POST['entry_date'] ?? date('Y-m-d')));
    $title = trim((string)($_POST['title'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $score = isset($_POST['score']) && $_POST['score'] !== '' ? (float)$_POST['score'] : null;
    if ($title === '' || !strtotime($date)) {
        remember_old($_POST);
        set_flash('error', 'عنوان و تاریخ گزارش پیشرفت الزامی است.');
        redirect('athlete_show', ['id' => $athleteId]);
    }
    try {
        $stmt = db()->prepare('INSERT INTO progress_entries (athlete_id, enrollment_id, entry_date, title, description, score, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute([$athleteId, $enrollmentId, $date, $title, $description, $score, $user['id'], date('Y-m-d H:i:s')]);
        $newId = (int)db()->lastInsertId();
        log_activity('create', 'progress', $newId, 'گزارش پیشرفت برای ' . $athleteId . ' ثبت شد');
        clear_old(); set_flash('success', 'گزارش پیشرفت ورزشکار ثبت شد.');
        redirect('athlete_show', ['id' => $athleteId]);
    } catch (Throwable $e) {
        set_flash('error', 'ثبت گزارش انجام نشد.');
        redirect('athlete_show', ['id' => $athleteId]);
    }
}

function delete_progress(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $athleteId = (int)db()->query('SELECT athlete_id FROM progress_entries WHERE id = ' . $id)->fetchColumn();
    $stmt = db()->prepare('DELETE FROM progress_entries WHERE id = ?');
    $stmt->execute([$id]);
    clear_old(); set_flash('success', 'گزارش پیشرفت حذف شد.');
    redirect('athlete_show', ['id' => $athleteId]);
}
