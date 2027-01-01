<?php
declare(strict_types=1);

/**
 * Check-in kiosk (v4, ADR-016): a staff-signed-in tablet at the door. Identify the athlete by the
 * card QR (camera; the QR is the v3 HMAC-tagged check-in link) or by national code / mobile, show
 * photo, plans, today's classes and a debt warning, then record the check-in: one session is taken
 * from a pack, and today's class attendance is marked present. JSON for the page's script, plain
 * HTML forms as the no-JS fallback. Coaches only reach their own athletes (ADR-003); the debt
 * warning follows canSeeAthleteFinance (ADR-008 amendment).
 */
final class KioskController
{
    public function index(): void
    {
        send_security_headers([], true); // camera=(self) on this page only
        header('Cache-Control: private, no-store');
        $q = get_str('q', 20);
        $card = null;
        $error = '';
        if ($q !== '') {
            $r = $this->find(['q' => $q]);
            if (isset($r['error'])) {
                $error = $r['error'];
            } elseif (isset($r['choices'])) {
                $card = ['choices' => $r['choices']];
            } else {
                $card = $this->card((int)$r['id']);
            }
        } elseif (get_int('id')) {
            $r = $this->find(['id' => get_int('id')]);
            $error = $r['error'] ?? '';
            $card = isset($r['id']) ? $this->card((int)$r['id']) : null;
        }
        view('kiosk/index', ['title' => 'کیوسک ورود', 'q' => $q, 'card' => $card, 'error' => $error, 'today' => $this->todayStats()], 'layout/kiosk');
    }

    /** POST {q | qr | id} -> athlete card (JSON). */
    public function lookup(): void
    {
        require_post();
        $r = $this->find([
            'q' => post_str('q', 20), 'qr' => is_string($_POST['qr'] ?? null) ? mb_substr($_POST['qr'], 0, 600) : '', 'id' => (int)post_num('id'),
        ]);
        if (isset($r['error'])) {
            json_out(['ok' => false, 'error' => $r['error']], $r['code'] ?? 404);
        }
        if (isset($r['choices'])) {
            json_out(['ok' => true, 'choices' => $r['choices'], 'html' => partial('kiosk_choices', ['choices' => $r['choices']])]);
        }
        $card = $this->card((int)$r['id']);
        json_out(['ok' => true, 'card' => $card, 'html' => partial('kiosk_card', ['c' => $card])]);
    }

    /** POST athlete_id, membership_id, class_id, method, force, none -> record the check-in. */
    public function checkin(): void
    {
        require_post();
        $aid = (int)post_num('athlete_id');
        $mid = (int)post_num('membership_id');
        $cid = (int)post_num('class_id');
        $method = post_str('method', 10) === 'qr' ? 'qr' : 'typed';
        $force = isset($_POST['force']) && $_POST['force'] === '1';
        $r = $this->record($aid, $mid, $cid, $method, $force, isset($_POST['none']) && $_POST['none'] === '1');
        if (wants_json()) {
            json_out($r, $r['ok'] ? 200 : ($r['code'] ?? 422));
        }
        flash($r['ok'] ? 'success' : ($r['status'] === 'duplicate' ? 'info' : 'error'), $r['message']);
        redirect('kiosk', $r['ok'] ? [] : ['id' => $aid]);
    }

    /** Today's check-ins (admin): list with void. */
    public function today(): void
    {
        $date = get_str('d', 10);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : today_sql();
        $rows = DB::all(
            'SELECT k.*, a.first_name, a.last_name, m.title AS plan_title, m.kind AS plan_kind, c.title AS class_title, u.full_name AS recorder
             FROM {checkins} k JOIN {athletes} a ON a.id = k.athlete_id LEFT JOIN {memberships} m ON m.id = k.membership_id
             LEFT JOIN {classes} c ON c.id = k.class_id LEFT JOIN {users} u ON u.id = k.recorded_by
             WHERE k.check_date = ? ORDER BY k.id DESC',
            [$date]
        );
        view('kiosk/today', ['title' => 'ورودهای ثبت‌شده', 'nav' => 'kiosk', 'rows' => $rows, 'date' => $date,
            'prev' => date('Y-m-d', strtotime($date . ' -1 day')), 'next' => $date < today_sql() ? date('Y-m-d', strtotime($date . ' +1 day')) : null]);
    }

