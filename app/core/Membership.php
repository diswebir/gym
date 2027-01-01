<?php
declare(strict_types=1);

/**
 * Membership plans & session packs (v4, ADR-016).
 *
 * A plan is a product ("monthly gym access", "12-session pack"): validity in days, price, and for
 * packs a number of sessions. Selling one to an athlete creates a membership (a snapshot of the
 * plan: title, dates, sessions, price) and ONE ledger charge of kind 'plan' (due on the start date),
 * so plan revenue flows through the same FIFO ledger as tuition. A check-in deducts one session
 * from a pack with a single conditional UPDATE (never below zero, never outside the validity
 * window), so two kiosks can't spend the last session twice.
 *
 * State is derived, not stored: active = status active AND start <= today <= end AND (time plan OR
 * sessions left). "Expiring" = active and (ends within N days OR <= 2 sessions left).
 */
final class Membership
{
    public const WARN_DAYS = 7;
    public const WARN_SESSIONS = 2;

    public static function remaining(array $m): ?int
    {
        return $m['kind'] === 'sessions' ? max(0, (int)$m['sessions_total'] - (int)$m['sessions_used']) : null;
    }

    /** active | upcoming | expired | used_up | cancelled */
    public static function state(array $m, ?string $today = null): string
    {
        $today = $today ?? today_sql();
        if ($m['status'] === 'cancelled') {
            return 'cancelled';
        }
        if ($m['start_date'] > $today) {
            return 'upcoming';
        }
        if ($m['end_date'] < $today) {
            return 'expired';
        }
        if ($m['kind'] === 'sessions' && self::remaining($m) <= 0) {
            return 'used_up';
        }
        return 'active';
    }

    public static function expiring(array $m, ?string $today = null): bool
    {
        if (self::state($m, $today) !== 'active') {
            return false;
        }
        $days = (int)floor((strtotime($m['end_date']) - strtotime($today ?? today_sql())) / 86400);
        return $days <= self::WARN_DAYS || ($m['kind'] === 'sessions' && self::remaining($m) <= self::WARN_SESSIONS);
    }

    public static function daysLeft(array $m): int
    {
        return max(0, (int)floor((strtotime($m['end_date']) - strtotime(today_sql())) / 86400));
    }

    /** Memberships of one athlete, newest first, each with state/remaining/expiring. */
    public static function forAthlete(int $athleteId, bool $onlyCurrent = false): array
    {
        $rows = DB::all(
            'SELECT m.*, ch.id AS charge_id, ch.status AS charge_status FROM {memberships} m
             LEFT JOIN {charges} ch ON ch.membership_id = m.id AND ch.kind = \'plan\'
             WHERE m.athlete_id = ? ORDER BY m.status = \'active\' DESC, m.end_date DESC, m.id DESC LIMIT 50',
            [$athleteId]
        );
        $out = [];
        foreach ($rows as $m) {
            $m['state'] = self::state($m);
            $m['remaining'] = self::remaining($m);
            $m['expiring'] = self::expiring($m);
            if ($onlyCurrent && !in_array($m['state'], ['active', 'upcoming'], true)) {
                continue;
            }
            $out[] = $m;
        }
        return $out;
    }

    /** Memberships usable for a check-in today (active), soonest-ending first. */
    public static function usableToday(int $athleteId): array
    {
        $today = today_sql();
        return DB::all(
            "SELECT * FROM {memberships} WHERE athlete_id = ? AND status = 'active' AND start_date <= ? AND end_date >= ?
               AND (kind = 'time' OR sessions_used < sessions_total)
             ORDER BY end_date, id",
            [$athleteId, $today, $today]
        );
    }

    /**
     * Sell a plan to an athlete: membership + its charge + reallocation, in one transaction.
     * @return int membership id
     */
    public static function sell(int $athleteId, array $plan, string $startDate, int $discount, string $note = ''): int
    {
        $end = date('Y-m-d', strtotime($startDate . ' +' . max(1, (int)$plan['duration_days'] - 1) . ' days'));
        return DB::transaction(static function () use ($athleteId, $plan, $startDate, $end, $discount, $note) {
            DB::value('SELECT id FROM {athletes} WHERE id = ? FOR UPDATE', [$athleteId]);
            $mid = DB::insert('memberships', [
                'athlete_id' => $athleteId, 'plan_id' => (int)$plan['id'], 'title' => $plan['title'], 'kind' => $plan['kind'],
                'start_date' => $startDate, 'end_date' => $end,
                'sessions_total' => $plan['kind'] === 'sessions' ? (int)$plan['sessions'] : null, 'sessions_used' => 0,
                'price' => (int)$plan['price'], 'discount' => $discount, 'status' => 'active', 'note' => $note ?: null,
                'created_by' => Auth::id() ?: null, 'created_at' => now_sql(),
            ]);
            if ((int)$plan['price'] > 0) {
                DB::insert('charges', [
                    'athlete_id' => $athleteId, 'membership_id' => $mid, 'kind' => 'plan',
                    'title' => 'اشتراک ' . $plan['title'], 'period_start' => $startDate, 'period_end' => $end,
                    'amount' => (int)$plan['price'], 'discount' => $discount, 'due_date' => $startDate, 'status' => 'open',
                    'created_by' => Auth::id() ?: null, 'created_at' => now_sql(),
                ]);
                Ledger::reallocate($athleteId);
            }
            return $mid;
        });
    }

