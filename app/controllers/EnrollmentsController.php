<?php
declare(strict_types=1);

final class EnrollmentsController
{
    public function index(): void
    {
        $status = get_str('status', 10) ?: 'active';
        $classId = get_int('class');
        $where = ['1 = 1'];
        $params = [];
        if (in_array($status, ['active', 'ended', 'cancelled'], true)) {
            $where[] = 'e.status = :status';
            $params['status'] = $status;
        }
        if ($classId) {
            $where[] = 'e.class_id = :class';
            $params['class'] = $classId;
        }
        $rows = DB::all(
            'SELECT e.*, a.first_name, a.last_name, c.title AS class_title, s.name AS sport_name
             FROM {enrollments} e JOIN {athletes} a ON a.id = e.athlete_id
             JOIN {classes} c ON c.id = e.class_id JOIN {sports} s ON s.id = c.sport_id
             WHERE ' . implode(' AND ', $where) . ' ORDER BY e.created_at DESC, e.id DESC LIMIT 300',
            $params
        );
        $old = $_SESSION['_enr_old'] ?? [];
        $errors = $_SESSION['_enr_errors'] ?? [];
        unset($_SESSION['_enr_old'], $_SESSION['_enr_errors']);
        view('enrollments/index', [
            'title' => t('nav.enrollments'), 'nav' => 'enrollments', 'rows' => $rows, 'status' => $status,
            'classId' => $classId, 'old' => $old, 'errors' => $errors,
            'athletes' => DB::all('SELECT id, first_name, last_name, national_code FROM {athletes} WHERE is_active = 1 ORDER BY last_name, first_name'),
            'classes' => DB::all(
                "SELECT c.id, c.title, c.capacity, s.name AS sport_name,
                    (SELECT COUNT(*) FROM {enrollments} e WHERE e.class_id = c.id AND e.status = 'active') AS enrolled
                 FROM {classes} c JOIN {sports} s ON s.id = c.sport_id WHERE c.is_active = 1 ORDER BY c.title"
            ),
            'preAthlete' => get_int('athlete'), 'preClass' => $classId,
        ]);
    }

