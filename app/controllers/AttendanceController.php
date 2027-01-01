<?php
declare(strict_types=1);

final class AttendanceController
{
    private const STATUSES = ['present', 'late', 'absent', 'excused'];

    public function take(): void
    {
        $classId = get_int('class');
        if (!$classId || !Auth::canAccessClass($classId)) {
            abort(403, t('flash.forbidden'));
        }
        $class = DB::one(
            'SELECT c.*, s.name AS sport_name FROM {classes} c JOIN {sports} s ON s.id = c.sport_id WHERE c.id = ?',
            [$classId]
        ) ?? abort(404);

        $dateJ = is_post() ? post_num('date') : to_latin_digits(get_str('date', 12));
        $date = $dateJ === '' ? today_sql() : Jdate::toSql($dateJ);
        if ($date === null || $date > today_sql()) {
            flash('error', $date === null ? t('v.date') : 'ثبت حضور برای تاریخ آینده ممکن نیست.');
            $date = today_sql();
        }

        // Roster on that date: enrollments that covered the date (start <= date <= end, or still active).
        $roster = DB::all(
            "SELECT a.id, a.first_name, a.last_name, a.photo, t.status AS att
             FROM {enrollments} e
             JOIN {athletes} a ON a.id = e.athlete_id
             LEFT JOIN {attendance} t ON t.class_id = e.class_id AND t.athlete_id = a.id AND t.session_date = :d1
             WHERE e.class_id = :cid AND e.start_date <= :d2
               AND (e.end_date IS NULL OR e.end_date >= :d3) AND e.status <> 'cancelled'
             GROUP BY a.id, a.first_name, a.last_name, a.photo, t.status
             ORDER BY a.last_name, a.first_name",
            ['d1' => $date, 'cid' => $classId, 'd2' => $date, 'd3' => $date]
        );

        $cancelled = self::cancellation($classId, $date);
        if (is_post() && $cancelled !== null) {
            flash('error', 'این جلسه تعطیل اعلام شده است (' . $cancelled . ')؛ حضور و غیاب برای آن ثبت نمی‌شود.');
            redirect('attendance', ['class' => $classId, 'date' => Jdate::fromSql($date)]);
        }
        if (is_post() && $dateJ !== '' && Jdate::toSql($dateJ) === $date) {
            $sent = (array)($_POST['att'] ?? []);
            $allowed = array_column($roster, 'id');
            $n = 0;
            DB::transaction(function () use ($sent, $allowed, $classId, $date, &$n) {
                foreach ($allowed as $aid) {
                    $st = $sent[$aid] ?? '';
                    if (!is_string($st) || !in_array($st, self::STATUSES, true)) {
                        continue;
                    }
                    DB::run(
                        'INSERT INTO {attendance} (class_id, athlete_id, session_date, status, recorded_by, recorded_at)
                         VALUES (?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)',
                        [$classId, (int)$aid, $date, $st, Auth::id(), now_sql()]
                    );
                    $n++;
                }
            });
            if ($class['fee_period'] === 'session' && (int)$class['fee'] > 0) {
                self::syncSessionCharges($classId, $date, $sent, $allowed);
            }
            flash('success', 'حضور و غیاب ' . fa($n) . ' نفر ثبت شد.');
            redirect('attendance', ['class' => $classId, 'date' => Jdate::fromSql($date)]);
        }

        $isClassDay = (bool)((int)$class['days_mask'] & (1 << Jdate::weekdayIndex($date)));
        view('attendance/take', [
            'title' => 'حضور و غیاب: ' . $class['title'], 'nav' => 'classes', 'class' => $class, 'roster' => $roster,
            'date' => $date, 'isClassDay' => $isClassDay, 'statuses' => self::STATUSES, 'cancelled' => $cancelled,
            'prevDate' => date('Y-m-d', strtotime($date . ' -1 day')),
            'nextDate' => $date < today_sql() ? date('Y-m-d', strtotime($date . ' +1 day')) : null,
        ]);
    }

    /** Reason the session of this class on this date is cancelled (class-specific or club holiday), or null. */
    public static function cancellation(int $classId, string $date): ?string
    {
        $r = DB::value(
            'SELECT reason FROM {session_cancellations} WHERE session_date = ? AND (class_id = ? OR class_id IS NULL) ORDER BY class_id IS NULL LIMIT 1',
            [$date, $classId]
        );
        return $r === null ? null : (string)$r;
    }