    /** Cancel a membership; optionally void its charge when nothing was paid on it. @return string ok | paid */
    public static function cancel(int $membershipId, string $reason, bool $voidCharge): string
    {
        $m = DB::one('SELECT * FROM {memberships} WHERE id = ?', [$membershipId]);
        if (!$m || $m['status'] === 'cancelled') {
            return 'ok';
        }
        $out = 'ok';
        DB::transaction(static function () use ($m, $reason, $voidCharge, &$out) {
            DB::run("UPDATE {memberships} SET status = 'cancelled', cancelled_by = ?, cancelled_at = ?, note = ? WHERE id = ?",
                [Auth::id() ?: null, now_sql(), mb_substr(trim(($m['note'] ? $m['note'] . ' | ' : '') . 'لغو: ' . $reason), 0, 255), (int)$m['id']]);
            if ($voidCharge) {
                $ch = DB::one("SELECT ch.id, COALESCE((SELECT SUM(amount) FROM {payment_allocations} WHERE charge_id = ch.id), 0) AS paid
                               FROM {charges} ch WHERE ch.membership_id = ? AND ch.status = 'open'", [(int)$m['id']]);
                if ($ch && (int)$ch['paid'] === 0) {
                    DB::run("UPDATE {charges} SET status = 'void', voided_by = ?, voided_at = ?, void_reason = ? WHERE id = ?",
                        [Auth::id() ?: null, now_sql(), mb_substr('لغو اشتراک: ' . $reason, 0, 255), (int)$ch['id']]);
                    Ledger::reallocate((int)$m['athlete_id']);
                } elseif ($ch) {
                    $out = 'paid';
                }
            }
        });
        return $out;
    }

    /** Deduct one session atomically. True when a session was taken. */
    public static function deduct(int $membershipId): bool
    {
        $today = today_sql();
        return DB::run(
            "UPDATE {memberships} SET sessions_used = sessions_used + 1
             WHERE id = ? AND status = 'active' AND kind = 'sessions' AND sessions_used < sessions_total AND start_date <= ? AND end_date >= ?",
            [$membershipId, $today, $today]
        )->rowCount() === 1;
    }

    /** Give a session back (voided check-in). */
    public static function refund(int $membershipId): void
    {
        DB::run("UPDATE {memberships} SET sessions_used = sessions_used - 1 WHERE id = ? AND kind = 'sessions' AND sessions_used > 0", [$membershipId]);
    }

    /** Club-wide list of active memberships that expire soon (dashboard, notifications, SMS). */
    public static function expiringSoon(int $limit = 50): array
    {
        $today = today_sql();
        $rows = DB::all(
            "SELECT m.*, a.first_name, a.last_name, a.mobile FROM {memberships} m JOIN {athletes} a ON a.id = m.athlete_id
             WHERE m.status = 'active' AND a.is_active = 1 AND m.start_date <= :t1 AND m.end_date >= :t2
               AND (m.end_date <= :warn OR (m.kind = 'sessions' AND m.sessions_total - m.sessions_used <= :ws))
             ORDER BY m.end_date, m.id LIMIT :lim",
            ['t1' => $today, 't2' => $today, 'warn' => date('Y-m-d', strtotime('+' . self::WARN_DAYS . ' days')), 'ws' => self::WARN_SESSIONS, 'lim' => $limit]
        );
        foreach ($rows as &$r) {
            $r['remaining'] = self::remaining($r);
            $r['days_left'] = self::daysLeft($r);
        }
        unset($r);
        return array_values(array_filter($rows, static fn($r) => $r['kind'] !== 'sessions' || $r['remaining'] > 0));
    }

    /**
     * Optional SMS to athletes whose plan is about to expire: once per membership, capped per run,
     * on the first admin request of the day (same pattern as debt reminders, ADR-011).
     * @return array{sent:int, failed:int}
     */
    public static function autoExpirySms(int $cap = 30): array
    {
        $out = ['sent' => 0, 'failed' => 0];
        $lock = 'gym_plan_sms_' . DB::prefix();
        if ((int)DB::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return $out;
        }
        try {
            if (setting('sms_plan_auto_on') === today_sql()) {
                return $out;
            }
            set_setting('sms_plan_auto_on', today_sql());
            $fails = 0;
            foreach (self::expiringSoon(200) as $m) {
                if ($out['sent'] >= $cap || $fails >= 3) {
                    break;
                }
                if ($m['expiry_notified_on'] !== null || !Sms::normalizeMobile($m['mobile'])) {
                    continue;
                }
                $left = $m['kind'] === 'sessions' ? fa((string)$m['remaining']) . ' جلسه' : fa((string)$m['days_left']) . ' روز';
                $r = Sms::toAthlete((int)$m['athlete_id'], 'plan', ['plan' => $m['title'], 'date' => Jdate::fromSql($m['end_date']), 'left' => $left]);
                DB::run('UPDATE {memberships} SET expiry_notified_on = ? WHERE id = ?', [today_sql(), (int)$m['id']]);
                if ($r === 'failed') {
                    $out['failed']++;
                    $fails++;
                } else {
                    $out['sent']++;
                    $fails = 0;
                }
            }
        } finally {
            DB::value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
        return $out;
    }
}
