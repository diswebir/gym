<?php
declare(strict_types=1);

final class AthletesController
{
    private const PER_PAGE = 30;

    public function index(): void
    {
        $admin = Auth::isAdmin();
        $q = get_str('q');
        $status = get_str('status', 10) ?: 'active';
        $sportId = get_int('sport');
        $page = max(1, get_int('page'));

        $where = ['1 = 1'];
        $params = [];
        if (!$admin) {
            $where[] = "a.id IN (SELECT e.athlete_id FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id WHERE e.status = 'active' AND c.coach_id = :coach)";
            $params['coach'] = Auth::coachId();
        }
        if ($status === 'debtors' && $admin) {
            $where[] = "(COALESCE((SELECT SUM(c.amount - c.discount) FROM {charges} c WHERE c.athlete_id = a.id AND c.status = 'open'), 0)
                       - COALESCE((SELECT SUM(p.amount) FROM {payments} p WHERE p.athlete_id = a.id AND p.status = 'ok'), 0)) > 0";
        } elseif ($status === 'active') {
            $where[] = 'a.is_active = 1';
        } elseif ($status === 'inactive') {
            $where[] = 'a.is_active = 0';
        } elseif ($status === 'nomobile') {
            $where[] = "(a.mobile IS NULL OR a.mobile = '')"; // records from before mobile became required
        }
        if ($q !== '') {
            $where[] = '(CONCAT(a.first_name, " ", a.last_name) LIKE :q1 OR a.mobile LIKE :q2 OR a.national_code LIKE :q3)';
            $like = '%' . addcslashes(to_latin_digits($q), '%_\\') . '%';
            $params['q1'] = '%' . addcslashes($q, '%_\\') . '%';
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        if ($sportId) {
            $where[] = 'a.id IN (SELECT athlete_id FROM {athlete_sports} WHERE sport_id = :sport)';
            $params['sport'] = $sportId;
        }
        $w = implode(' AND ', $where);
        $total = (int)DB::value("SELECT COUNT(*) FROM {athletes} a WHERE $w", $params);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $params['lim'] = self::PER_PAGE;
        $params['off'] = ($page - 1) * self::PER_PAGE;
        $athletes = DB::all(
            "SELECT a.*,
                (SELECT GROUP_CONCAT(s.name ORDER BY s.name SEPARATOR '، ') FROM {athlete_sports} x JOIN {sports} s ON s.id = x.sport_id WHERE x.athlete_id = a.id) AS sports,
                (SELECT COUNT(*) FROM {enrollments} e WHERE e.athlete_id = a.id AND e.status = 'active') AS classes
             FROM {athletes} a WHERE $w ORDER BY a.last_name, a.first_name LIMIT :lim OFFSET :off",
            $params
        );
        $balances = $admin ? Ledger::balances(array_column($athletes, 'id')) : [];
        view('athletes/index', [
            'title' => t('nav.athletes'), 'nav' => 'athletes', 'athletes' => $athletes, 'admin' => $admin, 'balances' => $balances,
            'q' => $q, 'status' => $status, 'sportId' => $sportId, 'page' => $page, 'pages' => $pages, 'total' => $total,
            'sports' => DB::all('SELECT id, name FROM {sports} ORDER BY name'),
        ]);
    }

