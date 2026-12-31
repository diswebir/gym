<?php
declare(strict_types=1);

final class AccountController
{
    public function index(): void
    {
        $errors = [];
        if (is_post()) {
            $current = is_string($_POST['current'] ?? null) ? $_POST['current'] : '';
            $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
            $confirm = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';
            $hash = (string)DB::value('SELECT password_hash FROM {users} WHERE id = ?', [Auth::id()]);
            if (!password_verify($current, $hash)) {
                $errors['current'] = t('v.password_current');
            }
            if (mb_strlen($new) < 8) {
                $errors['new'] = t('v.password');
            } elseif ($new !== $confirm) {
                $errors['confirm'] = t('v.password_match');
            }
            if (!$errors) {
                DB::run('UPDATE {users} SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), Auth::id()]);
                session_regenerate_id(true);
                flash('success', t('flash.password_changed'));
                redirect('account');
            }
            flash('error', t('v.form'));
        }
        view('account/index', ['title' => t('nav.account'), 'nav' => 'account', 'errors' => $errors, 'u' => Auth::user()]);
    }
}
