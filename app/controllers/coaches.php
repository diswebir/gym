<?php
/**
 * کنترلر مربیان باشگاه
 */

function handle_coaches()
{
    require_login();

    $editId = int_param('edit', 0);
    $editRow = null;
    if ($editId > 0) {
        $editRow = db_one('SELECT * FROM coaches WHERE id = ?', array($editId));
    }

    $search = get_param('q', '');
    $where = array();
    $params = array();
    if ($search !== '') {
        $where[] = '(c.first_name LIKE ? OR c.last_name LIKE ? OR c.phone LIKE ? OR c.specialty LIKE ?)';
        $like = like_param($search);
        $params = array($like, $like, $like, $like);
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
    $pg = paginate((int) db_val("SELECT COUNT(*) FROM coaches c $whereSql", $params, 0), 20, int_param('page', 1));

    $coaches = db_all(
        "SELECT c.*,
                (SELECT COUNT(*) FROM classes cl WHERE cl.coach_id = c.id) AS classes_count
         FROM coaches c
         $whereSql
         ORDER BY c.is_active DESC, c.last_name, c.first_name
         LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
        $params
    );

    // کاربران آزاد (برای اتصال به مربی) — فقط مدیر
    $users = array();
    if (is_admin()) {
        $users = db_all("SELECT id, full_name, username, role FROM users ORDER BY full_name");
    }

    view('coaches/index', array(
        'pageTitle' => 'مربیان',
        'pageSub' => 'مدیریت مربیان باشگاه',
        'coaches' => $coaches,
        'editRow' => $editRow,
        'pg' => $pg,
        'search' => $search,
        'users' => $users,
    ));
}

function handle_coaches_save()
{
    require_admin();
    if (!is_post()) {
        redirect('coaches');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $firstName = limit_str(post('first_name', ''), 80);
    $lastName = limit_str(post('last_name', ''), 80);
    $phone = limit_str(en_digits(post('phone', '')), 30);
    $email = limit_str(post('email', ''), 150);
    $specialty = limit_str(post('specialty', ''), 150);
    $bio = limit_str(post('bio', ''), 2000);
    $isActive = post('is_active', '1') === '1' ? 1 : 0;
    $userId = (int) post('user_id', 0);

    if ($firstName === '' || $lastName === '') {
        flash('danger', 'نام و نام خانوادگی مربی را وارد کنید.');
        redirect('coaches');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('danger', 'آدرس ایمیل معتبر نیست.');
        redirect('coaches');
    }
    if ($userId > 0) {
        $user = db_one('SELECT id FROM users WHERE id = ?', array($userId));
        if (!$user) {
            $userId = 0;
        } else {
            $taken = (int) db_val('SELECT COUNT(*) FROM coaches WHERE user_id = ? AND id <> ?', array($userId, $id), 0);
            if ($taken > 0) {
                flash('danger', 'این حساب کاربری به مربی دیگری متصل شده است.');
                redirect('coaches');
            }
        }
    }

    $data = array(
        'user_id' => $userId > 0 ? $userId : null,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'phone' => $phone !== '' ? $phone : null,
        'email' => $email !== '' ? $email : null,
        'specialty' => $specialty !== '' ? $specialty : null,
        'bio' => $bio !== '' ? $bio : null,
        'is_active' => $isActive,
    );

    if ($id > 0) {
        $existing = db_one('SELECT id FROM coaches WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'مربی مورد نظر یافت نشد.');
            redirect('coaches');
        }
        db_update('coaches', $data, 'id = ?', array($id));
        if ($userId > 0) {
            db_update('users', array('coach_id' => $id), 'id = ?', array($userId));
        }
        flash('success', 'اطلاعات مربی با موفقیت ویرایش شد.');
    } else {
        $data['created_at'] = date('Y-m-d H:i:s');
        $newId = db_insert('coaches', $data);
        if ($userId > 0) {
            db_update('users', array('coach_id' => $newId), 'id = ?', array($userId));
        }
        flash('success', 'مربی جدید با موفقیت ثبت شد.');
    }
    redirect('coaches');
}

function handle_coaches_toggle()
{
    require_admin();
    if (!is_post()) {
        redirect('coaches');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $coach = db_one('SELECT * FROM coaches WHERE id = ?', array($id));
    if (!$coach) {
        flash('danger', 'مربی مورد نظر یافت نشد.');
        redirect('coaches');
    }
    $new = ((int) $coach['is_active'] === 1) ? 0 : 1;
    db_update('coaches', array('is_active' => $new), 'id = ?', array($id));
    flash('success', $new ? 'مربی فعال شد.' : 'مربی غیرفعال شد.');
    redirect('coaches');
}

function handle_coaches_delete()
{
    require_admin();
    if (!is_post()) {
        redirect('coaches');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $coach = db_one('SELECT * FROM coaches WHERE id = ?', array($id));
    if (!$coach) {
        flash('danger', 'مربی مورد نظر یافت نشد.');
        redirect('coaches');
    }
    $classes = (int) db_val('SELECT COUNT(*) FROM classes WHERE coach_id = ?', array($id), 0);
    if ($classes > 0) {
        flash('danger', 'این مربی ' . fa_num($classes) . ' کلاس فعال دارد و قابل حذف نیست. ابتدا مربی کلاس‌ها را تغییر دهید.');
        redirect('coaches');
    }
    db_update('users', array('coach_id' => null), 'coach_id = ?', array($id));
    db_delete('coaches', 'id = ?', array($id));
    flash('success', 'مربی حذف شد.');
    redirect('coaches');
}
