<?php
declare(strict_types=1);

/** SMS settings, templates, test send, bulk debt reminders and the send log (admin only, ADR-011). */
final class SmsController
{
    public function index(): void
    {
        $counts = DB::one(
            "SELECT SUM(status = 'sent') AS sent, SUM(status = 'failed') AS failed, SUM(status = 'logged') AS logged
             FROM {sms_log} WHERE created_at >= ?",
            [date('Y-m-d H:i:s', time() - 30 * 86400)]
        );
        view('sms/index', [
            'title' => 'پیامک', 'nav' => 'sms', 'errors' => $_SESSION['_sms_errors'] ?? [],
            'driver' => Sms::driverName(), 'savedDriver' => (string)setting('sms_driver', 'log'), 'forced' => Sms::forcedLog(),
            'hasKey' => (string)setting('sms_api_key', '') !== '', 'sender' => (string)setting('sms_sender', ''),
            'interval' => (int)setting('sms_debt_interval_days', '7'),
            'recent' => DB::all('SELECT l.*, a.first_name, a.last_name FROM {sms_log} l LEFT JOIN {athletes} a ON a.id = l.athlete_id ORDER BY l.id DESC LIMIT 8'),
            'counts' => $counts, 'curl' => function_exists('curl_init'),
        ]);
        unset($_SESSION['_sms_errors']);
    }

    public function settings(): void
    {
        require_post();
        $driver = post_str('driver', 20);
        $errors = [];
        if (!array_key_exists($driver, Sms::DRIVERS)) {
            $errors['driver'] = t('v.choice');
        }
        $key = is_string($_POST['api_key'] ?? null) ? trim($_POST['api_key']) : '';
        if ($key !== '' && (strlen($key) > 200 || !preg_match('/^[\x21-\x7E]+$/', $key))) {
            $errors['api_key'] = 'کلید API فقط شامل حروف و ارقام انگلیسی است.';
        }
        $sender = preg_replace('/\D/', '', post_num('sender'));
        if ($driver !== 'log' && $sender === '') {
            $errors['sender'] = 'شماره خط ارسال را وارد کنید.';
        }
        $hasKey = (string)setting('sms_api_key', '') !== '' && !isset($_POST['clear_key']);
        if ($driver !== 'log' && $key === '' && !$hasKey) {
            $errors['api_key'] = 'برای این سرویس، کلید API لازم است.';
        }
        $interval = (int)post_num('interval');
        if ($interval < 1 || $interval > 60) {
            $errors['interval'] = 'عددی بین ۱ تا ۶۰ روز.';
        }
        $tpls = [];
        foreach (Sms::TEMPLATES as $kind => $def) {
            $t = trim(normalize_fa(is_string($_POST['tpl'][$kind] ?? null) ? $_POST['tpl'][$kind] : ''));
            if (mb_strlen($t) > 500) {
                $errors['tpl_' . $kind] = t('v.too_long');
            }
            $tpls[$kind] = $t;
        }
        if ($errors) {
            $_SESSION['_sms_errors'] = $errors;
            flash('error', t('v.form'));
            redirect('sms');
        }
        set_setting('sms_driver', $driver);
        set_setting('sms_sender', $sender);
        if (isset($_POST['clear_key'])) {
            set_setting('sms_api_key', '');
        } elseif ($key !== '') {
            set_setting('sms_api_key', Crypto::encrypt($key));
        }
        set_setting('sms_debt_interval_days', (string)$interval);
        foreach (['enroll', 'payment', 'cancel', 'debt_auto', 'plan_auto'] as $trig) {
            set_setting('sms_on_' . $trig, isset($_POST['on'][$trig]) ? '1' : '0');
        }
        foreach ($tpls as $kind => $t) {
            // Empty or unchanged default -> store empty (the built-in default keeps improving with upgrades).
            set_setting('sms_tpl_' . $kind, $t === Sms::TEMPLATES[$kind][1] ? '' : $t);
        }
        Activity::log('sms.settings', 'تنظیمات پیامک ذخیره شد (سرویس: ' . (Sms::DRIVERS[$driver] ?? $driver) . ($key !== '' ? '، کلید API تازه' : '') . ')', 'sms');
        flash('success', 'تنظیمات پیامک ذخیره شد.');
        redirect('sms');
    }

