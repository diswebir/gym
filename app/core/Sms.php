<?php
declare(strict_types=1);

/**
 * SMS notifications (v3, ADR-011).
 *
 * Pluggable drivers behind one small interface; every attempt is written to {sms_log} with its
 * outcome. Sending never breaks the action that triggered it (errors are logged, not thrown).
 * The API key is stored encrypted (Crypto) and never rendered back into a page.
 *
 * Safety: the "log" driver records the message without any network call. It is the default
 * after install/upgrade, and the environment variable GYM_SMS_FORCE_LOG=1 forces it regardless
 * of settings (used by the test suites so no test can ever send a real message).
 */
interface SmsDriver
{
    public function name(): string;

    /** @return array{ok:bool, ref:?string, error:?string} */
    public function send(string $mobile, string $text): array;
}

/** Minimal HTTP client over cURL; the transport can be replaced in tests. */
final class SmsHttp
{
    /** @var null|Closure(string,string,array,string):array{0:int,1:string} */
    public static ?Closure $transport = null;

    /** @return array{0:int,1:string} [http status, body] */
    public static function post(string $url, array $headers, string $body, int $timeout = 8): array
    {
        if (self::$transport !== null) {
            return (self::$transport)('POST', $url, $headers, $body);
        }
        if (!function_exists('curl_init')) {
            throw new RuntimeException('افزونه cURL روی هاست فعال نیست.');
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res === false) {
            throw new RuntimeException('ارتباط با سرویس پیامک برقرار نشد: ' . mb_substr($err, 0, 120));
        }
        return [$code, (string)$res];
    }
}

final class LogSmsDriver implements SmsDriver
{
    public function name(): string
    {
        return 'log';
    }

    public function send(string $mobile, string $text): array
    {
        return ['ok' => true, 'ref' => null, 'error' => null];
    }
}

/** Kavenegar REST: POST https://api.kavenegar.com/v1/{API-KEY}/sms/send.json (receptor, sender, message). */
final class KavenegarSmsDriver implements SmsDriver
{
    public function __construct(private string $apiKey, private string $sender)
    {
    }

    public function name(): string
    {
        return 'kavenegar';
    }

    public function send(string $mobile, string $text): array
    {
        $url = 'https://api.kavenegar.com/v1/' . rawurlencode($this->apiKey) . '/sms/send.json';
        $body = http_build_query(array_filter(['receptor' => $mobile, 'sender' => $this->sender, 'message' => $text], 'strlen'));
        [$code, $res] = SmsHttp::post($url, ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'], $body);
        $j = json_decode($res, true);
        $status = (int)($j['return']['status'] ?? $code);
        if ($status === 200 && isset($j['entries'][0])) {
            return ['ok' => true, 'ref' => isset($j['entries'][0]['messageid']) ? (string)$j['entries'][0]['messageid'] : null, 'error' => null];
        }
        return ['ok' => false, 'ref' => null, 'error' => 'کاوه‌نگار ' . $status . ': ' . mb_substr((string)($j['return']['message'] ?? 'پاسخ نامعتبر'), 0, 150)];
    }
}

/** IPPanel / FarazSMS Edge API: POST https://edge.ippanel.com/v1/api/send, header Authorization: {token}. */
final class IppanelSmsDriver implements SmsDriver
{
    public function __construct(private string $apiKey, private string $sender)
    {
    }

    public function name(): string
    {
        return 'ippanel';
    }

    public function send(string $mobile, string $text): array
    {
        $payload = [
            'sending_type' => 'webservice',
            'from_number' => Sms::e164($this->sender),
            'message' => $text,
            'params' => ['recipients' => [Sms::e164($mobile)]],
        ];
        [$code, $res] = SmsHttp::post('https://edge.ippanel.com/v1/api/send',
            ['Authorization: ' . $this->apiKey, 'Content-Type: application/json', 'Accept: application/json'],
            (string)json_encode($payload, JSON_UNESCAPED_UNICODE));
        $j = json_decode($res, true);
        $metaOk = isset($j['meta']['status']) ? (bool)$j['meta']['status'] : ($code >= 200 && $code < 300);
        if ($code >= 200 && $code < 300 && $metaOk) {
            $ids = $j['data']['message_outbox_ids'] ?? null;
            $ref = is_array($ids) && $ids ? (string)$ids[0] : (isset($j['data']['bulk_id']) ? (string)$j['data']['bulk_id'] : null);
            return ['ok' => true, 'ref' => $ref, 'error' => null];
        }
        return ['ok' => false, 'ref' => null, 'error' => 'IPPanel ' . $code . ': ' . mb_substr((string)($j['meta']['message'] ?? 'پاسخ نامعتبر'), 0, 150)];
    }
}

/** MeliPayamak console REST: POST https://console.melipayamak.com/api/send/simple/{token} {from,to,text}. */
final class MelipayamakSmsDriver implements SmsDriver
{
    public function __construct(private string $apiKey, private string $sender)
    {
    }

