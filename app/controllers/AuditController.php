<?php
declare(strict_types=1);

/** Audit log: filterable view of {activity_log} (admin only). */
final class AuditController
{
    public const ENTITIES = [
        'payment' => 'پرداخت', 'charge' => 'صورتحساب', 'finance' => 'مالی', 'enrollment' => 'ثبت‌نام', 'athlete' => 'ورزشکار',
        'class' => 'کلاس', 'session' => 'تعطیلی جلسه', 'user' => 'کاربر', 'settings' => 'تنظیمات', 'sms' => 'پیامک',
        'backup' => 'پشتیبان', 'export' => 'خروجی', 'portal' => 'پنل ورزشکار', 'auth' => 'ورود', 'system' => 'سیستم',
    ];
    private const PER_PAGE = 50;

    public function index(): void
    {
        [$where, $params, $f] = $this->filters();
        $total = (int)DB::value("SELECT COUNT(*) FROM {activity_log} l WHERE $where", $params);
        $pages = max(1, (int)ceil($total / self::PER_PAGE));
        $page = min(max(1, get_int('page')), $pages);
        $rows = DB::all(
            "SELECT l.*, u.full_name, u.role FROM {activity_log} l LEFT JOIN {users} u ON u.id = l.user_id
             WHERE $where ORDER BY l.created_at DESC, l.id DESC LIMIT :lim OFFSET :off",
            $params + ['lim' => self::PER_PAGE, 'off' => ($page - 1) * self::PER_PAGE]
        );
        $actions = array_column(DB::all('SELECT DISTINCT action FROM {activity_log} ORDER BY action LIMIT 200'), 'action');
        view('audit/index', [
            'title' => 'گزارش فعالیت‌ها', 'nav' => 'audit', 'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages,
            'f' => $f, 'actions' => $actions, 'users' => DB::all('SELECT id, full_name, role FROM {users} ORDER BY full_name'),
        ]);
    }

    public function csv(): void
    {
        [$where, $params] = $this->filters();
        $rows = DB::all(
            "SELECT l.*, u.full_name FROM {activity_log} l LEFT JOIN {users} u ON u.id = l.user_id WHERE $where ORDER BY l.created_at DESC, l.id DESC LIMIT 20000",
            $params
        );
        $out = [];
        foreach ($rows as $r) {
            $out[] = [Jdate::fromSql($r['created_at']) . ' ' . substr($r['created_at'], 11, 8), $r['full_name'] ?? 'سیستم / ورزشکار', $r['action'],
                self::ENTITIES[strtok($r['action'], '.')] ?? '', $r['summary'], $r['ip']];
        }
        send_csv('audit-' . date('Ymd') . '.csv', ['زمان', 'کاربر', 'عملیات', 'بخش', 'شرح', 'IP'], $out);
    }

    /** @return array{0:string, 1:array, 2:array} where, params, current filter values */
    private function filters(): array
    {
        $f = ['user' => get_int('user'), 'entity' => get_str('entity', 20), 'action' => get_str('action', 40),
            'from' => get_str('from', 10), 'to' => get_str('to', 10), 'q' => get_str('q', 80)];
        $w = ['1 = 1'];
        $p = [];
        if ($f['user']) {
            $w[] = 'l.user_id = :u';
            $p['u'] = $f['user'];
        }
        if (isset(self::ENTITIES[$f['entity']])) {
            $w[] = 'l.action LIKE :ent';
            $p['ent'] = $f['entity'] . '.%';
        } else {
            $f['entity'] = '';
        }
        if ($f['action'] !== '' && preg_match('/^[a-z_]+\.[a-z_]+$/', $f['action'])) {
            $w[] = 'l.action = :act';
            $p['act'] = $f['action'];
        } else {
            $f['action'] = '';
        }
        $from = $f['from'] !== '' ? Jdate::toSql($f['from']) : null;
        $to = $f['to'] !== '' ? Jdate::toSql($f['to']) : null;
        if ($from) {
            $w[] = 'l.created_at >= :from';
            $p['from'] = $from . ' 00:00:00';
        }
        if ($to) {
            $w[] = 'l.created_at <= :to';
            $p['to'] = $to . ' 23:59:59';
        }
        if ($f['q'] !== '') {
            $w[] = 'l.summary LIKE :q';
            $p['q'] = '%' . addcslashes($f['q'], '%_\\') . '%';
        }
        return [implode(' AND ', $w), $p, $f];
    }
}