    public function test(): void
    {
        require_post();
        $mobile = Sms::normalizeMobile(post_num('mobile'));
        if ($mobile === null) {
            flash('error', t('v.mobile'));
            redirect('sms');
        }
        $st = Sms::send(null, $mobile, 'test', 'پیام آزمایشی از ' . APP_NAME . ' — اتصال سرویس پیامک برقرار است.');
        $last = DB::one('SELECT error FROM {sms_log} ORDER BY id DESC LIMIT 1');
        Activity::log('sms.test', 'پیامک آزمایشی به ' . fa($mobile) . ' (' . $st . ')', 'sms/log');
        flash($st === 'failed' ? 'error' : 'success', $st === 'sent' ? 'پیامک آزمایشی ارسال شد.' : ($st === 'logged' ? 'حالت آزمایشی: پیام فقط در گزارش ثبت شد (ارسالی انجام نشد).' : 'ارسال ناموفق بود: ' . ($last['error'] ?? '')));
        redirect('sms');
    }

    /** Bulk debt reminders from the finance debtors list. Throttled per athlete unless forced. */
    public function debtors(): void
    {
        require_post();
        $ids = array_slice(array_unique(array_map('intval', (array)($_POST['ids'] ?? []))), 0, 300);
        $interval = max(1, (int)setting('sms_debt_interval_days', '7'));
        $r = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        @set_time_limit(300);
        foreach ($ids as $id) {
            if ($id <= 0 || Sms::recentlySent($id, 'debt', $interval)) {
                $r['skipped']++;
                continue;
            }
            $st = Sms::debtReminder($id);
            if ($st === 'skipped') {
                $r['skipped']++;
            } elseif ($st === 'failed') {
                $r['failed']++;
            } else {
                $r['sent']++;
            }
        }
        if (!$ids) {
            flash('info', 'کسی انتخاب نشده بود.');
            redirect('finance');
        }
        Activity::log('sms.debt', 'یادآوری بدهی: ' . fa((string)$r['sent']) . ' ارسال، ' . fa((string)$r['skipped']) . ' ردشده، ' . fa((string)$r['failed']) . ' ناموفق', 'sms/log');
        flash($r['failed'] && !$r['sent'] ? 'error' : 'success', 'یادآوری بدهی: ' . fa((string)$r['sent']) . ' پیامک ' . (Sms::driverName() === 'log' ? 'ثبت شد (حالت آزمایشی)' : 'ارسال شد')
            . ($r['skipped'] ? '، ' . fa((string)$r['skipped']) . ' نفر رد شدند (یادآوری اخیر یا بدون بدهی)' : '') . ($r['failed'] ? '، ' . fa((string)$r['failed']) . ' ناموفق' : '') . '.');
        redirect('finance');
    }

    public function log(): void
    {
        $status = get_str('status', 10);
        $kind = get_str('kind', 20);
        $page = max(1, get_int('page'));
        $where = '1 = 1';
        $p = [];
        if (in_array($status, ['sent', 'failed', 'logged'], true)) {
            $where .= ' AND l.status = :st';
            $p['st'] = $status;
        }
        if ($kind !== '' && (isset(Sms::TEMPLATES[$kind]) || $kind === 'test')) {
            $where .= ' AND l.kind = :k';
            $p['k'] = $kind;
        }
        $total = (int)DB::value("SELECT COUNT(*) FROM {sms_log} l WHERE $where", $p);
        $per = 50;
        $pages = max(1, (int)ceil($total / $per));
        $page = min($page, $pages);
        $rows = DB::all("SELECT l.*, a.first_name, a.last_name, u.full_name AS sender_name FROM {sms_log} l
            LEFT JOIN {athletes} a ON a.id = l.athlete_id LEFT JOIN {users} u ON u.id = l.created_by
            WHERE $where ORDER BY l.id DESC LIMIT :lim OFFSET :off", $p + ['lim' => $per, 'off' => ($page - 1) * $per]);
        view('sms/log', ['title' => 'گزارش پیامک‌ها', 'nav' => 'sms', 'rows' => $rows, 'status' => $status, 'kind' => $kind,
            'page' => $page, 'pages' => $pages, 'total' => $total, 'crumbs' => [['پیامک', url('sms')]]]);
    }
}
