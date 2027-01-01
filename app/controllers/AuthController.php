<?php
declare(strict_types=1);

final class AuthController
{
    public function login(): void
    {
        $username = '';
        $error = '';
        if (is_post()) {
            $username = post_str('username', 60);
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $result = Auth::attempt($username, $password);
            if ($result === 'ok') {
                redirect('dashboard');
            }
            $error = $result === 'locked' ? t('flash.login_locked') : t('flash.login_failed');
            http_response_code($result === 'locked' ? 429 : 200);
        }
        view('auth/login', ['username' => $username, 'error' => $error, 'title' => 'ورود', 'authLayout' => true], 'layout/guest');
    }

    public function logout(): void
    {
        require_post();
        Auth::logout();
        session_start();
        flash('info', 'از حساب کاربری خارج شدید.');
        redirect('auth/login');
    }
}
