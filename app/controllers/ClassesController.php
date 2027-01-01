<?php
declare(strict_types=1);

final class ClassesController
{
    public function index(): void
    {
        $admin = Auth::isAdmin();
        $where = $admin ? '1 = 1' : 'c.coach_id = :coach';
        $params = $admin ? [] : ['coach' => Auth::coachId()];
        $sportId = get_int('sport');
        if ($sportId) {
            $where .= ' AND c.sport_id = :sport';
            $params['sport'] = $sportId;
        }
        $classes = DB::all(
            "SELECT c.*, s.name AS sport_name, co.full_name AS coach_name,
                (SELECT COUNT(*) FROM {enrollments} e WHERE e.class_id = c.id AND e.status = 'active') AS enrolled
             FROM {classes} c JOIN {sports} s ON s.id = c.sport_id LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE $where ORDER BY c.is_active DESC, c.start_time, c.title",
            $params
        );
        view('classes/index', [
            'title' => t('nav.classes'), 'nav' => 'classes', 'classes' => $classes, 'admin' => $admin,
            'sports' => DB::all('SELECT id, name FROM {sports} ORDER BY name'), 'sportId' => $sportId,
        ]);
    }

    public function show(): void
    {
        $id = get_int('id');
        if (!Auth::canAccessClass($id)) {
            abort(Auth::isAdmin() ? 404 : 403, t('flash.forbidden'));
        }
        $class = DB::one(
            'SELECT c.*, s.name AS sport_name, co.full_name AS coach_name
             FROM {classes} c JOIN {sports} s ON s.id = c.sport_id LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE c.id = ?',
            [$id]
        ) ?? abort(404);

        $roster = DB::all(
            "SELECT e.*, a.first_name, a.last_name, a.mobile, a.photo, a.is_active AS athlete_active,
                (SELECT COUNT(*) FROM {attendance} t WHERE t.class_id = e.class_id AND t.athlete_id = e.athlete_id AND t.status IN ('present','late')) AS attended
             FROM {enrollments} e JOIN {athletes} a ON a.id = e.athlete_id
             WHERE e.class_id = ? ORDER BY e.status = 'active' DESC, a.last_name, a.first_name",
            [$id]
        );
        $sessions = DB::all(
            "SELECT session_date, SUM(status IN ('present','late')) AS present, COUNT(*) AS total
             FROM {attendance} WHERE class_id = ? GROUP BY session_date ORDER BY session_date DESC LIMIT 10",
            [$id]
        );
        $active = count(array_filter($roster, static fn($r) => $r['status'] === 'active'));
        $candidates = [];
        if (Auth::isAdmin()) {
            $candidates = DB::all(
                "SELECT a.id, a.first_name, a.last_name, a.national_code FROM {athletes} a
                 WHERE a.is_active = 1 AND a.id NOT IN (SELECT athlete_id FROM {enrollments} WHERE class_id = ? AND status = 'active')
                 ORDER BY a.last_name, a.first_name",
                [$id]
            );
        }
        $feeImpact = null;
        if (Auth::isAdmin() && get_int('feechanged') && $class['fee'] !== null) {
            $feeImpact = Ledger::adjustable(null, $id);
        }
        $cancellations = DB::all(
            'SELECT * FROM {session_cancellations} WHERE (class_id = ? OR class_id IS NULL) AND session_date >= ? ORDER BY session_date LIMIT 8',
            [$id, date('Y-m-d', strtotime('-14 days'))]
        );
        view('classes/show', [
            'feeImpact' => $feeImpact, 'cancellations' => $cancellations,
            'title' => $class['title'], 'nav' => 'classes', 'class' => $class, 'roster' => $roster,
            'sessions' => $sessions, 'activeCount' => $active, 'candidates' => $candidates, 'admin' => Auth::isAdmin(),
        ]);
    }

    public function form(): void
    {
        $id = get_int('id');
        $class = ['id' => 0, 'title' => '', 'sport_id' => get_int('sport'), 'coach_id' => '', 'days_mask' => 0,
            'start_time' => '', 'end_time' => '', 'capacity' => 20, 'fee' => '', 'fee_period' => 'monthly',
            'location' => '', 'notes' => '', 'is_active' => 1];
        if ($id) {
            $class = DB::one('SELECT * FROM {classes} WHERE id = ?', [$id]) ?? abort(404);
            $class['start_time'] = substr($class['start_time'], 0, 5);
            $class['end_time'] = substr($class['end_time'], 0, 5);
        }
        $this->render($class, []);
    }

