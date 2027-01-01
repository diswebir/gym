<?php
declare(strict_types=1);

/**
 * Admin accounts (several admins per club). Coach logins stay on the coach screen.
 * Guard rails: an admin cannot deactivate themselves, and the last active admin can never be
 * deactivated, so the club can't lock itself out.
 */
final class UsersController
{
    public function index(): void
    {
        $users = DB::all(
            "SELECT u.id, u.username, u.full_name, u.role, u.is_active, u.last_login_at, u.created_at, co.full_name AS coach_name, u.coach_id
             FROM {users} u LEFT JOIN {coaches} co ON co.id = u.coach_id
             ORDER BY u.role = 'admin' DESC, u.is_active DESC, u.full_name"
        );
        view('users/index', ['title' => t('nav.users'), 'nav' => 'users', 'users' => $users, 'me' => Auth::id()]);
    }

    public function form(): void
    {
        $id = get_int('id');
        $u = ['id' => 0, 'username' => '', 'full_name' => '', 'mobile' => '', 'is_active' => 1];
        if ($id) {
            $u = DB::one("SELECT id, username, full_name, mobile, is_active FROM {users} WHERE id = ? AND role = 'admin'", [$id]) ?? abort(404);
        }
        $this->render($u, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        $existing = $id ? (DB::one("SELECT * FROM {users} WHERE id = ? AND role = 'admin'", [$id]) ?? abort(404)) : null;
        $data = [
            'full_name' => post_str('full_name', 150),
            'username' => mb_strtolower(post_str('username', 60)),
            'mobile' => post_num('mobile'),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $password2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
        $errors = [];
        if ($data['full_name'] === '') {
            $errors['full_name'] = t('v.required');
        }
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $data['username'])) {
            $errors['username'] = t('v.username');
        } elseif ((int)DB::value('SELECT COUNT(*) FROM {users} WHERE username = ? AND id <> ?', [$data['username'], $id]) > 0) {
            $errors['username'] = t('v.username_taken');
        }
        $mobile = Sms::normalizeMobile($data['mobile']);
        if ($mobile === null) {
            $errors['mobile'] = t('v.mobile_required');
        } else {
            $data['mobile'] = $mobile;
        }
        if (!$existing || $password !== '') {
            if (mb_strlen($password) < 8) {
                $errors['password'] = t('v.password');
            } elseif ($password !== $password2) {
                $errors['password2'] = t('v.password_match');
            }
        }
        if ($existing && !$data['is_active']) {
            if ((int)$existing['id'] === Auth::id()) {
                $errors['is_active'] = 'نمی‌توانید حساب خودتان را غیرفعال کنید.';
            } elseif ($this->activeAdmins() <= 1 && (int)$existing['is_active']) {
                $errors['is_active'] = 'دست‌کم یک مدیر فعال باید باقی بماند.';
            }
        }
        if ($errors) {
            $this->render(array_merge($data, ['id' => $id]), $errors);
            return;
        }
        if ($password !== '') {
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        if ($existing) {
            DB::update('users', $data, $id);
            Activity::log('user.update', 'حساب مدیر «' . $data['username'] . '» ویرایش شد', 'users');
            flash('success', t('flash.saved'));
        } else {
            $data += ['role' => 'admin', 'created_at' => now_sql()];
            DB::insert('users', $data);
            Activity::log('user.create', 'مدیر جدید «' . $data['username'] . '» اضافه شد', 'users');
            flash('success', t('flash.created'));
        }
        redirect('users');
    }

    public function toggle(): void
    {
        require_post();
        $id = get_int('id');
        $u = DB::one("SELECT * FROM {users} WHERE id = ? AND role = 'admin'", [$id]) ?? abort(404);
        $active = (int)$u['is_active'];
        if ($active && $id === Auth::id()) {
            flash('error', 'نمی‌توانید حساب خودتان را غیرفعال کنید.');
        } elseif ($active && $this->activeAdmins() <= 1) {
            flash('error', 'دست‌کم یک مدیر فعال باید باقی بماند.');
        } else {
            DB::run('UPDATE {users} SET is_active = ? WHERE id = ?', [$active ? 0 : 1, $id]);
            Activity::log('user.toggle', 'حساب «' . $u['username'] . '» ' . ($active ? 'غیرفعال' : 'فعال') . ' شد', 'users');
            flash('success', t('flash.saved'));
        }
        redirect('users');
    }

    private function activeAdmins(): int
    {
        return (int)DB::value("SELECT COUNT(*) FROM {users} WHERE role = 'admin' AND is_active = 1");
    }

    private function render(array $u, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('users/form', ['title' => $u['id'] ? 'ویرایش مدیر' : 'مدیر جدید', 'nav' => 'users', 'u' => $u, 'errors' => $errors, 'me' => Auth::id()]);
    }
}