    public function name(): string
    {
        return 'melipayamak';
    }

    public function send(string $mobile, string $text): array
    {
        $url = 'https://console.melipayamak.com/api/send/simple/' . rawurlencode($this->apiKey);
        [$code, $res] = SmsHttp::post($url, ['Content-Type: application/json', 'Accept: application/json'],
            (string)json_encode(['from' => $this->sender, 'to' => $mobile, 'text' => $text], JSON_UNESCAPED_UNICODE));
        $j = json_decode($res, true);
        $rec = isset($j['recId']) ? (string)$j['recId'] : '';
        if ($code >= 200 && $code < 300 && ctype_digit($rec) && (int)$rec > 11) {
            return ['ok' => true, 'ref' => $rec, 'error' => null];
        }
        return ['ok' => false, 'ref' => null, 'error' => 'ملی‌پیامک ' . $code . ': ' . mb_substr((string)($j['status'] ?? 'پاسخ نامعتبر'), 0, 150)];
    }
}

final class Sms
{
    public const DRIVERS = ['log' => 'فقط ثبت در گزارش (آزمایشی، بدون ارسال)', 'kavenegar' => 'کاوه‌نگار', 'ippanel' => 'آی‌پی‌پنل / فراز اس‌ام‌اس', 'melipayamak' => 'ملی‌پیامک'];

    /** kind => [label, default template, variables] */
    public const TEMPLATES = [
        'debt' => ['یادآوری بدهی', "{name} عزیز، مانده بدهی شما در {club} {balance} است ({overdue} از سررسید گذشته). لطفاً برای تسویه اقدام کنید.", '{name} {first_name} {club} {balance} {overdue}'],
        'enroll' => ['تأیید ثبت‌نام', "{name} عزیز، ثبت‌نام شما در کلاس {class} از تاریخ {date} انجام شد. {club}", '{name} {first_name} {club} {class} {date}'],
        'payment' => ['رسید پرداخت', "{name} عزیز، مبلغ {amount} با رسید شماره {receipt} در تاریخ {date} دریافت شد. مانده: {balance}. {club}", '{name} {first_name} {club} {amount} {receipt} {date} {balance}'],
        'cancel' => ['لغو جلسه کلاس', "{name} عزیز، جلسه کلاس {class} در تاریخ {date} برگزار نمی‌شود. {reason} {club}", '{name} {first_name} {club} {class} {date} {reason}'],
        'invite' => ['دعوت به پنل ورزشکار', "{name} عزیز، کد فعال‌سازی پنل ورزشکار {club}: {code} (تا {date} معتبر). ورود: {link}", '{name} {club} {code} {date} {link}'],
    ];

    public static function forcedLog(): bool
    {
        $v = getenv('GYM_SMS_FORCE_LOG');
        return $v !== false && $v !== '' && $v !== '0';
    }

    public static function driverName(): string
    {
        if (self::forcedLog()) {
            return 'log';
        }
        $d = (string)setting('sms_driver', 'log');
        return array_key_exists($d, self::DRIVERS) ? $d : 'log';
    }

    public static function driver(): SmsDriver
    {
        $name = self::driverName();
        if ($name === 'log') {
            return new LogSmsDriver();
        }
        $key = Crypto::decrypt((string)setting('sms_api_key', '')) ?? '';
        $sender = (string)setting('sms_sender', '');
        if ($key === '') {
            throw new RuntimeException('کلید API سرویس پیامک تنظیم نشده است.');
        }
        switch ($name) {
            case 'kavenegar':
                return new KavenegarSmsDriver($key, $sender);
            case 'ippanel':
                return new IppanelSmsDriver($key, $sender);
            default:
                return new MelipayamakSmsDriver($key, $sender);
        }
    }

    public static function template(string $kind): string
    {
        $t = (string)setting('sms_tpl_' . $kind, '');
        return $t !== '' ? $t : (self::TEMPLATES[$kind][1] ?? '');
    }

    public static function enabled(string $trigger): bool
    {
        return setting('sms_on_' . $trigger, '0') === '1';
    }

    /** Fill {variables}; numbers in values are shown with Persian digits. */
    public static function render(string $template, array $vars): string
    {
        $map = ['{club}' => APP_NAME];
        foreach ($vars as $k => $v) {
            $map['{' . $k . '}'] = fa((string)$v);
        }
        $out = strtr($template, $map);
        $out = preg_replace('/\{[a-z_]+\}/', '', $out);
        return trim(preg_replace('/[ \t]{2,}/u', ' ', $out));
    }

    public static function normalizeMobile(?string $m): ?string
    {
        $m = preg_replace('/\D/', '', to_latin_digits((string)$m));
        if (strpos($m, '0098') === 0) {
            $m = '0' . substr($m, 4);
        } elseif (strpos($m, '98') === 0 && strlen($m) === 12) {
            $m = '0' . substr($m, 2);
        } elseif (strlen($m) === 10 && $m[0] === '9') {
            $m = '0' . $m;
        }
        return valid_mobile($m) ? $m : null;
    }