    public function void(): void
    {
        require_post();
        $id = (int)post_num('id');
        $k = DB::one("SELECT * FROM {checkins} WHERE id = ? AND status = 'ok'", [$id]);
        if ($k) {
            DB::transaction(static function () use ($k) {
                DB::run("UPDATE {checkins} SET status = 'void' WHERE id = ? AND status = 'ok'", [(int)$k['id']]);
                if ((int)$k['deducted'] && $k['membership_id']) {
                    Membership::refund((int)$k['membership_id']);
                }
            });
            Activity::log('checkin.void', 'ابطال ورود ثبت‌شده' . ((int)$k['deducted'] ? ' (جلسه برگشت داده شد)' : ''), 'athletes/show', (int)$k['athlete_id']);
            flash('success', 'ورود باطل شد' . ((int)$k['deducted'] ? ' و جلسه به بسته برگشت.' : '.'));
        }
        redirect('kiosk/today', ['d' => $k['check_date'] ?? today_sql()]);
    }

    // ------------------------------------------------------------------ internals

    /** Resolve an athlete. @return array{id?:int, choices?:array, error?:string, code?:int} */
    private function find(array $in): array
    {
        $ids = [];
        if (!empty($in['qr'])) {
            $qs = parse_url((string)$in['qr'], PHP_URL_QUERY);
            parse_str(is_string($qs) ? $qs : '', $p);
            $a = isset($p['a']) && is_string($p['a']) && ctype_digit($p['a']) ? (int)$p['a'] : 0;
            $k = isset($p['k']) && is_string($p['k']) ? $p['k'] : '';
            if (($p['r'] ?? '') !== 'checkin' || !$a || !hash_equals(Crypto::tag('checkin|' . $a), $k)) {
                return ['error' => 'این QR کارت ورزشکارِ همین باشگاه نیست.', 'code' => 404];
            }
            $ids = [$a];
        } elseif (!empty($in['id'])) {
            $ids = [(int)$in['id']];
        } else {
            $login = PortalAuth::normalizeLogin((string)($in['q'] ?? ''));
            if ($login === '') {
                return ['error' => 'کد ملی ۱۰ رقمی یا شماره موبایل را وارد کنید.', 'code' => 422];
            }
            $col = valid_mobile($login) ? 'mobile' : 'national_code';
            $ids = array_map('intval', array_column(DB::all("SELECT id FROM {athletes} WHERE $col = ? ORDER BY is_active DESC, first_name LIMIT 10", [$login]), 'id'));
        }
        // Coaches only see athletes of their own classes; others look like "not found" to them.
        $ids = array_values(array_filter($ids, static fn($id) => Auth::canAccessAthlete($id)));
        $rows = $ids ? DB::all('SELECT id, first_name, last_name, photo, is_active FROM {athletes} WHERE id IN (' . implode(',', $ids) . ')') : [];
        if (!$rows) {
            return ['error' => Auth::isAdmin() ? 'ورزشکاری با این مشخصات پیدا نشد.' : 'ورزشکاری با این مشخصات در کلاس‌های شما پیدا نشد.', 'code' => 404];
        }
        if (count($rows) > 1) {
            return ['choices' => array_map(fn($a) => ['id' => (int)$a['id'], 'name' => $a['first_name'] . ' ' . $a['last_name'],
                'photo' => $a['photo'] ? url('athletes/photo', ['id' => $a['id']]) : null, 'initial' => initials($a['first_name'])], $rows)];
        }
        return ['id' => (int)$rows[0]['id']];
    }