    public function show(): void
    {
        $id = get_int('id');
        if (!Auth::canAccessAthlete($id)) {
            abort(Auth::isAdmin() ? 404 : 403, t('flash.forbidden'));
        }
        $a = DB::one('SELECT * FROM {athletes} WHERE id = ?', [$id]) ?? abort(404);
        $sports = DB::all(
            'SELECT x.*, s.name FROM {athlete_sports} x JOIN {sports} s ON s.id = x.sport_id WHERE x.athlete_id = ? ORDER BY s.name',
            [$id]
        );
        $enrollments = DB::all(
            'SELECT e.*, c.title, c.days_mask, c.start_time, c.end_time, c.coach_id, s.name AS sport_name
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id JOIN {sports} s ON s.id = c.sport_id
             WHERE e.athlete_id = ? ORDER BY e.status = \'active\' DESC, e.start_date DESC',
            [$id]
        );
        $assessments = DB::all(
            'SELECT m.*, s.name AS sport_name, u.full_name AS recorder
             FROM {assessments} m LEFT JOIN {sports} s ON s.id = m.sport_id LEFT JOIN {users} u ON u.id = m.recorded_by
             WHERE m.athlete_id = ? ORDER BY m.assessed_on DESC, m.id DESC',
            [$id]
        );
        $attendance = DB::all(
            'SELECT t.session_date, t.status, c.title FROM {attendance} t JOIN {classes} c ON c.id = t.class_id
             WHERE t.athlete_id = ? ORDER BY t.session_date DESC LIMIT 60',
            [$id]
        );
        $attStats = DB::one(
            "SELECT COUNT(*) AS total, SUM(status IN ('present','late')) AS present FROM {attendance} WHERE athlete_id = ?",
            [$id]
        );

        // Timeline: assessments + attendance + enrollments, newest first.
        $timeline = [];
        foreach ($assessments as $m) {
            $timeline[] = ['date' => $m['assessed_on'], 'type' => 'assessment', 'row' => $m];
        }
        foreach ($attendance as $t) {
            $timeline[] = ['date' => $t['session_date'], 'type' => 'attendance', 'row' => $t];
        }
        foreach ($enrollments as $en) {
            $timeline[] = ['date' => $en['start_date'], 'type' => 'enrollment', 'row' => $en];
        }
        usort($timeline, static fn($x, $y) => strcmp($y['date'], $x['date']));
        $timeline = array_slice($timeline, 0, 40);

        // Chart series: weight, score, and each custom metric (oldest -> newest).
        $series = [];
        foreach (array_reverse($assessments) as $m) {
            if ($m['weight'] !== null) {
                $series['وزن (کیلوگرم)'][] = [$m['assessed_on'], (float)$m['weight']];
            }
            if ($m['score'] !== null) {
                $series['امتیاز ارزیابی'][] = [$m['assessed_on'], (float)$m['score']];
            }
            if ($m['metric_name'] !== null && $m['metric_value'] !== null) {
                $series[$m['metric_name']][] = [$m['assessed_on'], (float)$m['metric_value']];
            }
        }

        $admin = Auth::isAdmin();
        // v3 (ADR-008 amended): coaches see a READ-ONLY summary for their own athletes
        // (canAccessAthlete above already proved the athlete is in one of their classes).
        $canFinance = Auth::canSeeAthleteFinance($id);
        $want = get_str('tab', 10);
        $tab = ($canFinance && $want === 'finance') ? 'finance' : (($admin && $want === 'plans') ? 'plans' : 'overview');
        $memberships = Membership::forAthlete($id);
        $finance = null;
        if ($canFinance) {
            $finance = Ledger::statement($id);
            if (!$admin) {
                // Strip everything a coach must not see: payments, receipts, settled/void charges.
                $finance = [
                    'balance' => $finance['balance'], 'overdue' => $finance['overdue'],
                    'charges' => array_values(array_filter($finance['charges'], static fn($c) => in_array($c['state'], ['unpaid', 'partial', 'overdue'], true))),
                    'readonly' => true,
                ];
            }
        }
        $portal = $admin ? DB::one('SELECT * FROM {athlete_accounts} WHERE athlete_id = ?', [$id]) : null;
        $activeEnrollments = array_values(array_filter($enrollments, static fn($x) => $x['status'] === 'active'));

        $metricNames = array_column(DB::all(
            'SELECT DISTINCT metric_name FROM {assessments} WHERE metric_name IS NOT NULL ORDER BY metric_name LIMIT 50'
        ), 'metric_name');

        view('athletes/show', [
            'title' => $a['first_name'] . ' ' . $a['last_name'], 'nav' => 'athletes', 'a' => $a,
            'sports' => $sports, 'enrollments' => $enrollments, 'assessments' => $assessments,
            'timeline' => $timeline, 'series' => $series, 'attStats' => $attStats, 'admin' => $admin,
            'tab' => $tab, 'finance' => $finance, 'activeEnrollments' => $activeEnrollments, 'canFinance' => $canFinance,
            'portal' => $portal, 'portalInvite' => $_SESSION['_portal_invite'][$id] ?? null,
            'finErrors' => $tab === 'finance' ? ($_SESSION['_fin_errors'] ?? []) : [],
            'finOld' => $tab === 'finance' ? ($_SESSION['_fin_old'] ?? []) : [],
            'allSports' => DB::all('SELECT id, name FROM {sports} WHERE is_active = 1 ORDER BY name'),
            'metricNames' => $metricNames, 'errors' => $_SESSION['_progress_errors'] ?? [],
            'old' => $_SESSION['_progress_old'] ?? [],
            'memberships' => $memberships,
            'plans' => $admin ? DB::all('SELECT * FROM {plans} WHERE is_active = 1 ORDER BY title') : [],
            'planErrors' => $_SESSION['_plan_errors'] ?? [],
            'checkins' => DB::all("SELECT k.checked_at, k.method, k.deducted, k.status, m.title AS plan_title, c.title AS class_title
                FROM {checkins} k LEFT JOIN {memberships} m ON m.id = k.membership_id LEFT JOIN {classes} c ON c.id = k.class_id
                WHERE k.athlete_id = ? ORDER BY k.id DESC LIMIT 10", [$id]),
        ]);
        unset($_SESSION['_progress_errors'], $_SESSION['_progress_old'], $_SESSION['_portal_invite'], $_SESSION['_plan_errors']);
        if ($tab === 'finance') {
            unset($_SESSION['_fin_errors'], $_SESSION['_fin_old']);
        }
    }

    public function form(): void
    {
        $id = get_int('id');
        $a = ['id' => 0, 'first_name' => '', 'last_name' => '', 'national_code' => '', 'mobile' => '', 'birth_date' => null,
            'gender' => '', 'emergency_name' => '', 'emergency_phone' => '', 'photo' => null, 'notes' => '', 'is_active' => 1];
        if ($id) {
            $a = DB::one('SELECT * FROM {athletes} WHERE id = ?', [$id]) ?? abort(404);
        }
        $a['birth_j'] = $a['birth_date'] ? Jdate::fromSql($a['birth_date']) : '';
        $this->render($a, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        $existing = $id ? (DB::one('SELECT * FROM {athletes} WHERE id = ?', [$id]) ?? abort(404)) : null;
        $data = [
            'first_name' => post_str('first_name', 80),
            'last_name' => post_str('last_name', 80),
            'national_code' => post_num('national_code'),
            'mobile' => post_num('mobile'),
            'gender' => post_str('gender', 10),
            'emergency_name' => post_str('emergency_name', 150),
            'emergency_phone' => post_num('emergency_phone'),
            'notes' => post_str('notes', 3000),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $birthJ = post_num('birth_j');
        $errors = [];
        foreach (['first_name', 'last_name'] as $k) {
            if ($data[$k] === '') {
                $errors[$k] = t('v.required');
            }
        }
        if ($data['national_code'] !== '') {
            if (!valid_national_code($data['national_code'])) {
                $errors['national_code'] = t('v.ncode');
            } elseif ((int)DB::value('SELECT COUNT(*) FROM {athletes} WHERE national_code = ? AND id <> ?', [$data['national_code'], $id]) > 0) {
                $errors['national_code'] = t('v.ncode_taken');
            }
        }
        // Required (4.1); siblings may share a parent's number, so it is not unique.
        $mobile = Sms::normalizeMobile($data['mobile']);
        if ($mobile === null) {
            $errors['mobile'] = t('v.mobile_required');
        } else {
            $data['mobile'] = $mobile;
        }
        if ($data['emergency_phone'] !== '' && !valid_phone($data['emergency_phone'])) {
            $errors['emergency_phone'] = t('v.phone');
        }
        if ($data['gender'] !== '' && !in_array($data['gender'], ['male', 'female'], true)) {
            $errors['gender'] = t('v.choice');
        }
        $birth = null;
        if ($birthJ !== '') {
            $birth = Jdate::toSql($birthJ);
            if ($birth === null || $birth > today_sql()) {
                $errors['birth_j'] = t('v.date');
            }
        }
        [$photo, $photoErr] = Upload::photo('photo');
        if ($photoErr) {
            $errors['photo'] = $photoErr;
        }
        if ($errors) {
            Upload::delete($photo);
            $this->render(array_merge($data, ['id' => $id, 'birth_j' => $birthJ, 'photo' => $existing['photo'] ?? null]), $errors);
            return;
        }
        foreach (['national_code', 'gender', 'emergency_name', 'emergency_phone', 'notes'] as $k) {
            $data[$k] = $data[$k] === '' ? null : $data[$k];
        }
        $data['birth_date'] = $birth;
        if ($photo) {
            $data['photo'] = $photo;
        } elseif ($existing && isset($_POST['remove_photo'])) {
            $data['photo'] = null;
        }
        if ($id) {
            DB::update('athletes', $data, $id);
            Activity::log('athlete.update', 'پرونده «' . $data['first_name'] . ' ' . $data['last_name'] . '» ویرایش شد', 'athletes/show', $id);
            if (array_key_exists('photo', $data) && $existing['photo'] && $existing['photo'] !== $data['photo']) {
                Upload::delete($existing['photo']);
            }
            flash('success', t('flash.saved'));
        } else {
            $data['created_at'] = now_sql();
            $id = DB::insert('athletes', $data);
            Activity::log('athlete.create', 'ورزشکار «' . $data['first_name'] . ' ' . $data['last_name'] . '» ثبت شد', 'athletes/show', $id);
            flash('success', t('flash.created'));
        }
        redirect('athletes/show', ['id' => $id]);
    }

    public function delete(): void
    {
        require_post();
        $id = get_int('id');
        $a = DB::one('SELECT photo, first_name, last_name FROM {athletes} WHERE id = ?', [$id]) ?? abort(404);
        // Payment history is financial record: an athlete who has paid can only be deactivated.
        if ((int)DB::value('SELECT COUNT(*) FROM {payments} WHERE athlete_id = ?', [$id]) > 0) {
            flash('error', 'این ورزشکار سابقه پرداخت دارد و برای حفظ سوابق مالی حذف نمی‌شود؛ آن را غیرفعال کنید.');
            redirect('athletes/show', ['id' => $id]);
        }
        DB::run('DELETE FROM {athletes} WHERE id = ?', [$id]);
        Activity::log('athlete.delete', 'ورزشکار «' . $a['first_name'] . ' ' . $a['last_name'] . '» حذف شد');
        Upload::delete($a['photo']);
        flash('success', t('flash.deleted'));
        redirect('athletes');
    }

    /** Streams a stored photo after the same access check as the profile. */
    public function photo(): void
    {
        $id = get_int('id');
        if (!Auth::canAccessAthlete($id)) {
            http_response_code(403);
            exit;
        }
        $name = (string)DB::value('SELECT photo FROM {athletes} WHERE id = ?', [$id]);
        $path = STORAGE_PATH . '/uploads/' . $name;
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $name, $m) || !is_file($path)) {
            http_response_code(404);
            exit;
        }
        $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        header_remove('Content-Security-Policy');
        header('Content-Type: ' . $types[$m[1]]);
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        header("Content-Security-Policy: default-src 'none'");
        readfile($path);
        exit;
    }

    public function sportSave(): void
    {
        require_post();
        $id = get_int('id');
        $sportId = (int)post_num('sport_id');
        if (!DB::one('SELECT id FROM {athletes} WHERE id = ?', [$id]) || !DB::one('SELECT id FROM {sports} WHERE id = ?', [$sportId])) {
            flash('error', t('v.choice'));
            redirect('athletes/show', ['id' => $id]);
        }
        $level = post_str('level', 80);
        $startJ = post_num('started_on');
        $start = $startJ === '' ? null : Jdate::toSql($startJ);
        if ($startJ !== '' && $start === null) {
            flash('error', t('v.date'));
            redirect('athletes/show', ['id' => $id]);
        }
        DB::run(
            'INSERT INTO {athlete_sports} (athlete_id, sport_id, level, started_on) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE level = VALUES(level), started_on = VALUES(started_on)',
            [$id, $sportId, $level ?: null, $start]
        );
        flash('success', t('flash.saved'));
        redirect('athletes/show', ['id' => $id]);
    }

    public function sportRemove(): void
    {
        require_post();
        $id = get_int('id');
        DB::run('DELETE FROM {athlete_sports} WHERE athlete_id = ? AND sport_id = ?', [$id, (int)post_num('sport_id')]);
        flash('success', t('flash.deleted'));
        redirect('athletes/show', ['id' => $id]);
    }

    /** Admin: athlete portal access (enable / disable / set password / one-time invite code). */
    public function portal(): void
    {
        require_post();
        $id = get_int('id');
        $a = DB::one('SELECT id, first_name, last_name, mobile, national_code FROM {athletes} WHERE id = ?', [$id]) ?? abort(404);
        if (!$a['mobile'] && !$a['national_code']) {
            flash('error', 'برای پنل ورزشکار، کد ملی یا موبایل لازم است.');
            redirect('athletes/show', ['id' => $id]);
        }
        $do = post_str('do', 20);
        $name = $a['first_name'] . ' ' . $a['last_name'];
        switch ($do) {
            case 'invite':
            case 'invite_sms':
                $inv = PortalAuth::newInvite($id);
                if ($do === 'invite_sms') {
                    $st = Sms::toAthlete($id, 'invite', ['code' => $inv['code'], 'date' => Jdate::fromSql($inv['expires']),
                        'link' => public_url('portal/activate')]);
                    flash($st === 'failed' ? 'error' : 'success', $st === 'failed' ? 'ارسال پیامک ناموفق بود؛ کد را دستی به ورزشکار بدهید.' : 'کد فعال‌سازی با پیامک ارسال شد.');
                } else {
                    flash('success', 'کد فعال‌سازی ساخته شد.');
                }
                $_SESSION['_portal_invite'][$id] = $inv;
                Activity::log('portal.invite', 'کد فعال‌سازی پنل برای ' . $name . ' ساخته شد', 'athletes/show', $id);
                break;
            case 'password':
                $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
                $pw2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
                if (!PortalAuth::strongEnough($pw) || $pw !== $pw2) {
                    flash('error', $pw !== $pw2 ? t('v.password_match') : 'رمز باید حداقل ۸ کاراکتر و شامل عدد و حرف باشد.');
                    redirect('athletes/show', ['id' => $id]);
                }
                PortalAuth::ensureAccount($id);
                DB::run('UPDATE {athlete_accounts} SET password_hash = ?, is_enabled = 1, invite_hash = NULL, invite_expires = NULL, updated_at = ? WHERE athlete_id = ?',
                    [password_hash($pw, PASSWORD_DEFAULT), now_sql(), $id]);
                Activity::log('portal.password', 'رمز پنل ' . $name . ' توسط مدیر تعیین شد', 'athletes/show', $id);
                flash('success', 'رمز پنل ورزشکار ذخیره و پنل فعال شد.');
                break;
            case 'disable':
            case 'enable':
                PortalAuth::ensureAccount($id);
                DB::run('UPDATE {athlete_accounts} SET is_enabled = ?, updated_at = ? WHERE athlete_id = ?', [$do === 'enable' ? 1 : 0, now_sql(), $id]);
                Activity::log('portal.' . $do, 'پنل ورزشکار ' . $name . ($do === 'enable' ? ' فعال شد' : ' غیرفعال شد'), 'athletes/show', $id);
                flash('success', $do === 'enable' ? 'پنل ورزشکار فعال شد.' : 'دسترسی ورزشکار به پنل قطع شد.');
                break;
            default:
                abort(404);
        }
        redirect('athletes/show', ['id' => $id]);
    }

    /** Printable athlete card with a QR code that opens attendance quick-check (staff only). */
    public function card(): void
    {
        $id = get_int('id');
        if (!Auth::canAccessAthlete($id)) {
            abort(Auth::isAdmin() ? 404 : 403, t('flash.forbidden'));
        }
        $a = DB::one('SELECT * FROM {athletes} WHERE id = ?', [$id]) ?? abort(404);
        $classes = DB::all(
            "SELECT c.title, c.days_mask, c.start_time, s.name AS sport_name FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id
             JOIN {sports} s ON s.id = c.sport_id WHERE e.athlete_id = ? AND e.status = 'active' ORDER BY c.start_time",
            [$id]
        );
        $link = public_url('checkin', ['a' => $id, 'k' => Crypto::tag('checkin|' . $id)]);
        view('athletes/card', ['title' => 'کارت ' . $a['first_name'] . ' ' . $a['last_name'], 'a' => $a, 'classes' => $classes,
            'qr' => Qr::svg($link, 'کد QR حضور سریع ' . $a['first_name'] . ' ' . $a['last_name']), 'link' => $link], 'layout/print');
    }

    private function render(array $a, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('athletes/form', [
            'title' => $a['id'] ? 'ویرایش ورزشکار' : 'ورزشکار جدید', 'nav' => 'athletes', 'a' => $a, 'errors' => $errors,
        ]);
    }
}
