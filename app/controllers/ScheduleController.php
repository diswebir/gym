<?php
declare(strict_types=1);

/**
 * Weekly schedule (Saturday-first) and session cancellations / club holidays (v3).
 * A cancelled session is skipped by attendance, by per-session billing and by the dashboard;
 * monthly/term fees are not prorated (documented in the README).
 */
final class ScheduleController
{
    public const LANES = 4;

    public function index(): void
    {
        $admin = Auth::isAdmin();
        $coachF = $admin ? get_int('coach') : Auth::coachId();
        $sportF = get_int('sport');
        $locF = get_str('loc', 150);
        $weekJ = get_str('week', 10);
        $ref = $weekJ !== '' ? (Jdate::toSql($weekJ) ?? today_sql()) : today_sql();
        $weekStart = date('Y-m-d', strtotime($ref . ' -' . Jdate::weekdayIndex($ref) . ' days'));
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[$i] = date('Y-m-d', strtotime($weekStart . " +$i days"));
        }

        $where = 'c.is_active = 1';
        $params = [];
        if ($coachF) {
            $where .= ' AND c.coach_id = :coach';
            $params['coach'] = $coachF;
        }
        if ($sportF) {
            $where .= ' AND c.sport_id = :sport';
            $params['sport'] = $sportF;
        }
        if ($locF !== '') {
            $where .= ' AND c.location = :loc';
            $params['loc'] = $locF;
        }
        if (!$admin && $coachF <= 0) {
            $where .= ' AND 1 = 0';
        }
        $classes = DB::all(
            "SELECT c.id, c.title, c.days_mask, c.start_time, c.end_time, c.capacity, c.location, c.sport_id, c.coach_id,
                    s.name AS sport_name, co.full_name AS coach_name,
                    (SELECT COUNT(*) FROM {enrollments} e WHERE e.class_id = c.id AND e.status = 'active') AS enrolled
             FROM {classes} c JOIN {sports} s ON s.id = c.sport_id LEFT JOIN {coaches} co ON co.id = c.coach_id
             WHERE $where ORDER BY c.start_time, c.title",
            $params
        );
        $cancels = DB::all(
            'SELECT sc.*, c.title AS class_title FROM {session_cancellations} sc LEFT JOIN {classes} c ON c.id = sc.class_id
             WHERE sc.session_date BETWEEN ? AND ? ORDER BY sc.session_date',
            [$days[0], $days[6]]
        );
        $off = [];
        foreach ($cancels as $c) {
            $off[($c['class_id'] ?? 'all') . '|' . $c['session_date']] = $c;
        }

        // Grid geometry: 15-minute rows between the earliest start and the latest end hour.
        $minH = 24;
        $maxH = 0;
        foreach ($classes as $c) {
            $minH = min($minH, (int)substr($c['start_time'], 0, 2));
            $maxH = max($maxH, (int)ceil(((int)substr($c['end_time'], 0, 2) * 60 + (int)substr($c['end_time'], 3, 2)) / 60));
        }
        if (!$classes) {
            [$minH, $maxH] = [8, 20];
        }
        $maxH = max($maxH, $minH + 1);
        $events = [];
        for ($d = 0; $d < 7; $d++) {
            $todays = [];
            foreach ($classes as $c) {
                if ((int)$c['days_mask'] & (1 << $d)) {
                    $todays[] = $c;
                }
            }
            foreach (self::lanes($todays) as $ev) {
                $c = $ev['class'];
                $s = ((int)substr($c['start_time'], 0, 2) - $minH) * 4 + intdiv((int)substr($c['start_time'], 3, 2), 15);
                $e = ((int)substr($c['end_time'], 0, 2) - $minH) * 4 + (int)ceil((int)substr($c['end_time'], 3, 2) / 15);
                $cancel = $off[$c['id'] . '|' . $days[$d]] ?? ($off['all|' . $days[$d]] ?? null);
                $events[] = $ev + ['day' => $d, 'row' => $s + 2, 'span' => max(2, $e - $s), 'cancel' => $cancel, 'date' => $days[$d]];
            }
        }