    /** Everything the door needs to decide, for one athlete. */
    private function card(int $aid): array
    {
        $a = DB::one('SELECT id, first_name, last_name, photo, is_active, national_code, mobile FROM {athletes} WHERE id = ?', [$aid]);
        $today = today_sql();
        $usable = [];
        foreach (Membership::usableToday($aid) as $m) {
            $usable[] = ['id' => (int)$m['id'], 'title' => $m['title'], 'kind' => $m['kind'], 'remaining' => Membership::remaining($m),
                'total' => $m['sessions_total'] !== null ? (int)$m['sessions_total'] : null, 'end' => jdate_fa($m['end_date']),
                'days_left' => Membership::daysLeft($m), 'expiring' => Membership::expiring($m)];
        }
        $lapsed = DB::one("SELECT title, end_date, kind, sessions_total, sessions_used FROM {memberships}
                           WHERE athlete_id = ? AND status = 'active' AND (end_date < ? OR (kind = 'sessions' AND sessions_used >= sessions_total))
                           ORDER BY end_date DESC LIMIT 1", [$aid, $today]);
        $bit = 1 << Jdate::weekdayIndex($today);
        $scope = Auth::isAdmin() ? '' : ' AND c.coach_id = ' . (int)Auth::coachId();
        $classes = [];
        $now = date('H:i:s');
        foreach (DB::all(
            "SELECT c.id, c.title, c.start_time, c.end_time, t.status AS att
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id
             LEFT JOIN {attendance} t ON t.class_id = c.id AND t.athlete_id = e.athlete_id AND t.session_date = ?
             WHERE e.athlete_id = ? AND e.status = 'active' AND c.is_active = 1 AND (c.days_mask & ?) > 0
               AND e.start_date <= ? AND (e.end_date IS NULL OR e.end_date >= ?) $scope ORDER BY c.start_time",
            [$today, $aid, $bit, $today, $today]
        ) as $c) {
            $cancel = AttendanceController::cancellation((int)$c['id'], $today);
            $classes[] = ['id' => (int)$c['id'], 'title' => $c['title'], 'time' => time_fa($c['start_time']) . ' تا ' . time_fa($c['end_time']),
                'att' => $c['att'], 'att_label' => $c['att'] ? t('att.' . $c['att']) : null, 'cancelled' => $cancel,
                'past' => $c['end_time'] < $now, 'start' => $c['start_time']];
        }
        // Default class: the one running now or the next one today, not cancelled, not marked yet.
        $defClass = 0;
        foreach ($classes as $c) {
            if ($c['cancelled'] === null && !$c['att'] && !$c['past']) {
                $defClass = $c['id'];
                break;
            }
        }
        $debt = null;
        if (Auth::canSeeAthleteFinance($aid)) {
            $st = Ledger::statement($aid);
            $debt = ['balance' => $st['balance'], 'overdue' => $st['overdue'], 'balance_label' => money(max(0, $st['balance'])), 'overdue_label' => money($st['overdue'])];
        }
        $todayCount = (int)DB::value("SELECT COUNT(*) FROM {checkins} WHERE athlete_id = ? AND check_date = ? AND status = 'ok'", [$aid, $today]);
        $warnings = [];
        if (!(int)$a['is_active']) {
            $warnings[] = ['tone' => 'danger', 'text' => 'پرونده این ورزشکار غیرفعال است.'];
        }
        if (!$usable && !$classes) {
            $warnings[] = ['tone' => 'danger', 'text' => $lapsed ? 'اشتراک «' . $lapsed['title'] . '» ' . ($lapsed['end_date'] < $today ? 'در ' . jdate_fa($lapsed['end_date']) . ' تمام شده است.' : 'جلسه‌ای ندارد.') : 'اشتراک معتبر یا کلاس امروز ندارد.'];
        }
        foreach ($usable as $m) {
            if ($m['expiring']) {
                $warnings[] = ['tone' => 'warn', 'text' => '«' . $m['title'] . '» رو به پایان است: ' . ($m['kind'] === 'sessions' && $m['remaining'] <= Membership::WARN_SESSIONS ? fa((string)$m['remaining']) . ' جلسه' : fa((string)$m['days_left']) . ' روز') . ' مانده.'];
            }
        }
        if ($debt && $debt['overdue'] > 0) {
            $warnings[] = ['tone' => 'danger', 'text' => 'بدهی معوق: ' . $debt['overdue_label'] . '.'];
        } elseif ($debt && $debt['balance'] > 0) {
            $warnings[] = ['tone' => 'warn', 'text' => 'مانده حساب: ' . $debt['balance_label'] . '.'];
        }
        if ($todayCount > 0) {
            $warnings[] = ['tone' => 'info', 'text' => 'امروز ' . fa((string)$todayCount) . ' بار ورود ثبت شده است.'];
        }
        $tone = 'ok';
        foreach ($warnings as $w) {
            if ($w['tone'] === 'danger') {
                $tone = 'danger';
                break;
            }
            if ($w['tone'] === 'warn') {
                $tone = 'warn';
            }
        }
        return [
            'athlete' => ['id' => (int)$a['id'], 'name' => $a['first_name'] . ' ' . $a['last_name'], 'initial' => initials($a['first_name']),
                'photo' => $a['photo'] ? url('athletes/photo', ['id' => $a['id']]) : null, 'active' => (bool)(int)$a['is_active'],
                'profile' => url('athletes/show', ['id' => $a['id']])],
            'memberships' => $usable, 'classes' => $classes, 'debt' => $debt, 'warnings' => $warnings, 'tone' => $tone,
            'today_count' => $todayCount, 'default_membership' => $usable ? $usable[0]['id'] : 0, 'default_class' => $defClass,
        ];
    }

    /** Record one check-in. */
    private function record(int $aid, int $mid, int $cid, string $method, bool $force, bool $none): array
    {
        if (!$aid || !Auth::canAccessAthlete($aid) || !DB::one('SELECT id FROM {athletes} WHERE id = ?', [$aid])) {
            return ['ok' => false, 'status' => 'forbidden', 'message' => 'به این ورزشکار دسترسی ندارید.', 'code' => 403];
        }
        $card = $this->card($aid);
        $m = null;
        if ($mid) {
            foreach ($card['memberships'] as $x) {
                if ($x['id'] === $mid) {
                    $m = $x;
                }
            }
            if (!$m) {
                return ['ok' => false, 'status' => 'invalid', 'message' => 'این اشتراک امروز معتبر نیست.', 'code' => 422];
            }
        }
        $c = null;
        if ($cid) {
            foreach ($card['classes'] as $x) {
                if ($x['id'] === $cid) {
                    $c = $x;
                }
            }
            if (!$c || $c['cancelled'] !== null) {
                return ['ok' => false, 'status' => 'invalid', 'message' => $c ? 'این جلسه امروز تعطیل است.' : 'این ورزشکار امروز در این کلاس جلسه ندارد.', 'code' => 422];
            }
        }
        if (!$m && !$c && !$none) {
            return ['ok' => false, 'status' => 'nothing', 'message' => 'اشتراک یا کلاس را انتخاب کنید (یا «ورود بدون اشتراک» را بزنید).', 'code' => 422];
        }
        if (!$force) {
            $dup = (int)DB::value("SELECT COUNT(*) FROM {checkins} WHERE athlete_id = ? AND check_date = ? AND status = 'ok' AND (membership_id <=> ?) AND (class_id <=> ?)",
                [$aid, today_sql(), $m ? $mid : null, $c ? $cid : null]);
            if ($dup > 0) {
                return ['ok' => false, 'status' => 'duplicate', 'message' => 'امروز برای همین مورد ورود ثبت شده است. اگر جلسه دوم است، «ثبت دوباره» را بزنید.', 'code' => 409];
            }
        }
        $deducted = false;
        try {
            DB::transaction(static function () use ($aid, $m, $c, $method, &$deducted) {
                if ($m && $m['kind'] === 'sessions') {
                    if (!Membership::deduct((int)$m['id'])) {
                        throw new DomainException('used_up');
                    }
                    $deducted = true;
                }
                DB::insert('checkins', [
                    'athlete_id' => $aid, 'membership_id' => $m ? (int)$m['id'] : null, 'class_id' => $c ? (int)$c['id'] : null,
                    'check_date' => today_sql(), 'checked_at' => now_sql(), 'method' => $method, 'deducted' => $deducted ? 1 : 0,
                    'status' => 'ok', 'recorded_by' => Auth::id(),
                ]);
                if ($c && !in_array($c['att'], ['present', 'late'], true)) {
                    DB::run(
                        'INSERT INTO {attendance} (class_id, athlete_id, session_date, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)',
                        [(int)$c['id'], $aid, today_sql(), 'present', Auth::id(), now_sql()]
                    );
                }
            });
        } catch (DomainException $e) {
            return ['ok' => false, 'status' => 'used_up', 'message' => 'جلسه‌های این بسته تمام شده است.', 'code' => 409];
        }
        if ($c) {
            $fee = DB::one('SELECT fee, fee_period FROM {classes} WHERE id = ?', [(int)$c['id']]);
            if ($fee && $fee['fee_period'] === 'session' && (int)$fee['fee'] > 0) {
                AttendanceController::syncSessionCharges((int)$c['id'], today_sql(), [$aid => 'present'], [$aid]);
            }
        }
        $left = null;
        if ($m && $m['kind'] === 'sessions') {
            $left = max(0, (int)$m['remaining'] - 1);
        }
        $msg = $card['athlete']['name'] . ': ورود ثبت شد'
            . ($c ? ' · حاضر در «' . $c['title'] . '»' : '')
            . ($left !== null ? ' · ' . fa((string)$left) . ' جلسه مانده' : ($m ? ' · «' . $m['title'] . '» تا ' . $m['end'] : ''));
        return ['ok' => true, 'status' => 'ok', 'message' => $msg, 'remaining' => $left, 'name' => $card['athlete']['name'], 'tone' => $card['tone']];
    }

    private function todayStats(): array
    {
        $scope = Auth::isAdmin() ? '' : ' AND recorded_by = ' . (int)Auth::id();
        return [
            'count' => (int)DB::value("SELECT COUNT(*) FROM {checkins} WHERE check_date = ? AND status = 'ok'" . $scope, [today_sql()]),
            'last' => DB::all("SELECT k.checked_at, a.first_name, a.last_name FROM {checkins} k JOIN {athletes} a ON a.id = k.athlete_id
                               WHERE k.check_date = ? AND k.status = 'ok'" . str_replace('recorded_by', 'k.recorded_by', $scope) . ' ORDER BY k.id DESC LIMIT 5', [today_sql()]),
        ];
    }
}
