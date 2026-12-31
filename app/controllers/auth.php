<?php
/**
 * کنترلر احراز هویت: ورود / خروج
 */

function handle_login()
{
    if (is_logged_in()) {
        redirect('dashboard');
    }
    $error = null;
    if (is_post()) {
        csrf_verify();
        $username = post('username', '');
        $password = post('password', '');
        $error = attempt_login($username, $password);
        if ($error === null) {
            flash('success', 'خوش آمدید! ورود شما با موفقیت انجام شد.');
            redirect('dashboard');
        }
        with_input(array('username' => $username));
    }
    view_plain('auth/login', array(
        'error' => $error,
        'clubName' => setting('club_name', 'سامانه مدیریت باشگاه'),
    ));
}

function handle_logout()
{
    logout();
    start_session();
    flash('info', 'از حساب کاربری خود خارج شدید.');
    redirect('login');
}