    public function save(): void
    {
        require_post();
        $athleteId = (int)post_num('athlete_id');
        $classId = (int)post_num('class_id');
        $startJ = post_num('start_j');
        $endJ = post_num('end_j');
        $pctRaw = post_num('discount_pct');
        $back = post_str('back', 20) === 'class' ? ['classes/show', ['id' => $classId]] : ['enrollments', []];

        $errors = [];
        if (!$athleteId || !DB::one('SELECT id FROM {athletes} WHERE id = ? AND is_active = 1', [$athleteId])) {
            $errors['athlete_id'] = t('v.required');
        }
        if (!$classId || !DB::one('SELECT id FROM {classes} WHERE id = ? AND is_active = 1', [$classId])) {
            $errors['class_id'] = t('v.required');
        }
        $start = $startJ === '' ? today_sql() : Jdate::toSql($startJ);
        if ($start === null) {
            $errors['start_j'] = t('v.date');
        }
        $end = null;
        if ($endJ !== '') {
            $end = Jdate::toSql($endJ);
            if ($end === null) {
                $errors['end_j'] = t('v.date');
            } elseif ($start !== null && $end < $start) {
                $errors['end_j'] = t('v.date_order');
            }
        }
        $pct = 0;
        if ($pctRaw !== '') {
            if (!ctype_digit($pctRaw) || (int)$pctRaw > 100) {
                $errors['discount_pct'] = t('v.pct');
            } else {
                $pct = (int)$pctRaw;
            }
        }
        if ($errors) {
            $_SESSION['_enr_errors'] = $errors;
            $_SESSION['_enr_old'] = ['athlete_id' => $athleteId, 'class_id' => $classId, 'start_j' => $startJ, 'end_j' => $endJ, 'discount_pct' => $pctRaw];
            flash('error', t('v.form'));
            redirect($back[0], $back[1]);
        }

        // Capacity is enforced inside a transaction with the class row locked,
        // so two simultaneous enrollments cannot both take the last seat.
        $result = DB::transaction(function () use ($athleteId, $classId, $start, $end, $pct) {
            $cap = (int)DB::value('SELECT capacity FROM {classes} WHERE id = ? FOR UPDATE', [$classId]);
            if ((int)DB::value("SELECT COUNT(*) FROM {enrollments} WHERE class_id = ? AND athlete_id = ? AND status = 'active'", [$classId, $athleteId]) > 0) {
                return 'dup';
            }
            $active = (int)DB::value("SELECT COUNT(*) FROM {enrollments} WHERE class_id = ? AND status = 'active'", [$classId]);
            if ($active >= $cap) {
                return 'full';
            }
            return DB::insert('enrollments', [
                'athlete_id' => $athleteId, 'class_id' => $classId, 'start_date' => $start, 'end_date' => $end,
                'status' => 'active', 'discount_pct' => $pct, 'created_by' => Auth::id(), 'created_at' => now_sql(),
            ]);
        });
        if ($result === 'full') {
            flash('error', t('flash.class_full'));
        } elseif ($result === 'dup') {
            flash('error', t('flash.already_enrolled'));
        } else {
            // Issue the tuition that is already due for this enrollment (first month / term fee).
            $n = Ledger::generateDue($athleteId, (int)$result);
            $names = DB::one('SELECT a.first_name, a.last_name, c.title FROM {athletes} a, {classes} c WHERE a.id = ? AND c.id = ?', [$athleteId, $classId]);
            Activity::log('enrollment.create', ($names['first_name'] ?? '') . ' ' . ($names['last_name'] ?? '') . ' در «' . ($names['title'] ?? '') . '» ثبت‌نام شد', 'athletes/show', $athleteId);
            $smsNote = '';
            if (Sms::enabled('enroll')) {
                $st = Sms::toAthlete($athleteId, 'enroll', ['class' => $names['title'] ?? '', 'date' => Jdate::fromSql($start)]);
                $smsNote = $st === 'failed' ? ' (پیامک تأیید ارسال نشد؛ گزارش پیامک را ببینید)' : ' پیامک تأیید ارسال شد.';
            }
            flash('success', 'ثبت‌نام انجام شد.' . ($n ? ' صورتحساب شهریه صادر شد.' : '') . $smsNote);
        }
        redirect($back[0], $back[1]);
    }

    /** End or cancel an active enrollment (frees the seat); GET shows the confirm form (no-JS fallback). */
    public function end(): void
    {
        $id = get_int('id');
        $e = $this->load($id);
        $back = post_str('back', 20) ?: get_str('back', 20);
        if (!is_post()) {
            view('enrollments/end', [
                'title' => 'پایان یا لغو ثبت‌نام', 'nav' => 'enrollments', 'e' => $e, 'back' => $back,
                'voidable' => Ledger::adjustable($id, null, today_sql(), true),
                'crumbs' => [[t('nav.enrollments'), url('enrollments')]],
            ]);
            return;
        }
        $status = post_str('status', 10) === 'cancelled' ? 'cancelled' : 'ended';
        $endDate = $e['end_date'] && $e['end_date'] < today_sql() ? $e['end_date'] : today_sql();
        $voided = 0;
        DB::transaction(function () use ($id, $status, $endDate, &$voided) {
            $n = DB::run("UPDATE {enrollments} SET status = ?, end_date = ?, updated_at = ? WHERE id = ? AND status = 'active'", [$status, $endDate, now_sql(), $id])->rowCount();
            if ($n && isset($_POST['void_future'])) {
                $ids = array_column(Ledger::adjustable($id, null, $endDate, true), 'id');
                $voided = Ledger::voidCharges($ids, Ledger::AUTO_VOID . ($status === 'cancelled' ? 'لغو ثبت‌نام' : 'پایان ثبت‌نام'));
            }
        });
        Activity::log('enrollment.' . ($status === 'cancelled' ? 'cancel' : 'end'),
            'ثبت‌نام ' . $e['first_name'] . ' ' . $e['last_name'] . ' در «' . $e['class_title'] . '» ' . ($status === 'cancelled' ? 'لغو شد' : 'پایان یافت')
            . ($voided ? ' و ' . fa((string)$voided) . ' صورتحساب پرداخت‌نشده باطل شد' : ''), 'athletes/show', (int)$e['athlete_id']);
        flash('success', ($status === 'cancelled' ? 'ثبت‌نام لغو شد.' : 'ثبت‌نام پایان یافت.') . ($voided ? ' ' . fa((string)$voided) . ' صورتحساب پرداخت‌نشده باطل شد.' : ''));
        $this->backTo($back, $e);
    }

