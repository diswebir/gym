<?php
declare(strict_types=1);

final class CoachesController
{
    public function index(): void
    {
        $coaches = DB::all(
            "SELECT co.*, u.username, u.is_active AS login_active, u.last_login_at,
                (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR '، ') FROM {coach_sports} cs JOIN {sports} s ON s.id = cs.sport_id WHERE cs.coach_id = co.id) AS sports,
                (SELECT COUNT(*) FROM {classes} c WHERE c.coach_id = co.id AND c.is_active = 1) AS classes
             FROM {coaches} co LEFT JOIN {users} u ON u.coach_id = co.id
             ORDER BY co.is_active DESC, co.full_name"
        );
        view('coaches/index', ['title' => t('nav.coaches'), 'nav' => 'coaches', 'coaches' => $coaches]);
    }

    public function form(): void
    {
        $id = get_int('id');
        $coach = ['id' => 0, 'full_name' => '', 'mobile' => '', 'national_code' => '', 'bio' => '', 'is_active' => 1, 'pay_mode' => 'none', 'pay_rate' => 0,
            'sport_ids' => [], 'username' => '', 'login_active' => 1, 'has_login' => false];
        if ($id) {
            $row = DB::one('SELECT * FROM {coaches} WHERE id = ?', [$id]) ?? abort(404);
            $coach = array_merge($coach, $row);
            $coach['pay_rate_display'] = (int)$row['pay_rate'] === 0 ? '' : ($row['pay_mode'] === 'session' ? amount_fa((int)$row['pay_rate']) : (string)(int)$row['pay_rate']);
            $coach['sport_ids'] = array_map('intval', array_column(DB::all('SELECT sport_id FROM {coach_sports} WHERE coach_id = ?', [$id]), 'sport_id'));
            $u = DB::one('SELECT username, is_active FROM {users} WHERE coach_id = ?', [$id]);
            if ($u) {
                $coach['username'] = $u['username'];
                $coach['login_active'] = (int)$u['is_active'];
                $coach['has_login'] = true;
            }
        }
        $this->render($coach, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        if ($id && !DB::one('SELECT id FROM {coaches} WHERE id = ?', [$id])) {
            abort(404);
        }
        $existingUser = $id ? DB::one('SELECT id, username FROM {users} WHERE coach_id = ?', [$id]) : null;
        $allSports = array_map('intval', array_column(DB::all('SELECT id FROM {sports}'), 'id'));
        $sportIds = array_values(array_intersect($allSports, array_map('intval', (array)($_POST['sport_ids'] ?? []))));

        $data = [
            'full_name' => post_str('full_name', 150),
            'mobile' => post_num('mobile'),
            'national_code' => post_num('national_code'),
            'bio' => post_str('bio', 2000),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'pay_mode' => in_array(post_str('pay_mode', 10), ['none', 'session', 'percent'], true) ? post_str('pay_mode', 10) : 'none',
        ];
        $rateRaw = post_num('pay_rate');
        if ($data['pay_mode'] === 'percent') {
            $data['pay_rate'] = ctype_digit($rateRaw) ? (int)$rateRaw : -1;
        } elseif ($data['pay_mode'] === 'session') {
            $data['pay_rate'] = $rateRaw === '' ? -1 : (parse_amount($rateRaw) ?? -1);
        } else {
            $data['pay_rate'] = 0;
        }
        $username = mb_strtolower(post_str('username', 60));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $loginActive = isset($_POST['login_active']) ? 1 : 0;

        $errors = [];
        if ($data['full_name'] === '') {
            $errors['full_name'] = t('v.required');
        }
        $mobile = Sms::normalizeMobile($data['mobile']);
        if ($mobile === null) {
            $errors['mobile'] = t('v.mobile_required');
        } else {
            $data['mobile'] = $mobile;
        }
        if ($data['national_code'] !== '') {
            if (!valid_national_code($data['national_code'])) {
                $errors['national_code'] = t('v.ncode');
            } elseif ((int)DB::value('SELECT COUNT(*) FROM {coaches} WHERE national_code = ? AND id <> ?', [$data['national_code'], $id]) > 0) {
                $errors['national_code'] = t('v.ncode_taken');
            }
        }
        if ($data['pay_mode'] === 'percent' && ($data['pay_rate'] < 0 || $data['pay_rate'] > 100)) {
            $errors['pay_rate'] = 'درصد باید عددی بین ۰ تا ۱۰۰ باشد.';
        } elseif ($data['pay_mode'] === 'session' && $data['pay_rate'] < 0) {
            $errors['pay_rate'] = t('v.amount');
        }
        // Optional login account for the coach.
        if ($username !== '') {
            if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
                $errors['username'] = t('v.username');
            } elseif ((int)DB::value('SELECT COUNT(*) FROM {users} WHERE username = ? AND id <> ?', [$username, (int)($existingUser['id'] ?? 0)]) > 0) {
                $errors['username'] = t('v.username_taken');
            }
            if ((!$existingUser || $password !== '') && mb_strlen($password) < 8) {
                $errors['password'] = t('v.password');
            }
        }
        if ($errors) {
            $this->render(array_merge($data, ['id' => $id, 'sport_ids' => $sportIds, 'username' => $username, 'pay_rate_display' => $rateRaw,
                'login_active' => $loginActive, 'has_login' => (bool)$existingUser]), $errors);
            return;
        }
        foreach (['national_code', 'bio'] as $k) {
            $data[$k] = $data[$k] === '' ? null : $data[$k];
        }

        DB::transaction(function () use (&$id, $data, $sportIds, $username, $password, $loginActive, $existingUser) {
            if ($id) {
                DB::update('coaches', $data, $id);
            } else {
                $data['created_at'] = now_sql();
                $id = DB::insert('coaches', $data);
            }
            DB::run('DELETE FROM {coach_sports} WHERE coach_id = ?', [$id]);
            foreach ($sportIds as $sid) {
                DB::run('INSERT INTO {coach_sports} (coach_id, sport_id) VALUES (?, ?)', [$id, $sid]);
            }
            if ($username !== '') {
                // A deactivated coach profile also disables its login.
                $active = ($loginActive && $data['is_active']) ? 1 : 0;
                if ($existingUser) {
                    $upd = ['username' => $username, 'full_name' => $data['full_name'], 'mobile' => $data['mobile'], 'is_active' => $active];
                    if ($password !== '') {
                        $upd['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
                    }
                    DB::update('users', $upd, (int)$existingUser['id']);
                } else {
                    DB::insert('users', [
                        'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $data['full_name'], 'mobile' => $data['mobile'], 'role' => 'coach', 'coach_id' => $id,
                        'is_active' => $active, 'created_at' => now_sql(),
                    ]);
                }
            } elseif ($existingUser) {
                DB::run('UPDATE {users} SET is_active = 0 WHERE id = ?', [(int)$existingUser['id']]);
            }
        });
        flash('success', t('flash.saved'));
        redirect('coaches');
    }

    public function delete(): void
    {
        require_post();
        $id = get_int('id');
        if ((int)DB::value('SELECT COUNT(*) FROM {classes} WHERE coach_id = ?', [$id]) > 0) {
            flash('error', 'این مربی کلاس دارد. ابتدا کلاس‌ها را به مربی دیگری بدهید یا مربی را غیرفعال کنید.');
            redirect('coaches');
        }
        DB::transaction(function () use ($id) {
            DB::run("DELETE FROM {users} WHERE coach_id = ? AND role = 'coach'", [$id]);
            DB::run('DELETE FROM {coaches} WHERE id = ?', [$id]);
        });
        flash('success', t('flash.deleted'));
        redirect('coaches');
    }

    private function render(array $coach, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('coaches/form', [
            'title' => $coach['id'] ? 'ویرایش مربی' : 'مربی جدید',
            'nav' => 'coaches', 'coach' => $coach, 'errors' => $errors,
            'sports' => DB::all('SELECT id, name, is_active FROM {sports} ORDER BY name'),
        ]);
    }
}
