<?php
declare(strict_types=1);

function list_athletes(): void
{
    $user = require_auth();
    $q = trim((string)($_GET['q'] ?? ''));
    $status = trim((string)($_GET['status'] ?? ''));
    $where = [];
    $params = [];
    if ($q !== '') {
        $where[] = '(full_name LIKE ? OR phone LIKE ? OR code LIKE ? OR national_id LIKE ?)';
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if (in_array($status, ['active', 'inactive'], true)) {
        $where[] = 'status = ?';
        $params[] = $status;
    }
    $sql = 'SELECT * FROM athletes';
    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY created_at DESC, id DESC LIMIT 200';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $athletes = $stmt->fetchAll();
    render('athletes/index', ['title' => 'ورزشکاران', 'user' => $user, 'athletes' => $athletes, 'q' => $q, 'status' => $status]);
}

function show_athlete_form(?int $id = null): void
{
    $user = require_auth();
    $athlete = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM athletes WHERE id = ?');
        $stmt->execute([$id]);
        $athlete = $stmt->fetch();
        if (!$athlete) {
            set_flash('error', 'ورزشکار مورد نظر پیدا نشد.');
            redirect('athletes');
        }
    }
    $disciplines = db()->query('SELECT * FROM disciplines ORDER BY name')->fetchAll();
    $selectedDisciplineIds = [];
    if ($athlete) {
        $stmt = db()->prepare('SELECT discipline_id FROM athlete_disciplines WHERE athlete_id = ?');
        $stmt->execute([$athlete['id']]);
        $selectedDisciplineIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    render('athletes/form', [
        'title' => $athlete ? 'ویرایش ورزشکار' : 'ثبت ورزشکار جدید', 'user' => $user,
        'athlete' => $athlete, 'disciplines' => $disciplines,
        'selectedDisciplineIds' => $selectedDisciplineIds,
    ]);
}

function save_athlete(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $birthDate = trim((string)($_POST['birth_date'] ?? ''));
    $data = [
        'full_name' => trim((string)($_POST['full_name'] ?? '')),
        'phone' => trim((string)($_POST['phone'] ?? '')),
        'national_id' => trim((string)($_POST['national_id'] ?? '')),
        'birth_date' => $birthDate !== '' ? $birthDate : null,
        'gender' => trim((string)($_POST['gender'] ?? '')),
        'address' => trim((string)($_POST['address'] ?? '')),
        'emergency_contact' => trim((string)($_POST['emergency_contact'] ?? '')),
        'status' => in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active',
        'notes' => trim((string)($_POST['notes'] ?? '')),
    ];
    $disciplineIds = $_POST['discipline_ids'] ?? [];
    if (!is_array($disciplineIds)) {
        $disciplineIds = [$disciplineIds];
    }
    $disciplineIds = array_values(array_unique(array_filter(array_map('intval', $disciplineIds))));
    if ($data['full_name'] === '') {
        remember_old(array_merge($data, ['discipline_ids' => $disciplineIds]));
        set_flash('error', 'نام و نام خانوادگی ورزشکار الزامی است.');
        redirect($id ? 'athlete_edit' : 'athlete_create', $id ? ['id' => $id] : []);
    }
    if ($birthDate !== '' && !strtotime($birthDate)) {
        remember_old(array_merge($data, ['discipline_ids' => $disciplineIds]));
        set_flash('error', 'تاریخ تولد معتبر نیست.');
        redirect($id ? 'athlete_edit' : 'athlete_create', $id ? ['id' => $id] : []);
    }
    try {
        $now = date('Y-m-d H:i:s');
        if ($id) {
            $data['updated_at'] = $now;
            $sql = 'UPDATE athletes SET full_name = :full_name, phone = :phone, national_id = :national_id, birth_date = :birth_date, gender = :gender, address = :address, emergency_contact = :emergency_contact, status = :status, notes = :notes, updated_at = :updated_at WHERE id = :id';
            $data['id'] = $id;
            $stmt = db()->prepare($sql);
            $stmt->execute($data);
            sync_athlete_disciplines($id, $disciplineIds);
            log_activity('update', 'athlete', $id, 'اطلاعات ' . $data['full_name'] . ' به‌روزرسانی شد');
            clear_old(); set_flash('success', 'اطلاعات ورزشکار ذخیره شد.');
            redirect('athlete_show', ['id' => $id]);
        }
        do {
            $code = 'ATH-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
            $check = db()->prepare('SELECT COUNT(*) FROM athletes WHERE code = ?');
            $check->execute([$code]);
        } while ((int)$check->fetchColumn() > 0);
        $data['code'] = $code;
        $data['created_at'] = $now;
        $stmt = db()->prepare('INSERT INTO athletes (code, full_name, phone, national_id, birth_date, gender, address, emergency_contact, status, notes, created_at, updated_at) VALUES (:code, :full_name, :phone, :national_id, :birth_date, :gender, :address, :emergency_contact, :status, :notes, :created_at, :updated_at)');
        $data['updated_at'] = $now;
        $stmt->execute($data);
        $newId = (int)db()->lastInsertId();
        sync_athlete_disciplines($newId, $disciplineIds);
        log_activity('create', 'athlete', $newId, 'ورزشکار جدید ثبت شد: ' . $data['full_name']);
        clear_old(); set_flash('success', 'ورزشکار با کد ' . $code . ' ثبت شد.');
        redirect('athlete_show', ['id' => $newId]);
    } catch (Throwable $e) {
        remember_old(array_merge($data, ['discipline_ids' => $disciplineIds]));
        error_log($e->getMessage());
        set_flash('error', 'ذخیره اطلاعات انجام نشد. لطفاً اطلاعات واردشده را بررسی کنید.');
        redirect($id ? 'athlete_edit' : 'athlete_create', $id ? ['id' => $id] : []);
    }
}

function sync_athlete_disciplines(int $athleteId, array $disciplineIds): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('DELETE FROM athlete_disciplines WHERE athlete_id = ?');
        $stmt->execute([$athleteId]);
        $stmt = $pdo->prepare('INSERT INTO athlete_disciplines (athlete_id, discipline_id, created_at) VALUES (?, ?, ?)');
        foreach ($disciplineIds as $disciplineId) {
            $stmt->execute([$athleteId, $disciplineId, date('Y-m-d H:i:s')]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function show_athlete(int $id): void
{
    $user = require_auth();
    $stmt = db()->prepare('SELECT * FROM athletes WHERE id = ?');
    $stmt->execute([$id]);
    $athlete = $stmt->fetch();
    if (!$athlete) {
        set_flash('error', 'ورزشکار مورد نظر پیدا نشد.');
        redirect('athletes');
    }
    $stmt = db()->prepare('SELECT e.*, c.title AS class_title, c.day_of_week, c.start_time, c.end_time, d.name AS discipline_name, co.full_name AS coach_name FROM enrollments e JOIN classes c ON c.id = e.class_id LEFT JOIN disciplines d ON d.id = c.discipline_id LEFT JOIN coaches co ON co.id = c.coach_id WHERE e.athlete_id = ? ORDER BY e.registered_at DESC');
    $stmt->execute([$id]);
    $enrollments = $stmt->fetchAll();
    foreach ($enrollments as &$enrollment) {
        $a = db()->prepare('SELECT COUNT(*) FROM attendance WHERE enrollment_id = ? AND status IN (\'present\', \'late\')');
        $a->execute([$enrollment['id']]);
        $enrollment['attended'] = (int)$a->fetchColumn();
        $a = db()->prepare('SELECT COUNT(*) FROM attendance WHERE enrollment_id = ?');
        $a->execute([$enrollment['id']]);
        $enrollment['attendance_total'] = (int)$a->fetchColumn();
        $a = db()->prepare('SELECT * FROM attendance WHERE enrollment_id = ? ORDER BY attendance_date DESC LIMIT 5');
        $a->execute([$enrollment['id']]);
        $enrollment['attendance_rows'] = $a->fetchAll();
    }
    unset($enrollment);
    $stmt = db()->prepare('SELECT p.*, c.title AS class_title, u.name AS creator_name FROM progress_entries p LEFT JOIN enrollments e ON e.id = p.enrollment_id LEFT JOIN classes c ON c.id = e.class_id LEFT JOIN users u ON u.id = p.created_by WHERE p.athlete_id = ? ORDER BY p.entry_date DESC, p.id DESC');
    $stmt->execute([$id]);
    $progress = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT d.id, d.name FROM athlete_disciplines ad JOIN disciplines d ON d.id = ad.discipline_id WHERE ad.athlete_id = ? ORDER BY d.name');
    $stmt->execute([$id]);
    $athleteDisciplines = $stmt->fetchAll();
    $present = (int)db()->query("SELECT COUNT(*) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id WHERE e.athlete_id = $id AND a.status IN ('present', 'late')")->fetchColumn();
    $total = (int)db()->query("SELECT COUNT(*) FROM attendance a JOIN enrollments e ON e.id = a.enrollment_id WHERE e.athlete_id = $id")->fetchColumn();
    $attendancePercent = $total ? round($present * 100 / $total) : 0;
    render('athletes/show', [
        'title' => $athlete['full_name'], 'user' => $user, 'athlete' => $athlete,
        'enrollments' => $enrollments, 'progress' => $progress, 'athleteDisciplines' => $athleteDisciplines,
        'attendancePercent' => $attendancePercent, 'present' => $present, 'total' => $total,
    ]);
}

function delete_athlete(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    try {
        $stmt = db()->prepare('DELETE FROM athletes WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'athlete', $id, 'پرونده ورزشکار حذف شد');
        clear_old(); set_flash('success', 'پرونده ورزشکار حذف شد.');
    } catch (Throwable $e) {
        set_flash('error', 'حذف پرونده انجام نشد.');
    }
    redirect('athletes');
}

function export_athletes(): void
{
    require_auth();
    $rows = db()->query('SELECT code, full_name, phone, national_id, birth_date, gender, status, created_at FROM athletes ORDER BY full_name')->fetchAll();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="athletes.csv"');
    $output = fopen('php://output', 'w');
    fprintf($output, "\xEF\xBB\xBF");
    fputcsv($output, ['کد', 'نام و نام خانوادگی', 'تلفن', 'کد ملی', 'تاریخ تولد', 'جنسیت', 'وضعیت', 'تاریخ ثبت']);
    foreach ($rows as $row) {
        $row['status'] = status_label($row['status']);
        $row['created_at'] = fa_date($row['created_at']);
        fputcsv($output, array_values($row));
    }
    fclose($output);
    exit;
}
