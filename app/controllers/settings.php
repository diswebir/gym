<?php
/**
 * کنترلر تنظیمات و پروفایل
 */

function handle_settings()
{
    require_admin();

    $dbInfo = array(
        'driver' => Database::driver() === 'sqlite' ? 'SQLite' : 'MySQL / MariaDB',
        'database' => Database::driver() === 'sqlite' ? 'storage/gym.sqlite' : Database::config()['database'],
        'php' => PHP_VERSION,
    );
    if (Database::driver() === 'mysql') {
        try {
            $ver = Database::val('SELECT VERSION()', array(), '');
            $dbInfo['server'] = $ver;
        } catch (Exception $ex) {
            $dbInfo['server'] = '—';
        }
    }

    view('settings/index', array(
        'pageTitle' => 'تنظیمات',
        'pageSub' => 'تنظیمات کلی سامانه',
        'dbInfo' => $dbInfo,
    ));
}

function handle_settings_save()
{
    require_admin();
    if (!is_post()) {
        redirect('settings');
    }
    csrf_verify();

    $clubName = limit_str(post('club_name', ''), 150);
    $currency = limit_str(post('currency', ''), 30);
    $newPassword = (string) post('new_password', '');
    $newPassword2 = (string) post('new_password2', '');
    $currentPassword = (string) post('current_password', '');

    if ($clubName !== '') {
        set_setting('club_name', $clubName);
    }
    if ($currency !== '') {
        set_setting('currency', $currency);
    }

    if ($newPassword !== '' || $newPassword2 !== '' || $currentPassword !== '') {
        $user = current_user();
        if (!password_verify($currentPassword, $user['password_hash'])) {
            flash('danger', 'رمز عبور فعلی نادرست است.');
            redirect('settings');
        }
        if (strlen($newPassword) < 6) {
            flash('danger', 'رمز عبور جدید باید حداقل ۶ کاراکتر باشد.');
            redirect('settings');
        }
        if ($newPassword !== $newPassword2) {
            flash('danger', 'تکرار رمز عبور جدید با رمز عبور یکسان نیست.');
            redirect('settings');
        }
        db_update('users', array('password_hash' => password_hash($newPassword, PASSWORD_DEFAULT)), 'id = ?', array((int) $user['id']));
        flash('success', 'رمز عبور شما با موفقیت تغییر یافت.');
        redirect('settings');
    }

    flash('success', 'تنظیمات با موفقیت ذخیره شد.');
    redirect('settings');
}
