<?php
declare(strict_types=1);

/**
 * Athlete self-service portal (v3). Read-only views of the signed-in athlete's OWN data.
 * Every query below is scoped by PortalAuth::id(); no route takes an athlete id from the request,
 * and object ids that do come from the request (receipt id) are checked against it (IDOR-safe).
 */
final class PortalController
{
    public function login(): void
    {
        $login = '';
        $error = '';
        if (is_post()) {
            $login = post_str('login', 20);
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $r = PortalAuth::attempt($login, $pw);
            if ($r === 'ok') {
                redirect('portal');
            }
            $error = $r === 'locked' ? t('flash.login_locked') : 'کد ملی / موبایل یا رمز عبور اشتباه است، یا پنل شما فعال نشده است.';
            http_response_code($r === 'locked' ? 429 : 200);
        }
        view('portal/login', ['title' => 'ورود ورزشکاران', 'login' => $login, 'error' => $error, 'authLayout' => true, 'portalPitch' => true], 'layout/guest');
    }

    public function activate(): void
    {
        $login = '';
        $errors = [];
        $error = '';
        if (is_post()) {
            $login = post_str('login', 20);
            $code = post_str('code', 20);
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $pw2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
            if ($pw !== $pw2) {
                $errors['password2'] = t('v.password_match');
            } elseif (!PortalAuth::strongEnough($pw)) {
                $errors['password'] = 'رمز باید حداقل ۸ کاراکتر و شامل عدد و حرف باشد.';
            } else {
                $r = PortalAuth::activate($login, $code, $pw);
                if ($r === 'ok') {
                    flash('success', 'پنل شما فعال شد. خوش آمدید!');
                    redirect('portal');
                }
                $error = $r === 'locked' ? t('flash.login_locked') : 'کد فعال‌سازی یا شناسه ورود درست نیست، یا کد منقضی شده است. از باشگاه کد تازه بگیرید.';
            }
        }
        view('portal/activate', ['title' => 'فعال‌سازی پنل ورزشکار', 'login' => $login, 'errors' => $errors, 'error' => $error,
            'authLayout' => true, 'portalPitch' => true], 'layout/guest');
    }

    /**
     * Self-service password reset by SMS one-time code (v4). Two steps on one route; falls back to
     * "contact the club" when the SMS driver cannot deliver (log-only mode).
     */
    public function forgot(): void
    {
        $canSms = Sms::canDeliver();
        $step = (isset($_SESSION['_reset_login']) && get_str('step', 10) !== 'start') ? 'code' : 'start';
        $login = (string)($_SESSION['_reset_login'] ?? '');
        $errors = [];
        $error = '';
        $info = '';
        if (is_post() && $canSms) {
            $action = post_str('action', 10);
            if ($action === 'send' || $action === 'resend') {
                $login = $action === 'resend' ? $login : post_str('login', 20);
                if (trim($login) === '') {
                    $errors['login'] = t('v.required');
                } else {
                    $r = PortalAuth::requestReset($login);
                    if ($r === 'locked') {
                        http_response_code(429);
                        $error = 'درخواست‌های بازیابی زیاد بوده است. یک ساعت دیگر دوباره امتحان کنید یا با باشگاه تماس بگیرید.';
                    } elseif ($r === 'wait') {
                        $error = 'کد قبلی همین حالا ارسال شده است؛ یک دقیقه صبر کنید.';
                        $_SESSION['_reset_login'] = $login;
                        $step = 'code';
                    } else {
                        $_SESSION['_reset_login'] = $login;
                        $step = 'code';
                        $info = 'اگر این شناسه در باشگاه ثبت شده باشد، کد ۶ رقمی به موبایل ثبت‌شده پیامک شد. کد ' . fa((string)PortalAuth::OTP_TTL_MIN) . ' دقیقه اعتبار دارد.';
                    }
                }
            } elseif ($action === 'reset' && $login !== '') {
                $step = 'code';
                $code = post_str('code', 12);
                $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
                $pw2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
                if ($pw !== $pw2) {
                    $errors['password2'] = t('v.password_match');
                } elseif (!PortalAuth::strongEnough($pw)) {
                    $errors['password'] = 'رمز باید حداقل ۸ کاراکتر و شامل عدد و حرف باشد.';
                } else {
                    $r = PortalAuth::completeReset($login, $code, $pw);
                    if ($r === 'ok') {
                        unset($_SESSION['_reset_login']);
                        flash('success', 'رمز عبور شما تغییر کرد و وارد پنل شدید.');
                        redirect('portal');
                    }
                    if ($r === 'locked') {
                        http_response_code(429);
                        $error = t('flash.login_locked');
                    } else {
                        $errors['code'] = 'کد درست نیست یا منقضی شده است. در صورت نیاز کد تازه بگیرید.';
                    }
                }
            }
        }
        view('portal/forgot', ['title' => 'بازیابی رمز عبور', 'step' => $step, 'login' => $login, 'errors' => $errors, 'error' => $error, 'info' => $info,
            'canSms' => $canSms, 'clubPhone' => (string)setting('club_phone', ''), 'authLayout' => true, 'portalPitch' => true], 'layout/guest');
    }

