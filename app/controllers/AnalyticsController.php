<?php
declare(strict_types=1);

/** Reports & analytics + coach payroll (v4, ADR-017). Admin only. */
final class AnalyticsController
{
    private const TABS = ['attendance', 'members', 'revenue', 'payroll'];

    public function index(): void
    {
        $tab = get_str('tab', 12);
        $tab = in_array($tab, self::TABS, true) ? $tab : 'attendance';
        [$from, $to, $label] = Analytics::monthFromKey(get_str('m', 8));
        $data = ['title' => 'تحلیل و حق‌الزحمه', 'nav' => 'analytics', 'tab' => $tab, 'from' => $from, 'to' => $to, 'label' => $label,
            'mkey' => Analytics::monthKey($from), 'months' => array_reverse(Analytics::months(12))];
        switch ($tab) {
            case 'attendance':
                $data['byClass'] = Analytics::attendanceByClass($from, $to);
                $data['byCoach'] = Analytics::attendanceByCoach($from, $to);
                break;
            case 'members':
                $data['members'] = Analytics::members(12);
                break;
            case 'revenue':
                $data['revenue'] = Analytics::revenue($from, $to);
                $data['trend'] = Analytics::revenueTrend(6);
                break;
            case 'payroll':
                $data['payroll'] = Analytics::payroll($from, $to);
                break;
        }
        view('analytics/index', $data);
    }

    public function csv(): void
    {
        $type = get_str('type', 20);
        [$from, $to, $label] = Analytics::monthFromKey(get_str('m', 8));
        $slug = str_replace('/', '-', Analytics::monthKey($from));
        switch ($type) {
            case 'attendance':
                $rows = array_map(static fn($r) => [$r['title'], $r['sport_name'], $r['coach_name'] ?? '', $r['sessions'], $r['records'], $r['present'], $r['absent'], $r['rate'] ?? ''],
                    Analytics::attendanceByClass($from, $to));
                send_csv("attendance-by-class-$slug.csv", ['کلاس', 'رشته', 'مربی', 'جلسه برگزارشده', 'رکورد حضور', 'حاضر/تأخیر', 'غایب', 'نرخ حضور ٪'], $rows);
                break;
            case 'coaches':
                $rows = array_map(static fn($r) => [$r['coach_name'], $r['classes'], $r['sessions'], $r['records'], $r['present'], $r['rate'] ?? ''],
                    Analytics::attendanceByCoach($from, $to));
                send_csv("attendance-by-coach-$slug.csv", ['مربی', 'کلاس', 'جلسه برگزارشده', 'رکورد حضور', 'حاضر/تأخیر', 'نرخ حضور ٪'], $rows);
                break;
            case 'members':
                $rows = array_map(static fn($r) => [$r['label'], $r['active'], $r['new'], $r['churned']], Analytics::members(12));
                send_csv('members-trend.csv', ['ماه', 'فعال', 'ثبت‌نام جدید', 'ریزش'], $rows);
                break;
            case 'revenue':
                $r = Analytics::revenue($from, $to);
                $src = ['class' => 'کلاس', 'plan' => 'اشتراک', 'other' => 'سایر'];
                $rows = array_map(static fn($x) => [$src[$x['src']] ?? $x['src'], $x['name'], $x['amount'], $x['payers']], $r['rows']);
                $rows[] = ['اعتبار (پیش‌پرداخت تخصیص‌نیافته)', '', $r['credit'], ''];
                send_csv("revenue-$slug.csv", ['منبع', 'عنوان', 'درآمد (تومان)', 'پرداخت‌کننده'], $rows);
                break;
            case 'payroll':
                $mode = ['none' => 'تعیین نشده', 'session' => 'جلسه‌ای', 'percent' => 'درصدی'];
                $rows = array_map(static fn($p) => [$p['full_name'], $mode[$p['pay_mode']] ?? '', $p['pay_rate'], $p['sessions'], $p['present'], $p['revenue'], $p['pay']],
                    Analytics::payroll($from, $to));
                send_csv("payroll-$slug.csv", ['مربی', 'روش محاسبه', 'نرخ', 'جلسه برگزارشده', 'حضور', 'درآمد کلاس‌ها (تومان)', 'حق‌الزحمه (تومان)'], $rows);
                break;
            default:
                abort(404);
        }
    }

    /** Printable monthly statement for one coach. */
    public function statement(): void
    {
        $coachId = get_int('coach');
        [$from, $to, $label] = Analytics::monthFromKey(get_str('m', 8));
        $rows = Analytics::payroll($from, $to, $coachId);
        $p = $rows[0] ?? abort(404);
        $sessions = DB::all(
            'SELECT t.session_date, c.title, COUNT(*) AS records, SUM(t.status IN (\'present\',\'late\')) AS present
             FROM {attendance} t JOIN {classes} c ON c.id = t.class_id
             WHERE c.coach_id = ? AND t.session_date BETWEEN ? AND ? GROUP BY t.session_date, c.id, c.title ORDER BY t.session_date, c.title',
            [$coachId, $from, $to]
        );
        header('Cache-Control: private, no-store');
        view('analytics/statement', ['title' => 'صورت‌حساب حق‌الزحمه ' . $p['full_name'] . ' — ' . $label, 'p' => $p, 'label' => $label,
            'from' => $from, 'to' => $to, 'sessions' => $sessions,
            'club' => ['phone' => (string)setting('club_phone', ''), 'address' => (string)setting('club_address', '')]], 'layout/print');
    }
}