    /** Edit dates and discount of an enrollment (GET form with an impact preview). */
    public function edit(): void
    {
        $id = get_int('id');
        $e = $this->load($id);
        $old = $_SESSION['_enr_edit_old'] ?? [];
        $errors = $_SESSION['_enr_edit_errors'] ?? [];
        unset($_SESSION['_enr_edit_old'], $_SESSION['_enr_edit_errors']);
        view('enrollments/edit', [
            'title' => 'ویرایش ثبت‌نام', 'nav' => 'enrollments', 'e' => $e, 'old' => $old, 'errors' => $errors,
            'adjustable' => Ledger::adjustable($id), 'back' => get_str('back', 20),
            'crumbs' => [[t('nav.enrollments'), url('enrollments')], [$e['first_name'] . ' ' . $e['last_name'], url('athletes/show', ['id' => $e['athlete_id']])]],
        ]);
    }

    public function update(): void
    {
        require_post();
        $id = get_int('id');
        $e = $this->load($id);
        $startJ = post_num('start_j');
        $endJ = post_num('end_j');
        $pctRaw = post_num('discount_pct');
        $back = post_str('back', 20);
        $errors = [];
        $start = Jdate::toSql($startJ);
        if ($start === null) {
            $errors['start_j'] = t('v.date');
        }
        $end = null;
        if ($endJ !== '') {
            $end = Jdate::toSql($endJ);
            if ($end === null) {
                $errors['end_j'] = t('v.date');
            } elseif ($start !== null && $end < $start) {
                $errors['end_j'] = t('v.date_order');
            }
        }
        $pct = 0;
        if ($pctRaw !== '') {
            if (!ctype_digit($pctRaw) || (int)$pctRaw > 100) {
                $errors['discount_pct'] = t('v.pct');
            } else {
                $pct = (int)$pctRaw;
            }
        }
        if ($errors) {
            $_SESSION['_enr_edit_errors'] = $errors;
            $_SESSION['_enr_edit_old'] = ['start_j' => $startJ, 'end_j' => $endJ, 'discount_pct' => $pctRaw, 'apply' => isset($_POST['apply_discount'])];
            flash('error', t('v.form'));
            redirect('enrollments/edit', ['id' => $id, 'back' => $back]);
        }
        $datesChanged = $start !== $e['start_date'] || $end !== $e['end_date'];
        $pctChanged = $pct !== (int)$e['discount_pct'];
        $result = DB::transaction(function () use ($id, $e, $start, $end, $pct, $datesChanged, $pctChanged) {
            $status = $e['status'];
            if ($status === 'active' && $end !== null && $end < today_sql()) {
                $status = 'ended';
            }
            DB::run('UPDATE {enrollments} SET start_date = ?, end_date = ?, discount_pct = ?, status = ?, updated_at = ? WHERE id = ?',
                [$start, $end, $pct, $status, now_sql(), $id]);
            $r = ['voided' => 0, 'created' => 0, 'repriced' => 0];
            if ($datesChanged) {
                $r = Ledger::resyncEnrollment($id) + $r;
            }
            if ($pctChanged && isset($_POST['apply_discount'])) {
                $r['repriced'] = Ledger::reprice(Ledger::adjustable($id), null, $pct);
            }
            return $r;
        });
        $parts = [];
        if ($result['repriced']) {
            $parts[] = fa((string)$result['repriced']) . ' صورتحساب با تخفیف جدید محاسبه شد';
        }
        if ($result['voided']) {
            $parts[] = fa((string)$result['voided']) . ' صورتحساب خارج از بازه جدید باطل شد';
        }
        if ($result['created']) {
            $parts[] = fa((string)$result['created']) . ' صورتحساب تازه صادر شد';
        }
        Activity::log('enrollment.update', 'ثبت‌نام ' . $e['first_name'] . ' ' . $e['last_name'] . ' در «' . $e['class_title'] . '» ویرایش شد'
            . ($parts ? ' (' . implode('، ', $parts) . ')' : ''), 'athletes/show', (int)$e['athlete_id']);
        flash('success', 'ثبت‌نام ویرایش شد.' . ($parts ? ' ' . implode('؛ ', $parts) . '.' : ''));
        $this->backTo($back, $e);
    }

