<?php
declare(strict_types=1);

function list_disciplines(): void
{
    $user = require_auth();
    $rows = db()->query('SELECT d.*, (SELECT COUNT(*) FROM classes c WHERE c.discipline_id = d.id) AS class_count, (SELECT COUNT(*) FROM coaches co WHERE co.discipline_id = d.id) AS coach_count FROM disciplines d ORDER BY d.created_at DESC, d.id DESC')->fetchAll();
    render('disciplines/index', ['title' => 'رشته‌های ورزشی', 'user' => $user, 'rows' => $rows]);
}

function show_discipline_form(?int $id = null): void
{
    $user = require_auth();
    $row = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM disciplines WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            redirect('disciplines');
        }
    }
    render('disciplines/form', ['title' => $row ? 'ویرایش رشته ورزشی' : 'ثبت رشته ورزشی', 'user' => $user, 'row' => $row]);
}

function save_discipline(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['name'] ?? ''));
    $status = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    if ($name === '') {
        remember_old($_POST);
        set_flash('error', 'نام رشته ورزشی الزامی است.');
        redirect($id ? 'discipline_edit' : 'discipline_create', $id ? ['id' => $id] : []);
    }
    try {
        if ($id) {
            $stmt = db()->prepare('UPDATE disciplines SET name = ?, description = ?, status = ? WHERE id = ?');
            $stmt->execute([$name, trim((string)($_POST['description'] ?? '')), $status, $id]);
            log_activity('update', 'discipline', $id, 'رشته ورزشی به‌روزرسانی شد: ' . $name);
            clear_old(); set_flash('success', 'رشته ورزشی ذخیره شد.');
            redirect('disciplines');
        }
        $stmt = db()->prepare('INSERT INTO disciplines (name, description, status, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, trim((string)($_POST['description'] ?? '')), $status, date('Y-m-d H:i:s')]);
        $newId = (int)db()->lastInsertId();
        log_activity('create', 'discipline', $newId, 'رشته ورزشی ثبت شد: ' . $name);
        clear_old(); set_flash('success', 'رشته ورزشی جدید ثبت شد.');
        redirect('disciplines');
    } catch (Throwable $e) {
        remember_old($_POST);
        set_flash('error', 'نام این رشته قبلاً ثبت شده یا ذخیره انجام نشد.');
        redirect($id ? 'discipline_edit' : 'discipline_create', $id ? ['id' => $id] : []);
    }
}

function delete_discipline(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    try {
        $stmt = db()->prepare('DELETE FROM disciplines WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'discipline', $id, 'رشته ورزشی حذف شد');
        clear_old(); set_flash('success', 'رشته ورزشی حذف شد.');
    } catch (Throwable $e) {
        set_flash('error', 'نمی‌توان رشته‌ای را که کلاس دارد حذف کرد.');
    }
    redirect('disciplines');
}

function list_coaches(): void
{
    $user = require_auth();
    $rows = db()->query('SELECT co.*, d.name AS discipline_name, (SELECT COUNT(*) FROM classes c WHERE c.coach_id = co.id) AS class_count FROM coaches co LEFT JOIN disciplines d ON d.id = co.discipline_id ORDER BY co.created_at DESC, co.id DESC')->fetchAll();
    render('coaches/index', ['title' => 'مربیان باشگاه', 'user' => $user, 'rows' => $rows]);
}

function show_coach_form(?int $id = null): void
{
    $user = require_auth();
    $row = null;
    if ($id) {
        $stmt = db()->prepare('SELECT * FROM coaches WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            redirect('coaches');
        }
    }
    $disciplines = db()->query("SELECT * FROM disciplines WHERE status = 'active' ORDER BY name")->fetchAll();
    render('coaches/form', ['title' => $row ? 'ویرایش مربی' : 'ثبت مربی جدید', 'user' => $user, 'row' => $row, 'disciplines' => $disciplines]);
}

function save_coach(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $name = trim((string)($_POST['full_name'] ?? ''));
    $disciplineId = (int)($_POST['discipline_id'] ?? 0) ?: null;
    $status = in_array($_POST['status'] ?? '', ['active', 'inactive'], true) ? $_POST['status'] : 'active';
    if ($name === '') {
        remember_old($_POST);
        set_flash('error', 'نام و نام خانوادگی مربی الزامی است.');
        redirect($id ? 'coach_edit' : 'coach_create', $id ? ['id' => $id] : []);
    }
    try {
        if ($id) {
            $stmt = db()->prepare('UPDATE coaches SET full_name = ?, phone = ?, discipline_id = ?, bio = ?, status = ? WHERE id = ?');
            $stmt->execute([$name, trim((string)($_POST['phone'] ?? '')), $disciplineId, trim((string)($_POST['bio'] ?? '')), $status, $id]);
            log_activity('update', 'coach', $id, 'اطلاعات مربی به‌روزرسانی شد: ' . $name);
            clear_old(); set_flash('success', 'اطلاعات مربی ذخیره شد.');
            redirect('coaches');
        }
        $stmt = db()->prepare('INSERT INTO coaches (full_name, phone, discipline_id, bio, status, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$name, trim((string)($_POST['phone'] ?? '')), $disciplineId, trim((string)($_POST['bio'] ?? '')), $status, date('Y-m-d H:i:s')]);
        $newId = (int)db()->lastInsertId();
        log_activity('create', 'coach', $newId, 'مربی جدید ثبت شد: ' . $name);
        clear_old(); set_flash('success', 'مربی جدید ثبت شد.');
        redirect('coaches');
    } catch (Throwable $e) {
        remember_old($_POST);
        set_flash('error', 'ذخیره اطلاعات مربی انجام نشد.');
        redirect($id ? 'coach_edit' : 'coach_create', $id ? ['id' => $id] : []);
    }
}

function delete_coach(): void
{
    require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    try {
        $stmt = db()->prepare('DELETE FROM coaches WHERE id = ?');
        $stmt->execute([$id]);
        log_activity('delete', 'coach', $id, 'مربی حذف شد');
        clear_old(); set_flash('success', 'مربی حذف شد.');
    } catch (Throwable $e) {
        set_flash('error', 'حذف مربی انجام نشد.');
    }
    redirect('coaches');
}
