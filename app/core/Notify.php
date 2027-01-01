<?php
declare(strict_types=1);

/**
 * In-app notifications for staff (v4, ADR-018). One row per recipient; UNIQUE(user_id, dedupe_key)
 * makes every producer idempotent (a re-run of the daily pass or a replayed payment callback adds
 * nothing). Producers: a successful online payment (admins, immediately) and a daily pass on the
 * first staff request of the day: plans about to expire (admins), overdue debts (admins: club
 * summary; coaches: their own athletes, ADR-008 amendment), birthdays (admins: all; coaches: own).
 * Old read notifications are pruned after 60 days.
 */
final class Notify
{
    public const KINDS = ['payment' => 'پرداخت آنلاین', 'plan' => 'اشتراک رو به پایان', 'overdue' => 'بدهی معوق', 'birthday' => 'تولد', 'system' => 'سامانه'];

    public static function add(int $userId, string $kind, string $title, string $body, string $route, array $params, string $key): void
    {
        $link = $route === '' ? null : mb_substr(str_replace('%2F', '/', http_build_query(array_merge(['r' => $route], $params))), 0, 190);
        try {
            DB::run('INSERT IGNORE INTO {notifications} (user_id, kind, title, body, link, dedupe_key, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$userId, $kind, mb_substr($title, 0, 190), mb_substr($body, 0, 255), $link, mb_substr($key, 0, 80), now_sql()]);
        } catch (Throwable $e) {
            error_log('notify failed: ' . $e->getMessage());
        }
    }

    public static function toAdmins(string $kind, string $title, string $body, string $route, array $params, string $key): void
    {
        foreach (DB::all("SELECT id FROM {users} WHERE role = 'admin' AND is_active = 1") as $u) {
            self::add((int)$u['id'], $kind, $title, $body, $route, $params, $key);
        }
    }

    public static function unreadCount(int $userId): int
    {
        try {
            return (int)DB::value('SELECT COUNT(*) FROM {notifications} WHERE user_id = ? AND read_at IS NULL', [$userId]);
        } catch (Throwable $e) {
            return 0;
        }
    }

    public static function forUser(int $userId, int $limit = 60): array
    {
        return DB::all('SELECT * FROM {notifications} WHERE user_id = ? ORDER BY read_at IS NULL DESC, created_at DESC, id DESC LIMIT ?', [$userId, $limit]);
    }

    /** Safe href for a stored link (always an app route, never an outside URL). */
    public static function href(?string $link): string
    {
        if ($link === null || !preg_match('~^r=[a-z/\-]+(&[a-z_]+=[A-Za-z0-9_\-]*)*$~', $link)) {
            return url('notifications');
        }
        return BASE_URL . 'index.php?' . $link;
    }

    /** Daily producers; idempotent per day via dedupe keys, guarded by a lock. */
    public static function daily(): void
    {
        $lock = 'gym_notify_' . DB::prefix();
        if ((int)DB::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return;
        }
        try {
            if (setting('notify_daily_on') === today_sql()) {
                return;
            }
            set_setting('notify_daily_on', today_sql());
            $d = today_sql();
            $admins = DB::all("SELECT id FROM {users} WHERE role = 'admin' AND is_active = 1");
            $coaches = DB::all("SELECT id, coach_id FROM {users} WHERE role = 'coach' AND is_active = 1 AND coach_id IS NOT NULL");

            // Plans about to expire (admins), one per membership.
            foreach (Membership::expiringSoon(40) as $m) {
                $left = $m['kind'] === 'sessions' && $m['remaining'] <= Membership::WARN_SESSIONS
                    ? fa((string)$m['remaining']) . ' جلسه مانده' : fa((string)$m['days_left']) . ' روز مانده';
                foreach ($admins as $u) {
                    self::add((int)$u['id'], 'plan', 'اشتراک رو به پایان: ' . $m['first_name'] . ' ' . $m['last_name'],
                        $m['title'] . ' · ' . $left, 'athletes/show', ['id' => (int)$m['athlete_id']], 'plan:' . $m['id']);
                }
            }

            // Overdue: admins get one club summary per day; coaches their own athletes.
            $k = Ledger::kpis();
            if ($k['overdue_count'] > 0) {
                foreach ($admins as $u) {
                    self::add((int)$u['id'], 'overdue', fa((string)$k['overdue_count']) . ' ورزشکار بدهی معوق دارند',
                        'جمع معوق: ' . money($k['overdue_amount']), 'finance', [], 'overdue:' . $d);
                }
            }
            foreach ($coaches as $c) {
                $own = array_filter(Ledger::debtors(100, (int)$c['coach_id']), static fn($r) => $r['overdue'] > 0);
                if ($own) {
                    self::add((int)$c['id'], 'overdue', fa((string)count($own)) . ' نفر از ورزشکاران شما بدهی معوق دارند',
                        'برای پیگیری با مدیر باشگاه هماهنگ کنید.', 'dashboard', [], 'overdue:' . $d);
                }
            }

            // Birthdays today (Jalali month/day).
            [, $jm, $jd] = Jdate::parts($d);
            $born = [];
            foreach (DB::all('SELECT id, first_name, last_name, birth_date FROM {athletes} WHERE is_active = 1 AND birth_date IS NOT NULL') as $a) {
                [, $bm, $bd] = Jdate::parts($a['birth_date']);
                if ($bm === $jm && $bd === $jd) {
                    $born[] = $a;
                }
            }
            foreach ($born as $a) {
                $title = 'تولد ' . $a['first_name'] . ' ' . $a['last_name'];
                foreach ($admins as $u) {
                    self::add((int)$u['id'], 'birthday', $title, 'امروز تولد این ورزشکار است.', 'athletes/show', ['id' => (int)$a['id']], 'bday:' . $a['id'] . ':' . $d);
                }
                foreach ($coaches as $c) {
                    $mine = (int)DB::value("SELECT COUNT(*) FROM {enrollments} e JOIN {classes} cl ON cl.id = e.class_id
                        WHERE e.athlete_id = ? AND e.status = 'active' AND cl.coach_id = ?", [(int)$a['id'], (int)$c['coach_id']]);
                    if ($mine) {
                        self::add((int)$c['id'], 'birthday', $title, 'امروز تولد این ورزشکار است.', 'athletes/show', ['id' => (int)$a['id']], 'bday:' . $a['id'] . ':' . $d);
                    }
                }
            }
            DB::run('DELETE FROM {notifications} WHERE read_at IS NOT NULL AND created_at < ?', [date('Y-m-d H:i:s', time() - 60 * 86400)]);
        } catch (Throwable $e) {
            error_log('daily notifications failed: ' . $e->getMessage());
        } finally {
            DB::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }
}
