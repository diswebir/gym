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
            flash('success', 'ثبت‌نام انجام شد.' . ($n ? ' صورتحساب شهریه صادر شد.' : ''));
        }
        redirect($back[0], $back[1]);
    }

    /** End or cancel an active enrollment (frees the seat). */
    public function end(): void
    {
        require_post();
        $id = get_int('id');
        $e = DB::one('SELECT * FROM {enrollments} WHERE id = ?', [$id]) ?? abort(404);
        $status = post_str('status', 10) === 'cancelled' ? 'cancelled' : 'ended';
        $endDate = $e['end_date'] && $e['end_date'] < today_sql() ? $e['end_date'] : today_sql();
        DB::run("UPDATE {enrollments} SET status = ?, end_date = ? WHERE id = ? AND status = 'active'", [$status, $endDate, $id]);
        flash('success', t('flash.saved'));
        $back = post_str('back', 20);
        if ($back === 'class') {
            redirect('classes/show', ['id' => (int)$e['class_id']]);
        } elseif ($back === 'athlete') {
            redirect('athletes/show', ['id' => (int)$e['athlete_id']]);
        }
        redirect('enrollments');
    }
}
