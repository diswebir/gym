<?php
/**
 * کنترلر رشته‌های ورزشی
 */

function handle_sports()
{
    require_login();

    $search = get_param('q', '');
    $status = get_param('status', '');
    $where = array();
    $params = array();

    if ($search !== '') {
        $where[] = '(s.name LIKE ? OR s.description LIKE ?)';
        $params[] = like_param($search);
        $params[] = like_param($search);
    }
    if ($status === 'active') {
        $where[] = 's.is_active = 1';
    } elseif ($status === 'inactive') {
        $where[] = 's.is_active = 0';
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $total = (int) db_val("SELECT COUNT(*) FROM sports s $whereSql", $params, 0);
    $pg = paginate($total, 20, int_param('page', 1));

    $sports = db_all(
        "SELECT s.*,
                (SELECT COUNT(*) FROM athlete_sports asx WHERE asx.sport_id = s.id) AS athletes_count,
                (SELECT COUNT(*) FROM classes c WHERE c.sport_id = s.id) AS classes_count
         FROM sports s
         $whereSql
         ORDER BY s.is_active DESC, s.name
         LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
        $params
    );

    view('sports/index', array(
        'pageTitle' => 'رشته‌های ورزشی',
        'pageSub' => 'مدیریت رشته‌های ورزشی باشگاه',
        'sports' => $sports,
        'pg' => $pg,
        'search' => $search,
        'status' => $status,
    ));
}

function handle_sports_save()
{
    require_admin();
    if (!is_post()) {
        redirect('sports');
    }
    csrf_verify();

    $id = (int) post('id', 0);
    $name = limit_str(post('name', ''), 100);
    $description = limit_str(post('description', ''), 2000);
    $isActive = post('is_active', '1') === '1' ? 1 : 0;

    if ($name === '') {
        flash('danger', 'نام رشته ورزشی را وارد کنید.');
        redirect('sports');
    }

    $duplicate = (int) db_val('SELECT COUNT(*) FROM sports WHERE name = ? AND id <> ?', array($name, $id), 0);
    if ($duplicate > 0) {
        flash('danger', 'رشته‌ای با این نام از قبل ثبت شده است.');
        redirect('sports');
    }

    if ($id > 0) {
        $existing = db_one('SELECT id FROM sports WHERE id = ?', array($id));
        if (!$existing) {
            flash('danger', 'رشته مورد نظر یافت نشد.');
            redirect('sports');
        }
        db_update('sports', array(
            'name' => $name,
            'description' => $description,
            'is_active' => $isActive,
        ), 'id = ?', array($id));
        flash('success', 'رشته ورزشی با موفقیت ویرایش شد.');
    } else {
        db_insert('sports', array(
            'name' => $name,
            'description' => $description,
            'is_active' => $isActive,
            'created_at' => date('Y-m-d H:i:s'),
        ));
        flash('success', 'رشته ورزشی جدید با موفقیت ثبت شد.');
    }
    redirect('sports');
}

function handle_sports_toggle()
{
    require_admin();
    if (!is_post()) {
        redirect('sports');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $sport = db_one('SELECT * FROM sports WHERE id = ?', array($id));
    if (!$sport) {
        flash('danger', 'رشته مورد نظر یافت نشد.');
        redirect('sports');
    }
    $new = ((int) $sport['is_active'] === 1) ? 0 : 1;
    db_update('sports', array('is_active' => $new), 'id = ?', array($id));
    flash('success', $new ? 'رشته فعال شد.' : 'رشته غیرفعال شد.');
    redirect('sports');
}

function handle_sports_delete()
{
    require_admin();
    if (!is_post()) {
        redirect('sports');
    }
    csrf_verify();
    $id = (int) post('id', 0);
    $sport = db_one('SELECT * FROM sports WHERE id = ?', array($id));
    if (!$sport) {
        flash('danger', 'رشته مورد نظر یافت نشد.');
        redirect('sports');
    }
    $classes = (int) db_val('SELECT COUNT(*) FROM classes WHERE sport_id = ?', array($id), 0);
    if ($classes > 0) {
        flash('danger', 'این رشته دارای ' . fa_num($classes) . ' کلاس است و قابل حذف نیست. ابتدا کلاس‌ها را حذف یا جابه‌جا کنید.');
        redirect('sports');
    }
    db_delete('athlete_sports', 'sport_id = ?', array($id));
    db_delete('sports', 'id = ?', array($id));
    flash('success', 'رشته ورزشی حذف شد.');
    redirect('sports');
}