    /** Online payment (v4): choose what to pay; the amount is always recomputed on the server. */
    public function pay(): void
    {
        $aid = PortalAuth::id();
        if (is_post()) {
            if (!Payment::enabled()) {
                flash('error', 'پرداخت آنلاین فعال نیست.');
                redirect('portal/finance');
            }
            $ids = [];
            if (post_str('mode', 10) === 'charges') {
                foreach ((array)($_POST['charges'] ?? []) as $v) {
                    if (is_string($v) && ctype_digit($v)) {
                        $ids[] = (int)$v;
                    }
                }
                if (!$ids) {
                    flash('error', 'حداقل یک صورتحساب را انتخاب کنید.');
                    redirect('portal/pay');
                }
            }
            $r = Payment::start($aid, $ids);
            if (!$r['ok']) {
                flash('error', (string)$r['error']);
                redirect('portal/pay');
            }
            header('Cache-Control: no-store');
            header('Location: ' . $r['url'], true, 303);
            exit;
        }
        if (Payment::enabled()) {
            try {
                $u = parse_url(Payment::gateway()->startUrl('X'));
                send_security_headers([$u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : '')]);
            } catch (Throwable $e) {
                // not configured: the page explains it
            }
        }
        $open = Payment::openCharges($aid);
        $balance = Ledger::balances([$aid])[$aid] ?? 0;
        $recent = DB::all('SELECT id, amount, status, ref_id, created_at, payment_id FROM {gateway_transactions} WHERE athlete_id = ? ORDER BY id DESC LIMIT 5', [$aid]);
        $this->render('portal/pay', ['title' => 'پرداخت آنلاین', 'pnav' => 'finance', 'open' => $open, 'balance' => $balance,
            'enabled' => Payment::enabled(), 'gateway' => Payment::GATEWAYS[Payment::gatewayName()] ?? '', 'sandbox' => Payment::sandbox(),
            'recent' => $recent, 'min' => Payment::MIN_AMOUNT]);
    }

    public function logout(): void
    {
        require_post();
        Auth::logout();
        session_start();
        flash('info', 'از پنل خارج شدید.');
        redirect('portal/login');
    }

    public function home(): void
    {
        $aid = PortalAuth::id();
        $classes = $this->classes($aid);
        $st = Ledger::statement($aid);
        $att = DB::one(
            "SELECT COUNT(*) AS total, SUM(status IN ('present','late')) AS present FROM {attendance} WHERE athlete_id = ? AND session_date >= ?",
            [$aid, date('Y-m-d', strtotime('-30 days'))]
        );
        $last = DB::one('SELECT assessed_on, weight, metric_name, metric_value, score FROM {assessments} WHERE athlete_id = ? ORDER BY assessed_on DESC, id DESC LIMIT 1', [$aid]);
        if ((string)(PortalAuth::athlete()['mobile'] ?? '') === '') {
            flash('info', 'شماره موبایل شما ثبت نشده است؛ از «حساب من» آن را ثبت کنید.');
        }
        $this->render('portal/home', [
            'title' => 'خانه', 'pnav' => 'home', 'classes' => $classes, 'upcoming' => $this->upcoming($classes, 6),
            'balance' => $st['balance'], 'overdue' => $st['overdue'], 'att' => $att, 'last' => $last,
            'plans' => Membership::forAthlete($aid, true), 'payEnabled' => Payment::enabled(),
        ]);
    }

    public function schedule(): void
    {
        $aid = PortalAuth::id();
        $classes = $this->classes($aid);
        $this->render('portal/schedule', ['title' => 'برنامه هفتگی', 'pnav' => 'schedule', 'classes' => $classes, 'upcoming' => $this->upcoming($classes, 14)]);
    }

    public function attendance(): void
    {
        $aid = PortalAuth::id();
        $rows = DB::all(
            'SELECT t.session_date, t.status, c.title FROM {attendance} t JOIN {classes} c ON c.id = t.class_id
             WHERE t.athlete_id = ? ORDER BY t.session_date DESC, c.title LIMIT 200',
            [$aid]
        );
        $stats = ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0];
        foreach ($rows as $r) {
            $stats[$r['status']]++;
        }
        // Present sessions per Jalali month, last 6 months (oldest first).
        $months = [];
        $d = today_sql();
        for ($i = 0; $i < 6; $i++) {
            [$s, $e] = Jdate::monthBounds($d);
            $months[] = [$s, $e];
            $d = date('Y-m-d', strtotime($s . ' -1 day'));
        }
        $items = [];
        foreach (array_reverse($months) as [$s, $e]) {
            $c = DB::one(
                "SELECT SUM(status IN ('present','late')) AS p, COUNT(*) AS t FROM {attendance} WHERE athlete_id = ? AND session_date BETWEEN ? AND ?",
                [$aid, $s, $e]
            );
            $items[] = ['label' => Jdate::MONTHS[Jdate::parts($s)[1]], 'value' => (int)$c['p'], 'value2' => (int)$c['t'],
                'tip' => fa(Jdate::monthLabel($s)), 'tipValue' => fa((string)(int)$c['p']) . ' حاضر از ' . fa((string)(int)$c['t']), 'current' => $e >= today_sql()];
        }
        $this->render('portal/attendance', ['title' => 'حضور و غیاب من', 'pnav' => 'attendance', 'rows' => $rows, 'stats' => $stats, 'items' => $items]);
    }

    public function progress(): void
    {
        $aid = PortalAuth::id();
        $rows = DB::all(
            'SELECT m.*, s.name AS sport_name FROM {assessments} m LEFT JOIN {sports} s ON s.id = m.sport_id
             WHERE m.athlete_id = ? ORDER BY m.assessed_on DESC, m.id DESC LIMIT 200',
            [$aid]
        );
        $series = [];
        foreach (array_reverse($rows) as $m) {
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
        $levels = DB::all('SELECT x.level, x.started_on, s.name FROM {athlete_sports} x JOIN {sports} s ON s.id = x.sport_id WHERE x.athlete_id = ? ORDER BY s.name', [$aid]);
        $this->render('portal/progress', ['title' => 'پیشرفت من', 'pnav' => 'progress', 'rows' => $rows, 'series' => $series, 'levels' => $levels]);
    }

    public function finance(): void
    {
        $st = Ledger::statement(PortalAuth::id());
        // Voided charges are bookkeeping noise for the athlete; voided payments stay visible (marked).
        $st['charges'] = array_values(array_filter($st['charges'], static fn($c) => $c['state'] !== 'void'));
        $this->render('portal/finance', ['title' => 'شهریه و پرداخت‌ها', 'pnav' => 'finance', 'st' => $st, 'payEnabled' => Payment::enabled()]);
    }

    public function receipt(): void
    {
        $aid = PortalAuth::id();
        $id = get_int('id');
        // Ownership is part of the WHERE clause: another athlete's receipt id is simply "not found".
        $p = DB::one(
            'SELECT p.*, a.first_name, a.last_name, a.national_code, a.mobile, u.full_name AS recorder
             FROM {payments} p JOIN {athletes} a ON a.id = p.athlete_id LEFT JOIN {users} u ON u.id = p.recorded_by
             WHERE p.id = ? AND p.athlete_id = ?',
            [$id, $aid]
        ) ?? abort(404);
        $allocs = DB::all(
            'SELECT al.amount, c.title, c.due_date FROM {payment_allocations} al JOIN {charges} c ON c.id = al.charge_id
             WHERE al.payment_id = ? AND c.athlete_id = ? ORDER BY c.due_date, c.id',
            [$id, $aid]
        );
        $balance = Ledger::balances([$aid])[$aid] ?? 0;
        header('Cache-Control: private, no-store');
        view('finance/receipt', [
            'title' => 'رسید پرداخت ' . fa((string)$id), 'p' => $p, 'allocs' => $allocs, 'balance' => $balance, 'portal' => true,
            'club' => ['phone' => (string)setting('club_phone', ''), 'address' => (string)setting('club_address', ''), 'note' => (string)setting('receipt_note', '')],
        ], 'layout/print');
    }

    public function photo(): void
    {
        $name = (string)(PortalAuth::athlete()['photo'] ?? '');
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

    public function password(): void
    {
        $aid = PortalAuth::id();
        $errors = [];
        // Records from before mobile became required (4.1): the athlete may add a number once;
        // changing an existing one stays with the club (it is also the OTP reset channel).
        if (is_post() && isset($_POST['mobile'])) {
            $mobile = Sms::normalizeMobile(post_num('mobile'));
            if ((string)(PortalAuth::athlete()['mobile'] ?? '') !== '') {
                redirect('portal/password');
            }
            if ($mobile !== null) {
                DB::run("UPDATE {athletes} SET mobile = ? WHERE id = ? AND (mobile IS NULL OR mobile = '')", [$mobile, $aid]);
                Activity::log('athlete.mobile', 'ورزشکار شماره موبایل خود را در پنل ثبت کرد', 'athletes/show', $aid);
                flash('success', t('flash.saved'));
                redirect('portal/password');
            }
            $errors['mobile'] = t('v.mobile_required');
            flash('error', t('v.form'));
            $this->render('portal/password', ['title' => 'تغییر رمز عبور', 'pnav' => 'password', 'errors' => $errors]);
            return;
        }
        if (is_post()) {
            $cur = is_string($_POST['current'] ?? null) ? $_POST['current'] : '';
            $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $pw2 = is_string($_POST['password2'] ?? null) ? $_POST['password2'] : '';
            $hash = (string)DB::value('SELECT password_hash FROM {athlete_accounts} WHERE athlete_id = ?', [$aid]);
            if ($hash === '' || !password_verify($cur, $hash)) {
                $errors['current'] = t('v.password_current');
            }
            if (!PortalAuth::strongEnough($pw)) {
                $errors['password'] = 'رمز باید حداقل ۸ کاراکتر و شامل عدد و حرف باشد.';
            } elseif ($pw !== $pw2) {
                $errors['password2'] = t('v.password_match');
            }
            if (!$errors) {
                DB::run('UPDATE {athlete_accounts} SET password_hash = ?, updated_at = ? WHERE athlete_id = ?', [password_hash($pw, PASSWORD_DEFAULT), now_sql(), $aid]);
                session_regenerate_id(true);
                flash('success', t('flash.password_changed'));
                redirect('portal');
            }
            flash('error', t('v.form'));
        }
        $this->render('portal/password', ['title' => 'تغییر رمز عبور', 'pnav' => 'password', 'errors' => $errors]);
    }

    // ------------------------------------------------------------------ helpers

    /** The athlete's active enrollments with class details. */
    private function classes(int $aid): array
    {
        return DB::all(
            "SELECT e.id AS enrollment_id, e.start_date, e.end_date, c.id, c.title, c.days_mask, c.start_time, c.end_time, c.location,
                    s.name AS sport_name, co.full_name AS coach_name
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id JOIN {sports} s ON s.id = c.sport_id
             LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE e.athlete_id = ? AND e.status = 'active' ORDER BY c.start_time, c.title",
            [$aid]
        );
    }

    /** Next sessions of these classes from today, with cancellations / holidays marked. */
    private function upcoming(array $classes, int $limit): array
    {
        if (!$classes) {
            return [];
        }
        $ids = array_map('intval', array_column($classes, 'id'));
        $to = date('Y-m-d', strtotime('+21 days'));
        $in = implode(',', $ids);
        $off = [];
        foreach (DB::all("SELECT class_id, session_date, reason FROM {session_cancellations}
                          WHERE session_date BETWEEN ? AND ? AND (class_id IS NULL OR class_id IN ($in))", [today_sql(), $to]) as $c) {
            $off[($c['class_id'] ?? 'all') . '|' . $c['session_date']] = $c['reason'];
        }
        $now = date('H:i:s');
        $out = [];
        for ($i = 0; $i <= 21 && count($out) < $limit; $i++) {
            $d = date('Y-m-d', strtotime("+$i days"));
            $bit = 1 << Jdate::weekdayIndex($d);
            foreach ($classes as $c) {
                if (!((int)$c['days_mask'] & $bit) || $d < $c['start_date'] || ($c['end_date'] && $d > $c['end_date'])) {
                    continue;
                }
                if ($i === 0 && $c['end_time'] <= $now) {
                    continue;
                }
                $reason = $off[$c['id'] . '|' . $d] ?? ($off['all|' . $d] ?? null);
                $out[] = ['date' => $d, 'class' => $c, 'cancelled' => $reason];
            }
        }
        return array_slice($out, 0, $limit);
    }

    private function render(string $view, array $data): void
    {
        $data['me'] = PortalAuth::athlete();
        view($view, $data, 'layout/portal');
    }
}