    public function save(): void
    {
        require_post();
        $id = get_int('id');
        if ($id && !DB::one('SELECT id FROM {classes} WHERE id = ?', [$id])) {
            abort(404);
        }
        $mask = 0;
        foreach ((array)($_POST['days'] ?? []) as $d) {
            $d = (int)$d;
            if ($d >= 0 && $d <= 6) {
                $mask |= 1 << $d;
            }
        }
        $data = [
            'title' => post_str('title', 150),
            'sport_id' => (int)post_num('sport_id'),
            'coach_id' => (int)post_num('coach_id'),
            'days_mask' => $mask,
            'start_time' => post_num('start_time'),
            'end_time' => post_num('end_time'),
            'capacity' => post_num('capacity'),
            'fee' => post_num('fee'),
            'fee_period' => post_str('fee_period', 10),
            'location' => post_str('location', 150),
            'notes' => post_str('notes', 2000),
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ];
        $errors = [];
        if ($data['title'] === '') {
            $errors['title'] = t('v.required');
        }
        if (!$data['sport_id'] || !DB::one('SELECT id FROM {sports} WHERE id = ?', [$data['sport_id']])) {
            $errors['sport_id'] = t('v.required');
        }
        if ($data['coach_id'] && !DB::one('SELECT id FROM {coaches} WHERE id = ?', [$data['coach_id']])) {
            $errors['coach_id'] = t('v.choice');
        }
        if ($mask === 0) {
            $errors['days'] = t('v.days');
        }
        if (!valid_time($data['start_time'])) {
            $errors['start_time'] = t('v.time');
        }
        if (!valid_time($data['end_time'])) {
            $errors['end_time'] = t('v.time');
        } elseif (empty($errors['start_time']) && $data['end_time'] <= $data['start_time']) {
            $errors['end_time'] = t('v.time_order');
        }
        if (!ctype_digit($data['capacity']) || (int)$data['capacity'] < 1 || (int)$data['capacity'] > 1000) {
            $errors['capacity'] = t('v.positive');
        } elseif ($id) {
            $enrolled = (int)DB::value("SELECT COUNT(*) FROM {enrollments} WHERE class_id = ? AND status = 'active'", [$id]);
            if ((int)$data['capacity'] < $enrolled) {
                $errors['capacity'] = 'ظرفیت نمی‌تواند کمتر از تعداد ثبت‌نام‌های فعال (' . fa($enrolled) . ') باشد.';
            }
        }
        $feeToman = $data['fee'] === '' ? null : parse_amount($data['fee']);
        if ($data['fee'] !== '' && $feeToman === null) {
            $errors['fee'] = t('v.number');
        }
        if (!in_array($data['fee_period'], ['session', 'monthly', 'term', 'once'], true)) {
            $data['fee_period'] = 'monthly';
        }
        if ($errors) {
            $this->render(array_merge($data, ['id' => $id, 'fee' => $feeToman]), $errors);
            return;
        }
        $data['coach_id'] = $data['coach_id'] ?: null;
        $data['capacity'] = (int)$data['capacity'];
        $data['fee'] = $feeToman;
        $data['fee_period'] = $data['fee'] === null ? null : $data['fee_period'];
        $data['location'] = $data['location'] ?: null;
        $data['notes'] = $data['notes'] ?: null;
        $data['start_time'] .= ':00';
        $data['end_time'] .= ':00';
        if ($id) {
            $before = DB::one('SELECT fee, fee_period FROM {classes} WHERE id = ?', [$id]);
            DB::update('classes', $data, $id);
            Activity::log('class.update', 'کلاس «' . $data['title'] . '» ویرایش شد', 'classes/show', $id);
            flash('success', t('flash.saved'));
            $feeChanged = $before && $data['fee'] !== null && (int)$before['fee'] !== (int)$data['fee'] && $before['fee_period'] === $data['fee_period'];
            if ($feeChanged) {
                Activity::log('class.fee', 'شهریه کلاس «' . $data['title'] . '» از ' . money((int)$before['fee']) . ' به ' . money((int)$data['fee']) . ' تغییر کرد', 'classes/show', $id);
                redirect('classes/show', ['id' => $id, 'feechanged' => 1]);
            }
        } else {
            $data['created_at'] = now_sql();
            $id = DB::insert('classes', $data);
            Activity::log('class.create', 'کلاس «' . $data['title'] . '» ساخته شد', 'classes/show', $id);
            flash('success', t('flash.created'));
        }
        redirect('classes/show', ['id' => $id]);
    }

    /** Apply the class's current fee to its unpaid charges of the current and upcoming periods. */
    public function applyFee(): void
    {
        require_post();
        $id = get_int('id');
        $class = DB::one('SELECT id, title, fee FROM {classes} WHERE id = ?', [$id]) ?? abort(404);
        if ($class['fee'] === null) {
            redirect('classes/show', ['id' => $id]);
        }
        $n = DB::transaction(static fn() => Ledger::reprice(Ledger::adjustable(null, $id), (int)$class['fee'], null));
        Activity::log('class.fee_apply', 'شهریه جدید کلاس «' . $class['title'] . '» روی ' . fa((string)$n) . ' صورتحساب پرداخت‌نشده اعمال شد', 'classes/show', $id);
        flash('success', $n ? fa((string)$n) . ' صورتحساب با شهریه جدید به‌روز شد.' : 'صورتحسابی برای به‌روزرسانی نبود.');
        redirect('classes/show', ['id' => $id]);
    }

    public function delete(): void
    {
        require_post();
        $id = get_int('id');
        if ((int)DB::value('SELECT COUNT(*) FROM {enrollments} WHERE class_id = ?', [$id]) > 0
            || (int)DB::value('SELECT COUNT(*) FROM {charges} WHERE class_id = ?', [$id]) > 0) {
            flash('error', 'این کلاس سابقه ثبت‌نام دارد؛ به جای حذف، آن را غیرفعال کنید.');
            redirect('classes/show', ['id' => $id]);
        }
        DB::run('DELETE FROM {classes} WHERE id = ?', [$id]);
        flash('success', t('flash.deleted'));
        redirect('classes');
    }

    private function render(array $class, array $errors): void
    {
        if ($errors) {
            flash('error', t('v.form'));
        }
        view('classes/form', [
            'title' => $class['id'] ? 'ویرایش کلاس' : 'کلاس جدید',
            'nav' => 'classes', 'class' => $class, 'errors' => $errors,
            'sports' => DB::all('SELECT id, name FROM {sports} WHERE is_active = 1 OR id = ? ORDER BY name', [(int)$class['sport_id']]),
            'coaches' => DB::all('SELECT id, full_name FROM {coaches} WHERE is_active = 1 OR id = ? ORDER BY full_name', [(int)$class['coach_id']]),
        ]);
    }
}
