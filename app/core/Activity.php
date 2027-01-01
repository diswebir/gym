<?php
declare(strict_types=1);

/**
 * Lightweight activity log: who did what, for the dashboard feed and basic accountability
 * (financial actions, user management, upgrades). Never stores secrets or full PII.
 */
final class Activity
{
    public static function log(string $action, string $summary, ?string $route = null, ?int $refId = null): void
    {
        try {
            DB::insert('activity_log', [
                'user_id' => Auth::id() ?: null,
                'action' => mb_substr($action, 0, 40),
                'summary' => mb_substr($summary, 0, 255),
                'route' => $route,
                'ref_id' => $refId,
                'ip' => client_ip(),
                'created_at' => now_sql(),
            ]);
        } catch (Throwable $e) {
            // Logging must never break the action itself (e.g. before the v2 upgrade ran).
            error_log('activity log failed: ' . $e->getMessage());
        }
    }

    public static function recent(int $limit = 8): array
    {
        return DB::all(
            'SELECT l.*, u.full_name FROM {activity_log} l LEFT JOIN {users} u ON u.id = l.user_id
             ORDER BY l.created_at DESC, l.id DESC LIMIT ?',
            [$limit]
        );
    }
}
