<?php
declare(strict_types=1);

final class AccountController
{
    public function index(): void
    {
        $errors = [];
        if (is_post() && isset($_POST['mobile'])) {
            $this->saveMobile(); // separate form on the same page
        }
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
        view('account/index', ['title' => t('nav.account'), 'nav' => 'account', 'errors' => $errors, 'u' => Auth::user(),
            'mobile' => (string)DB::value('SELECT mobile FROM {users} WHERE id = ?', [Auth::id()])]);
    }

    /** Staff mobile (required from 4.1). A coach's number is kept on the coach profile too. */
    private function saveMobile(): void
    {
        $raw = post_num('mobile');
        $mobile = Sms::normalizeMobile($raw);
        if ($mobile === null) {
            flash('error', t('v.mobile_required'));
            view('account/index', ['title' => t('nav.account'), 'nav' => 'account', 'errors' => ['mobile' => t('v.mobile_required')],
                'u' => Auth::user(), 'mobile' => $raw]);
            exit;
        }
        DB::run('UPDATE {users} SET mobile = ? WHERE id = ?', [$mobile, Auth::id()]);
        if (Auth::coachId() > 0) {
            DB::run('UPDATE {coaches} SET mobile = ? WHERE id = ?', [$mobile, Auth::coachId()]);
        }
        Activity::log('user.mobile', 'شماره موبایل حساب «' . (Auth::user()['username'] ?? '') . '» ثبت شد', 'account');
        flash('success', t('flash.saved'));
        redirect('account');
    }
}
