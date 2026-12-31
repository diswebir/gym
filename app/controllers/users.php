<?php
/**
 * کنترلر کاربران سامانه (فقط مدیر کل)
 */

function handle_users()
{
    require_admin();
    $users = db_all(
        "SELECT u.*, " . sql_full_name('co') . " AS coach_name_full
         FROM users u
         LEFT JOIN coaches co ON co.id = u.coach_id
         ORDER BY u.role, u.full_name"
    );
    $coaches = db_all('SELECT id, first_name, last_name FROM coaches ORDER BY last_name');

    view('users/index', array(
        'pageTitle' => 'کاربران سامانه',
        'pageSub' => 'مدیریت حساب‌های کاربری و سطوح دسترسی',
        'users' => $users,
        'coaches' => $coaches,
        'editId' => int_param('edit', 0),
    ));
}

function handle_user_form()
{
    require_admin();
    $editRow = null;
    $id = int_param('id', 0);
    if ($id > 0) {
        $editRow = db_one('SELECT * FROM users WHERE id = ?', array($id));
        if (!$editRow) {
            flash('danger', 'کاربر مورد نظر یافت نشد.');
            redirect('users');
        }
    }
    $coaches = db_all('SELECT id, first_name, last_name FROM coaches ORDER BY last_name');
    view('users/form', array(
        'pageTitle' => $editRow ? 'ویرایش کاربر' : 'ایجاد کاربر جدید',
        'pageSub' => 'مشخصات حساب کاربری و سطح دسترسی را تعیین کنید',
        'editRow' => $editRow,
        'coaches' => $coaches,
    ));
}

