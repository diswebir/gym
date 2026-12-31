<?php
/**
 * کنترلر پروفایل کاربر
 */

function handle_profile()
{
    require_login();

    $user = current_user();
    if (is_post()) {
        csrf_verify();
        $fullName = limit_str(post('full_name', ''), 150);
        $email = limit_str(post('email', ''), 150);
        $phone = limit_str(en_digits(post('phone', '')), 30);
        $currentPassword = (string) post('current_password', '');
        $newPassword = (string) post('new_password', '');
        $newPassword2 = (string) post('new_password2', '');

        if ($fullName === '') {
            flash('danger', 'نام و نام خانوادگی را وارد کنید.');
            redirect('profile');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'آدرس ایمیل معتبر نیست.');
            redirect('profile');
        }
        if ($email !== '') {
            $dup = (int) db_val('SELECT COUNT(*) FROM users WHERE email = ? AND id <> ?', array($email, (int) $user['id']), 0);
            if ($dup > 0) {
                flash('danger', 'این ایمیل برای کاربر دیگری ثبت شده است.');
                redirect('profile');
            }
        }
        $data = array(
            'full_name' => $fullName,
            'email' => $email !== '' ? $email : null,
            'phone' => $phone !== '' ? $phone : null,
        );
        if ($newPassword !== '') {
            if (!password_verify($currentPassword, $user['password_hash'])) {
                flash('danger', 'رمز عبور فعلی نادرست است.');
                redirect('profile');
            }
            if (strlen($newPassword) < 6) {
                flash('danger', 'رمز عبور جدید باید حداقل ۶ کاراکتر باشد.');
                redirect('profile');
            }
            if ($newPassword !== $newPassword2) {
                flash('danger', 'تکرار رمز عبور جدید با رمز عبور یکسان نیست.');
                redirect('profile');
            }
            $data['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
        }
        db_update('users', $data, 'id = ?', array((int) $user['id']));
        flash('success', 'اطلاعات پروفایل با موفقیت به‌روزرسانی شد.');
        redirect('profile');
    }

    view('profile/index', array(
        'pageTitle' => 'پروفایل من',
        'pageSub' => 'مشخصات حساب کاربری شما',
        'user' => $user,
    ));
}
