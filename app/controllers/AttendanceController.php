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
                $this->syncSessionCharges($classId, $date, $sent, $allowed);
            }
            flash('success', 'حضور و غیاب ' . fa($n) . ' نفر ثبت شد.');
            redirect('attendance', ['class' => $classId, 'date' => Jdate::fromSql($date)]);
        }

        $isClassDay = (bool)((int)$class['days_mask'] & (1 << Jdate::weekdayIndex($date)));
        view('attendance/take', [
            'title' => 'حضور و غیاب: ' . $class['title'], 'nav' => 'classes', 'class' => $class, 'roster' => $roster,
            'date' => $date, 'isClassDay' => $isClassDay, 'statuses' => self::STATUSES,
            'prevDate' => date('Y-m-d', strtotime($date . ' -1 day')),
            'nextDate' => $date < today_sql() ? date('Y-m-d', strtotime($date . ' +1 day')) : null,
        ]);
    }

    /**
     * Per-session tuition follows attendance: present/late creates (or re-opens) the session
     * charge, absent/excused voids it. Runs with system authority: a coach taking attendance
     * never sees or edits money, the ledger just stays consistent.
     */
    private function syncSessionCharges(int $classId, string $date, array $sent, array $allowed): void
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