    /**
     * Attendance quick-check from the athlete card QR: today's sessions of this athlete (coach: only
     * their own classes), one tap per class. The link carries an HMAC tag so ids cannot be walked.
     */
    public function checkin(): void
    {
        $aid = get_int('a');
        $tag = get_str('k', 32);
        if (!$aid || !hash_equals(Crypto::tag('checkin|' . $aid), $tag)) {
            abort(404, 'کد کارت معتبر نیست.');
        }
        if (!Auth::canAccessAthlete($aid)) {
            abort(403, 'این ورزشکار در کلاس‌های شما ثبت‌نام فعال ندارد.');
        }
        $a = DB::one('SELECT id, first_name, last_name, photo, is_active FROM {athletes} WHERE id = ?', [$aid]) ?? abort(404);
        $today = today_sql();
        $bit = 1 << Jdate::weekdayIndex($today);
        $scope = Auth::isAdmin() ? '' : ' AND c.coach_id = ' . (int)Auth::coachId();
        $classes = DB::all(
            "SELECT c.id, c.title, c.start_time, c.end_time, c.fee, c.fee_period, s.name AS sport_name, t.status AS att
             FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id JOIN {sports} s ON s.id = c.sport_id
             LEFT JOIN {attendance} t ON t.class_id = c.id AND t.athlete_id = e.athlete_id AND t.session_date = ?
             WHERE e.athlete_id = ? AND e.status = 'active' AND c.is_active = 1 AND (c.days_mask & ?) > 0 $scope
             ORDER BY c.start_time",
            [$today, $aid, $bit]
        );
        foreach ($classes as &$c) {
            $c['cancelled'] = self::cancellation((int)$c['id'], $today);
        }
        unset($c);
        if (is_post()) {
            $classId = (int)post_num('class_id');
            $st = post_str('status', 10);
            $row = null;
            foreach ($classes as $c) {
                if ((int)$c['id'] === $classId) {
                    $row = $c;
                }
            }
            if (!$row || !in_array($st, self::STATUSES, true) || $row['cancelled'] !== null) {
                flash('error', $row && $row['cancelled'] !== null ? 'این جلسه تعطیل است.' : t('v.choice'));
                redirect('checkin', ['a' => $aid, 'k' => $tag]);
            }
            DB::run(
                'INSERT INTO {attendance} (class_id, athlete_id, session_date, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)',
                [$classId, $aid, $today, $st, Auth::id(), now_sql()]
            );
            if ($row['fee_period'] === 'session' && (int)$row['fee'] > 0) {
                self::syncSessionCharges($classId, $today, [$aid => $st], [$aid]);
            }
            flash('success', $a['first_name'] . ' ' . $a['last_name'] . ': ' . t('att.' . $st) . ' در «' . $row['title'] . '» ثبت شد.');
            redirect('checkin', ['a' => $aid, 'k' => $tag]);
        }
        view('attendance/checkin', ['title' => 'حضور سریع', 'nav' => 'classes', 'a' => $a, 'classes' => $classes, 'k' => $tag, 'statuses' => self::STATUSES]);
    }

    /**
     * Per-session tuition follows attendance: present/late creates (or re-opens) the session
     * charge, absent/excused voids it. Runs with system authority: a coach taking attendance
     * never sees or edits money, the ledger just stays consistent.
     */
    public static function syncSessionCharges(int $classId, string $date, array $sent, array $allowed): void
    {
        foreach ($allowed as $aid) {
            $st = $sent[$aid] ?? '';
            if (!is_string($st) || !in_array($st, self::STATUSES, true)) {
                continue;
            }
            $billable = in_array($st, ['present', 'late'], true);
            DB::run(
                "UPDATE {charges} SET status = ?, voided_by = ?, voided_at = ?
                 WHERE class_id = ? AND athlete_id = ? AND period_start = ? AND kind = 'tuition' AND status = ?",
                $billable ? ['open', null, null, $classId, (int)$aid, $date, 'void'] : ['void', Auth::id(), now_sql(), $classId, (int)$aid, $date, 'open']
            );
            if ($billable) {
                Ledger::generateDue((int)$aid);
            }
            Ledger::reallocate((int)$aid);
        }
    }
}