    /** 09121234567 -> +989121234567; non-mobile line numbers get +98 with the leading 0 dropped. */
    public static function e164(string $n): string
    {
        $n = preg_replace('/\D/', '', $n);
        if ($n === '') {
            return '';
        }
        if (strpos($n, '98') === 0 && strlen($n) >= 11) {
            return '+' . $n;
        }
        return '+98' . ltrim($n, '0');
    }

    /**
     * Send (or log) one message. Never throws. Returns the sms_log status: sent | failed | logged.
     */
    public static function send(?int $athleteId, ?string $mobile, string $kind, string $text): string
    {
        $to = self::normalizeMobile($mobile);
        $driverName = self::driverName();
        $status = 'failed';
        $ref = null;
        $error = null;
        if ($to === null) {
            $error = 'شماره موبایل معتبر نیست.';
        } elseif ($text === '') {
            $error = 'متن پیام خالی است.';
        } else {
            try {
                $driver = self::driver();
                $driverName = $driver->name();
                $r = $driver->send($to, $text);
                $status = $r['ok'] ? ($driverName === 'log' ? 'logged' : 'sent') : 'failed';
                $ref = $r['ref'];
                $error = $r['error'];
            } catch (Throwable $e) {
                $error = mb_substr($e->getMessage(), 0, 250);
            }
        }
        try {
            DB::insert('sms_log', [
                'athlete_id' => $athleteId ?: null, 'mobile' => $to ?? mb_substr((string)$mobile, 0, 15), 'kind' => mb_substr($kind, 0, 20),
                'body' => $text, 'driver' => $driverName, 'status' => $status, 'provider_ref' => $ref ? mb_substr($ref, 0, 64) : null,
                'error' => $error ? mb_substr($error, 0, 255) : null, 'created_by' => (class_exists('Auth', false) && Auth::id()) ? Auth::id() : null,
                'created_at' => now_sql(),
            ]);
        } catch (Throwable $e) {
            error_log('sms log failed: ' . $e->getMessage());
        }
        return $status;
    }

    /** Build and send one templated message to an athlete. */
    public static function toAthlete(int $athleteId, string $kind, array $vars = []): string
    {
        $a = DB::one('SELECT id, first_name, last_name, mobile FROM {athletes} WHERE id = ?', [$athleteId]);
        if (!$a) {
            return 'failed';
        }
        $vars += ['name' => $a['first_name'] . ' ' . $a['last_name'], 'first_name' => $a['first_name']];
        return self::send((int)$a['id'], $a['mobile'], $kind, self::render(self::template($kind), $vars));
    }

    /** Debt reminder for one athlete, with the live balance and overdue amount. */
    public static function debtReminder(int $athleteId): string
    {
        $st = Ledger::statement($athleteId);
        if ($st['balance'] <= 0) {
            return 'skipped';
        }
        return self::toAthlete($athleteId, 'debt', ['balance' => money($st['balance']), 'overdue' => money($st['overdue'])]);
    }

    /** Was a message of this kind sent/logged to the athlete within the last $days days? */
    public static function recentlySent(int $athleteId, string $kind, int $days): bool
    {
        return (int)DB::value(
            "SELECT COUNT(*) FROM {sms_log} WHERE athlete_id = ? AND kind = ? AND status IN ('sent','logged') AND created_at >= ?",
            [$athleteId, $kind, date('Y-m-d H:i:s', time() - max(1, $days) * 86400)]
        ) > 0;
    }

    /**
     * Automatic daily debt reminders (first admin request of the day, when switched on).
     * Throttled per athlete (sms_debt_interval_days), capped per run, stops after repeated failures.
     * @return array{sent:int, skipped:int, failed:int}
     */
    public static function autoDebtReminders(int $cap = 30): array
    {
        $out = ['sent' => 0, 'skipped' => 0, 'failed' => 0];
        $lock = 'gym_sms_auto_' . DB::prefix();
        if ((int)DB::value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            return $out;
        }
        try {
            if (setting('sms_auto_debt_on') === today_sql()) {
                return $out;
            }
            set_setting('sms_auto_debt_on', today_sql());
            $interval = max(1, (int)setting('sms_debt_interval_days', '7'));
            $fails = 0;
            foreach (Ledger::debtors(500) as $d) {
                if ($out['sent'] >= $cap || $fails >= 3) {
                    break;
                }
                if ($d['overdue'] <= 0 || !self::normalizeMobile($d['mobile']) || self::recentlySent((int)$d['id'], 'debt', $interval)) {
                    $out['skipped']++;
                    continue;
                }
                $r = self::debtReminder((int)$d['id']);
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