    /**
     * Renew: an active enrollment with an end date is extended; an ended/cancelled one becomes a
     * new enrollment (capacity + duplicate checks, linked through renewed_from).
     */
    public function renew(): void
    {
        $id = get_int('id');
        $e = $this->load($id);
        $extend = $e['status'] === 'active';
        $months = 1;
        if ($e['end_date']) {
            $days = (int)((strtotime($e['end_date']) - strtotime($e['start_date'])) / 86400) + 1;
            $months = max(1, (int)round($days / 30.4));
        }
        $defStart = $extend ? null : max(today_sql(), $e['end_date'] ? date('Y-m-d', strtotime($e['end_date'] . ' +1 day')) : today_sql());
        $base = $extend ? date('Y-m-d', strtotime(($e['end_date'] ?: today_sql()) . ' +1 day')) : $defStart;
        $defEnd = date('Y-m-d', strtotime(Jdate::addMonths($base, $months) . ' -1 day'));
        $back = post_str('back', 20) ?: get_str('back', 20);

        if (!is_post()) {
            view('enrollments/renew', [
                'title' => $extend ? 'تمدید ثبت‌نام' : 'ثبت‌نام مجدد', 'nav' => 'enrollments', 'e' => $e, 'extend' => $extend,
                'defStart' => $defStart, 'defEnd' => $defEnd, 'months' => $months, 'errors' => [], 'back' => $back,
                'crumbs' => [[t('nav.enrollments'), url('enrollments')], [$e['first_name'] . ' ' . $e['last_name'], url('athletes/show', ['id' => $e['athlete_id']])]],
            ]);
            return;
        }
        $errors = [];
        $end = Jdate::toSql(post_num('end_j'));
        if ($end === null) {
            $errors['end_j'] = t('v.date');
        }
        if ($extend) {
            if (!$e['end_date']) {
                flash('info', 'این ثبت‌نام تاریخ پایان ندارد و خودکار ادامه دارد؛ تمدید لازم نیست.');
                $this->backTo($back, $e);
            }
            if ($end !== null && $end <= $e['end_date']) {
                $errors['end_j'] = 'تاریخ پایان جدید باید بعد از ' . jdate_fa($e['end_date']) . ' باشد.';
            }
        } else {
            $start = Jdate::toSql(post_num('start_j'));
            if ($start === null) {
                $errors['start_j'] = t('v.date');
            } elseif ($end !== null && $end < $start) {
                $errors['end_j'] = t('v.date_order');
            }
        }
        if ($errors) {
            flash('error', t('v.form'));
            view('enrollments/renew', [
                'title' => $extend ? 'تمدید ثبت‌نام' : 'ثبت‌نام مجدد', 'nav' => 'enrollments', 'e' => $e, 'extend' => $extend,
                'defStart' => $defStart, 'defEnd' => $defEnd, 'months' => $months, 'errors' => $errors, 'back' => $back,
                'old' => ['start_j' => post_num('start_j'), 'end_j' => post_num('end_j')],
            ]);
            return;
        }
        if ($extend) {
            DB::run('UPDATE {enrollments} SET end_date = ?, updated_at = ? WHERE id = ?', [$end, now_sql(), $id]);
            $n = Ledger::generateDue((int)$e['athlete_id'], $id);
            Activity::log('enrollment.renew', 'ثبت‌نام ' . $e['first_name'] . ' ' . $e['last_name'] . ' در «' . $e['class_title'] . '» تا ' . jdate_fa($end) . ' تمدید شد', 'athletes/show', (int)$e['athlete_id']);
            flash('success', 'ثبت‌نام تا ' . jdate_fa($end) . ' تمدید شد.' . ($n ? ' صورتحساب شهریه صادر شد.' : ''));
            $this->backTo($back, $e);
        }
        $result = DB::transaction(function () use ($e, $start, $end, $id) {
            $cap = (int)DB::value('SELECT capacity FROM {classes} WHERE id = ? FOR UPDATE', [(int)$e['class_id']]);
            if ((int)DB::value("SELECT COUNT(*) FROM {enrollments} WHERE class_id = ? AND athlete_id = ? AND status = 'active'", [(int)$e['class_id'], (int)$e['athlete_id']]) > 0) {
                return 'dup';
            }
            if ((int)DB::value("SELECT COUNT(*) FROM {enrollments} WHERE class_id = ? AND status = 'active'", [(int)$e['class_id']]) >= $cap) {
                return 'full';
            }
            return DB::insert('enrollments', [
                'athlete_id' => (int)$e['athlete_id'], 'class_id' => (int)$e['class_id'], 'start_date' => $start, 'end_date' => $end,
                'status' => 'active', 'discount_pct' => (int)$e['discount_pct'], 'renewed_from' => $id,
                'created_by' => Auth::id(), 'created_at' => now_sql(),
            ]);
        });
        if ($result === 'full' || $result === 'dup') {
            flash('error', t($result === 'full' ? 'flash.class_full' : 'flash.already_enrolled'));
            $this->backTo($back, $e);
        }
        $n = Ledger::generateDue((int)$e['athlete_id'], (int)$result);
        Activity::log('enrollment.renew', $e['first_name'] . ' ' . $e['last_name'] . ' دوباره در «' . $e['class_title'] . '» ثبت‌نام شد', 'athletes/show', (int)$e['athlete_id']);
        if (Sms::enabled('enroll')) {
            Sms::toAthlete((int)$e['athlete_id'], 'enroll', ['class' => $e['class_title'], 'date' => Jdate::fromSql($start)]);
        }
        flash('success', 'ثبت‌نام مجدد انجام شد.' . ($n ? ' صورتحساب شهریه صادر شد.' : ''));
        $this->backTo($back, $e);
    }

    private function load(int $id): array
    {
        return DB::one(
            'SELECT e.*, a.first_name, a.last_name, c.title AS class_title, c.fee, c.fee_period, s.name AS sport_name
             FROM {enrollments} e JOIN {athletes} a ON a.id = e.athlete_id JOIN {classes} c ON c.id = e.class_id
             JOIN {sports} s ON s.id = c.sport_id WHERE e.id = ?',
            [$id]
        ) ?? abort(404);
    }

    private function backTo(string $back, array $e): void
    {
        if ($back === 'class') {
            redirect('classes/show', ['id' => (int)$e['class_id']]);
        } elseif ($back === 'athlete') {
            redirect('athletes/show', ['id' => (int)$e['athlete_id']]);
        }
        redirect('enrollments');
    }
}