        view('schedule/index', [
            'title' => 'برنامه هفتگی', 'nav' => 'schedule', 'admin' => $admin, 'classes' => $classes, 'events' => $events,
            'days' => $days, 'minH' => $minH, 'maxH' => $maxH, 'cancels' => $cancels, 'off' => $off,
            'coachF' => $coachF, 'sportF' => $sportF, 'locF' => $locF, 'weekStart' => $weekStart,
            'coaches' => $admin ? DB::all('SELECT id, full_name FROM {coaches} WHERE is_active = 1 ORDER BY full_name') : [],
            'sports' => DB::all('SELECT id, name FROM {sports} WHERE is_active = 1 ORDER BY name'),
            'locations' => array_column(DB::all("SELECT DISTINCT location FROM {classes} WHERE is_active = 1 AND location IS NOT NULL AND location <> '' ORDER BY location"), 'location'),
            'allClasses' => $admin ? DB::all('SELECT id, title FROM {classes} WHERE is_active = 1 ORDER BY title') : [],
            'upcoming' => $admin ? DB::all(
                'SELECT sc.*, c.title AS class_title FROM {session_cancellations} sc LEFT JOIN {classes} c ON c.id = sc.class_id
                 WHERE sc.session_date >= ? ORDER BY sc.session_date LIMIT 20',
                [today_sql()]
            ) : [],
            'smsOn' => Sms::enabled('cancel'),
            'errors' => $_SESSION['_sch_errors'] ?? [], 'old' => $_SESSION['_sch_old'] ?? [],
        ]);
        unset($_SESSION['_sch_errors'], $_SESSION['_sch_old']);
    }

    /**
     * Assign overlapping classes of one day to side-by-side lanes (max LANES).
     * @return array<int, array{class:array, lane:int, lanes:int}>
     */
    public static function lanes(array $classes): array
    {
        usort($classes, static fn($a, $b) => [$a['start_time'], $a['end_time']] <=> [$b['start_time'], $b['end_time']]);
        $out = [];
        $group = [];
        $groupEnd = '';
        $laneEnds = [];
        $flush = static function () use (&$group, &$out, &$laneEnds): void {
            $n = min(self::LANES, max(1, count($laneEnds)));
            foreach ($group as $g) {
                $out[] = ['class' => $g[0], 'lane' => min($g[1], self::LANES - 1), 'lanes' => $n];
            }
            $group = [];
            $laneEnds = [];
        };
        foreach ($classes as $c) {
            if ($group && $c['start_time'] >= $groupEnd) {
                $flush();
                $groupEnd = '';
            }
            $lane = null;
            foreach ($laneEnds as $i => $end) {
                if ($end <= $c['start_time']) {
                    $lane = $i;
                    break;
                }
            }
            if ($lane === null) {
                $lane = count($laneEnds);
            }
            $laneEnds[$lane] = $c['end_time'];
            $group[] = [$c, $lane];
            $groupEnd = max($groupEnd, $c['end_time']);
        }
        if ($group) {
            $flush();
        }
        return $out;
    }

    public function cancel(): void
    {
        require_post();
        $classId = (int)post_num('class_id');
        $dateJ = post_num('date_j');
        $reason = post_str('reason', 190);
        $notify = isset($_POST['notify']);
        $back = ['week' => $dateJ];
        $errors = [];
        $date = Jdate::toSql($dateJ);
        if ($date === null) {
            $errors['date_j'] = t('v.date');
        }
        $class = $classId ? DB::one('SELECT id, title, days_mask FROM {classes} WHERE id = ?', [$classId]) : null;
        if ($classId && !$class) {
            $errors['class_id'] = t('v.choice');
        }
        if ($reason === '') {
            $errors['reason'] = t('v.required');
        }
        if (!$errors) {
            $dup = (int)DB::value('SELECT COUNT(*) FROM {session_cancellations} WHERE session_date = ? AND ' . ($classId ? 'class_id = ?' : 'class_id IS NULL'),
                $classId ? [$date, $classId] : [$date]);
            if ($dup) {
                $errors['date_j'] = 'برای این تاریخ قبلاً تعطیلی ثبت شده است.';
            } elseif ($class && !((int)$class['days_mask'] & (1 << Jdate::weekdayIndex($date)))) {
                $errors['date_j'] = 'این کلاس در آن روز هفته جلسه ندارد.';
            }
        }
        if ($errors) {
            $_SESSION['_sch_errors'] = $errors;
            $_SESSION['_sch_old'] = ['class_id' => $classId, 'date_j' => $dateJ, 'reason' => $reason, 'notify' => $notify];
            flash('error', t('v.form'));
            redirect('schedule', $date ? ['week' => Jdate::fromSql($date)] : []);
        }
        $voided = 0;
        $id = DB::transaction(function () use ($classId, $date, $reason, &$voided) {
            $id = DB::insert('session_cancellations', [
                'class_id' => $classId ?: null, 'session_date' => $date, 'reason' => $reason,
                'created_by' => Auth::id(), 'created_at' => now_sql(),
            ]);
            // Attendance taken for a session that did not happen is removed, and per-session
            // charges for it are voided (system reason, so they re-open if the cancellation is undone
            // and attendance is recorded again).
            $cond = $classId ? 'class_id = ?' : '1 = 1';
            $p = $classId ? [$date, $classId] : [$date];
            $ids = array_column(DB::all("SELECT id FROM {charges} WHERE status = 'open' AND kind = 'tuition' AND period_start = ? AND $cond
                AND class_id IN (SELECT id FROM {classes} WHERE fee_period = 'session')", $p), 'id');
            $voided = Ledger::voidCharges($ids, Ledger::AUTO_VOID . 'تعطیلی جلسه');
            DB::run("DELETE FROM {attendance} WHERE session_date = ? AND $cond", $p);
            return $id;
        });
        $sent = 0;
        if ($notify) {
            $sent = self::notify($classId, $date, $reason);
            DB::run('UPDATE {session_cancellations} SET notified = ? WHERE id = ?', [$sent, $id]);
        }
        $label = $class ? 'جلسه «' . $class['title'] . '»' : 'همه کلاس‌ها (تعطیلی باشگاه)';
        Activity::log('session.cancel', $label . ' در ' . jdate_fa($date) . ' تعطیل شد — ' . $reason . ($sent ? ' (' . fa((string)$sent) . ' پیامک)' : ''), 'schedule');
        flash('success', $label . ' در ' . jdate_fa($date) . ' تعطیل شد.' . ($notify ? ' ' . fa((string)$sent) . ' پیامک اطلاع‌رسانی ثبت شد.' : '') . ($voided ? ' ' . fa((string)$voided) . ' شهریه جلسه‌ای باطل شد.' : ''));
        redirect('schedule', ['week' => Jdate::fromSql($date)]);
    }

    public function restore(): void
    {
        require_post();
        $id = get_int('id');
        $c = DB::one('SELECT sc.*, c.title FROM {session_cancellations} sc LEFT JOIN {classes} c ON c.id = sc.class_id WHERE sc.id = ?', [$id]) ?? abort(404);
        DB::run('DELETE FROM {session_cancellations} WHERE id = ?', [$id]);
        Activity::log('session.restore', 'تعطیلی ' . ($c['title'] ? '«' . $c['title'] . '»' : 'باشگاه') . ' در ' . jdate_fa($c['session_date']) . ' لغو شد', 'schedule');
        flash('success', 'تعطیلی لغو شد؛ جلسه طبق برنامه برگزار می‌شود. (پیامکی برای این تغییر ارسال نمی‌شود.)');
        redirect('schedule', ['week' => Jdate::fromSql($c['session_date'])]);
    }

    /** SMS the athletes actively enrolled in the class (or in every class meeting that day, for a holiday). */
    private static function notify(int $classId, string $date, string $reason): int
    {
        $bit = 1 << Jdate::weekdayIndex($date);
        $rows = DB::all(
            "SELECT DISTINCT e.athlete_id, c.title FROM {enrollments} e JOIN {classes} c ON c.id = e.class_id JOIN {athletes} a ON a.id = e.athlete_id
             WHERE e.status = 'active' AND a.is_active = 1 AND a.mobile IS NOT NULL AND c.is_active = 1 AND (c.days_mask & ?) > 0"
            . ($classId ? ' AND c.id = ?' : '') . ' LIMIT 500',
            $classId ? [$bit, $classId] : [$bit]
        );
        $n = 0;
        $seen = [];
        foreach ($rows as $r) {
            if (isset($seen[$r['athlete_id']])) {
                continue; // one message per athlete on a club holiday
            }
            $seen[$r['athlete_id']] = true;
            $st = Sms::toAthlete((int)$r['athlete_id'], 'cancel', ['class' => $classId ? $r['title'] : 'باشگاه', 'date' => Jdate::fromSql($date), 'reason' => $reason]);
            if ($st !== 'failed') {
                $n++;
            }
        }
        return $n;
    }
}