function handle_user_save()
{
    require_admin();
    if (!is_post()) {
        redirect('users');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $fullName = limit_str(post('full_name', ''), 150);
    $username = limit_str(post('username', ''), 60);
    $email = limit_str(post('email', ''), 150);
    $phone = limit_str(en_digits(post('phone', '')), 30);
    $role = post('role', 'manager');
    $coachId = (int) post('coach_id', 0);
    $password = (string) post('password', '');
    $password2 = (string) post('password2', '');
    $isActive = post('is_active', '1') === '1' ? 1 : 0;

    if (!in_array($role, array('admin', 'manager', 'coach'), true)) {
        $role = 'manager';
    }
    if ($fullName === '') {
        flash('danger', 'نام و نام خانوادگی را وارد کنید.');
        redirect('user_form', $id > 0 ? array('id' => $id) : array());
    }
    if (!preg_match('/^[a-zA-Z0-9_.\-]{3,40}$/', $username)) {
        flash('danger', 'نام کاربری باید ۳ تا ۴۰ کاراکتر انگلیسی، عدد یا _ . - باشد.');
        redirect('user_form', $id > 0 ? array('id' => $id) : array());
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('danger', 'آدرس ایمیل معتبر نیست.');
        redirect('user_form', $id > 0 ? array('id' => $id) : array());
    }
    $dup = (int) db_val('SELECT COUNT(*) FROM users WHERE username = ? AND id <> ?', array($username, $id), 0);
    if ($dup > 0) {
        flash('danger', 'این نام کاربری قبلاً استفاده شده است.');
        redirect('user_form', $id > 0 ? array('id' => $id) : array());
    }
    if ($email !== '') {
        $dupEmail = (int) db_val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', array($email, $id), 0);
        if ($dupEmail > 0) {
            flash('danger', 'این ایمیل قبلاً برای کاربر دیگری ثبت شده است.');
            redirect('user_form', $id > 0 ? array('id' => $id) : array());
        }
    }
    if ($id === 0 && strlen($password) < 6) {
        flash('danger', 'رمز عبور باید حداقل ۶ کاراکتر باشد.');
        redirect('user_form');
    }
    if ($password !== '' && strlen($password) < 6) {
        flash('danger', 'رمز عبور باید حداقل ۶ کاراکتر باشد.');
        redirect('user_form', array('id' => $id));
    }
    if ($password !== '' && $password !== $password2) {
        flash('danger', 'تکرار رمز عبور با رمز عبور یکسان نیست.');
        redirect('user_form', $id > 0 ? array('id' => $id) : array());
    }
    if ($role === 'coach' && $coachId > 0) {
        $coach = db_one('SELECT id FROM coaches WHERE id = ?', array($coachId));
        if (!$coach) {
            $coachId = 0;
        }
    }
    if ($role !== 'coach') {
        $coachId = 0;
    }

    $data = array(
        'username' => $username,
        'email' => $email !== '' ? $email : null,
        'full_name' => $fullName,
        'phone' => $phone !== '' ? $phone : null,
        'role' => $role,
        'coach_id' => $coachId > 0 ? $coachId : null,
        'is_active' => $isActive,
    );

    if ($id > 0) {
        $existing = db_one('SELECT * FROM users WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'کاربر مورد نظر یافت نشد.');
            redirect('users');
        }
        // جلوگیری از غیرفعال کردن یا تغییر نقش آخرین مدیر
        if ($existing['role'] === 'admin' && ($role !== 'admin' || $isActive === 0)) {
            $otherAdmins = (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id <> ?", array($id), 0);
            if ($otherAdmins === 0) {
                flash('danger', 'حداقل یک مدیر فعال باید در سامانه باقی بماند.');
                redirect('user_form', array('id' => $id));
            }
        }
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        db_update('users', $data, 'id = ?', array($id));
        if ($role === 'coach' && $coachId > 0) {
            db_update('coaches', array('user_id' => $id), 'id = ?', array($coachId));
        }
        flash('success', 'اطلاعات کاربر به‌روزرسانی شد.');
    } else {
        $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        $data['created_at'] = date('Y-m-d H:i:s');
        $newId = db_insert('users', $data);
        if ($role === 'coach' && $coachId > 0) {
            db_update('coaches', array('user_id' => $newId), 'id = ?', array($coachId));
        }
        flash('success', 'کاربر جدید با موفقیت ایجاد شد.');
    }
    redirect('users');
}

function handle_user_toggle()
{
    require_admin();
    if (!is_post()) {
        redirect('users');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $user = db_one('SELECT * FROM users WHERE id = ?', array($id));
    if (!$user) {
        flash('danger', 'کاربر مورد نظر یافت نشد.');
        redirect('users');
    }
    if ((int) $user['id'] === (int) current_user()['id']) {
        flash('danger', 'نمی‌توانید حساب کاربری خودتان را غیرفعال کنید.');
        redirect('users');
    }
    $new = ((int) $user['is_active'] === 1) ? 0 : 1;
    if ($new === 0 && $user['role'] === 'admin') {
        $otherAdmins = (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1 AND id <> ?", array($id), 0);
        if ($otherAdmins === 0) {
            flash('danger', 'حداقل یک مدیر فعال باید در سامانه باقی بماند.');
            redirect('users');
        }
    }
    db_update('users', array('is_active' => $new), 'id = ?', array($id));
    flash('success', $new ? 'کاربر فعال شد.' : 'کاربر غیرفعال شد.');
    redirect('users');
}

function handle_user_delete()
{
    require_admin();
    if (!is_post()) {
        redirect('users');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $user = db_one('SELECT * FROM users WHERE id = ?', array($id));
    if (!$user) {
        flash('danger', 'کاربر مورد نظر یافت نشد.');
        redirect('users');
    }
    if ((int) $user['id'] === (int) current_user()['id']) {
        flash('danger', 'نمی‌توانید حساب کاربری خودتان را حذف کنید.');
        redirect('users');
    }
    if ($user['role'] === 'admin') {
        $otherAdmins = (int) db_val("SELECT COUNT(*) FROM users WHERE role = 'admin' AND id <> ?", array($id), 0);
        if ($otherAdmins === 0) {
            flash('danger', 'حداقل یک مدیر باید در سامانه باقی بماند.');
            redirect('users');
        }
    }
    db_update('coaches', array('user_id' => null), 'user_id = ?', array($id));
    db_delete('users', 'id = ?', array($id));
    flash('success', 'کاربر حذف شد.');
    redirect('users');
}
