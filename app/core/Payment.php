<?php
declare(strict_types=1);

/**
 * Online payments (v4, ADR-015).
 *
 * Money path: the athlete chooses "whole balance" or some open charges in the portal -> the SERVER
 * computes the amount from the ledger (nothing from the browser is trusted) -> a row in
 * {gateway_transactions} (status new) -> gateway "request" -> redirect to the gateway's StartPay
 * page (status pending) -> the gateway sends the athlete back to our callback URL, which carries
 * the row id and a random token -> we check the token and that the returned authority equals the
 * stored one -> claim the row (pending -> verifying, one UPDATE, so two callbacks can't both
 * verify) -> gateway "verify" with the amount WE stored -> on success, in one DB transaction:
 * insert the payment (method online, reference = gateway ref id), link it to the row (UNIQUE),
 * reallocate FIFO like a manual payment. Replays of the callback find the row already paid and
 * only show the result. Iranian gateways have no webhooks, so the callback + an admin "re-check"
 * (verify again; ZarinPal answers 101 / Zibal 201 for "already verified") is the reconciliation.
 */
interface PaymentGateway
{
    public function name(): string;

    /** @return array{ok:bool, authority:?string, code:?int, error:?string} */
    public function request(int $amountRial, string $callbackUrl, string $description, array $meta): array;

    public function startUrl(string $authority): string;

    /** Authority + "did the user finish" from the callback query string. @return array{authority:string, ok:bool} */
    public function callback(array $query): array;

    /**
     * @return array{ok:bool, already:bool, ref:?string, card:?string, code:?int, error:?string, amount:?int}
     *         amount: what the gateway says was paid, in Rial, when it reports it (Zibal) — checked by the caller.
     */
    public function verify(string $authority, int $amountRial): array;
}

/** ZarinPal REST v4: payment.zarinpal.com (sandbox.zarinpal.com in sandbox mode). Amounts in Rial (IRR). */
final class ZarinpalGateway implements PaymentGateway
{
    public function __construct(private string $merchant, private bool $sandbox)
    {
    }

    public function name(): string
    {
        return 'zarinpal';
    }

    private function host(): string
    {
        return $this->sandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
    }

    public function request(int $amountRial, string $callbackUrl, string $description, array $meta): array
    {
        [$http, $j] = Http::postJson($this->host() . '/pg/v4/payment/request.json', [
            'merchant_id' => $this->merchant, 'amount' => $amountRial, 'currency' => 'IRR',
            'callback_url' => $callbackUrl, 'description' => $description,
            'metadata' => array_filter(['mobile' => $meta['mobile'] ?? null, 'order_id' => $meta['order_id'] ?? null]),
        ]);
        $code = isset($j['data']['code']) ? (int)$j['data']['code'] : (isset($j['errors']['code']) ? (int)$j['errors']['code'] : null);
        $auth = (string)($j['data']['authority'] ?? '');
        if ($code === 100 && preg_match('/^[A-Za-z0-9]{10,64}$/', $auth)) {
            return ['ok' => true, 'authority' => $auth, 'code' => 100, 'error' => null];
        }
        $msg = (string)($j['errors']['message'] ?? ($j['data']['message'] ?? 'پاسخ نامعتبر'));
        return ['ok' => false, 'authority' => null, 'code' => $code, 'error' => 'زرین‌پال ' . ($code ?? $http) . ': ' . mb_substr($msg, 0, 150)];
    }

    public function startUrl(string $authority): string
    {
        return Http::target($this->host() . '/pg/StartPay/' . rawurlencode($authority));
    }

    public function callback(array $query): array
    {
        return ['authority' => is_string($query['Authority'] ?? null) ? (string)$query['Authority'] : '',
            'ok' => ($query['Status'] ?? '') === 'OK'];
    }

    public function verify(string $authority, int $amountRial): array
    {
        [$http, $j] = Http::postJson($this->host() . '/pg/v4/payment/verify.json',
            ['merchant_id' => $this->merchant, 'amount' => $amountRial, 'authority' => $authority]);
        $code = isset($j['data']['code']) ? (int)$j['data']['code'] : (isset($j['errors']['code']) ? (int)$j['errors']['code'] : null);
        if ($code === 100 || $code === 101) {
            $ref = isset($j['data']['ref_id']) ? (string)$j['data']['ref_id'] : '';
            if ($ref === '' || !preg_match('/^\d{1,20}$/', $ref)) {
                return ['ok' => false, 'already' => false, 'ref' => null, 'card' => null, 'code' => $code, 'error' => 'شماره پیگیری در پاسخ نیست', 'amount' => null];
            }
            return ['ok' => true, 'already' => $code === 101, 'ref' => $ref, 'card' => isset($j['data']['card_pan']) ? mb_substr((string)$j['data']['card_pan'], 0, 32) : null,
                'code' => $code, 'error' => null, 'amount' => null];
        }
        $msg = (string)($j['errors']['message'] ?? ($j['data']['message'] ?? 'پاسخ نامعتبر'));
        return ['ok' => false, 'already' => false, 'ref' => null, 'card' => null, 'code' => $code, 'error' => 'زرین‌پال ' . ($code ?? $http) . ': ' . mb_substr($msg, 0, 150), 'amount' => null];
    }
}

/** Zibal: gateway.zibal.ir (sandbox = the test merchant "zibal"). Amounts in Rial. */
final class ZibalGateway implements PaymentGateway
{
    public function __construct(private string $merchant, private bool $sandbox)
    {
    }

    public function name(): string
    {
        return 'zibal';
    }

    private function merchant(): string
    {
        return $this->sandbox ? 'zibal' : $this->merchant;
    }

    public function request(int $amountRial, string $callbackUrl, string $description, array $meta): array
    {
        [$http, $j] = Http::postJson('https://gateway.zibal.ir/v1/request', array_filter([
            'merchant' => $this->merchant(), 'amount' => $amountRial, 'callbackUrl' => $callbackUrl,
            'description' => $description, 'orderId' => $meta['order_id'] ?? null, 'mobile' => $meta['mobile'] ?? null,
        ], static fn($v) => $v !== null));
        $code = isset($j['result']) ? (int)$j['result'] : null;
        $track = isset($j['trackId']) ? (string)$j['trackId'] : '';
        if ($code === 100 && preg_match('/^\d{1,20}$/', $track)) {
            return ['ok' => true, 'authority' => $track, 'code' => 100, 'error' => null];
        }
        return ['ok' => false, 'authority' => null, 'code' => $code, 'error' => 'زیبال ' . ($code ?? $http) . ': ' . mb_substr((string)($j['message'] ?? 'پاسخ نامعتبر'), 0, 150)];
    }

    public function startUrl(string $authority): string
    {
        return Http::target('https://gateway.zibal.ir/start/' . rawurlencode($authority));
    }

    public function callback(array $query): array
    {
        return ['authority' => is_scalar($query['trackId'] ?? null) ? (string)$query['trackId'] : '',
            'ok' => (string)($query['success'] ?? '') === '1'];
    }

    public function verify(string $authority, int $amountRial): array
    {
        [$http, $j] = Http::postJson('https://gateway.zibal.ir/v1/verify', ['merchant' => $this->merchant(), 'trackId' => $authority]);
        $code = isset($j['result']) ? (int)$j['result'] : null;
        if ($code === 100 || $code === 201) {
            $ref = isset($j['refNumber']) ? (string)$j['refNumber'] : '';
            if ($ref === '' || !preg_match('/^[0-9A-Za-z]{1,30}$/', $ref)) {
                $ref = $authority; // Zibal omits refNumber on "already verified"; the trackId identifies it
            }
            return ['ok' => true, 'already' => $code === 201, 'ref' => $ref, 'card' => isset($j['cardNumber']) ? mb_substr((string)$j['cardNumber'], 0, 32) : null,
                'code' => $code, 'error' => null, 'amount' => isset($j['amount']) ? (int)$j['amount'] : null];
        }
        return ['ok' => false, 'already' => false, 'ref' => null, 'card' => null, 'code' => $code,
            'error' => 'زیبال ' . ($code ?? $http) . ': ' . mb_substr((string)($j['message'] ?? 'پاسخ نامعتبر'), 0, 150), 'amount' => null];
    }
}

final class Payment
{
    public const GATEWAYS = ['none' => 'غیرفعال', 'zarinpal' => 'زرین‌پال', 'zibal' => 'زیبال'];
    public const STATUSES = ['new' => 'ایجاد شده', 'pending' => 'در انتظار پرداخت', 'verifying' => 'در حال تأیید', 'paid' => 'موفق', 'failed' => 'ناموفق', 'cancelled' => 'لغو شده'];
    public const MIN_AMOUNT = 1000;        // Toman (10,000 Rial): below the gateways' minimum
    public const MAX_PER_HOUR = 10;        // new transactions per athlete per hour

    public static function gatewayName(): string
    {
        $g = (string)setting('pay_gateway', 'none');
        return array_key_exists($g, self::GATEWAYS) ? $g : 'none';
    }

    public static function sandbox(): bool
    {
        return setting('pay_sandbox', '1') === '1';
    }

    /** Is online payment usable right now (gateway chosen and a merchant id stored, or sandbox)? */
    public static function enabled(): bool
    {
        $g = self::gatewayName();
        if ($g === 'none') {
            return false;
        }
        return self::sandbox() || (Crypto::decrypt((string)setting('pay_merchant', '')) ?? '') !== '';
    }

    public static function gateway(?string $name = null, ?bool $sandbox = null): PaymentGateway
    {
        $name = $name ?? self::gatewayName();
        $sandbox = $sandbox ?? self::sandbox();
        $merchant = Crypto::decrypt((string)setting('pay_merchant', '')) ?? '';
        if ($merchant === '' && $sandbox) {
            $merchant = '00000000-0000-4000-8000-000000000000'; // any UUID works in ZarinPal's sandbox
        }
        if ($merchant === '') {
            throw new RuntimeException('شناسه پذیرنده (مرچنت) درگاه تنظیم نشده است.');
        }
        switch ($name) {
            case 'zarinpal':
                return new ZarinpalGateway($merchant, $sandbox);
            case 'zibal':
                return new ZibalGateway($merchant, $sandbox);
        }
        throw new RuntimeException('درگاه پرداخت انتخاب نشده است.');
    }

    /**
     * Open charges of the athlete in FIFO order (the order payments are allocated in), with the
     * remaining amount of each. @return array<int, array{id:int,title:string,due_date:string,remaining:int,state:string}>
     */
    public static function openCharges(int $athleteId): array
    {
        $st = Ledger::statement($athleteId);
        $rows = array_values(array_filter($st['charges'], static fn($c) => $c['state'] !== 'void' && $c['remaining'] > 0));
        usort($rows, static fn($a, $b) => [$a['due_date'], (int)$a['id']] <=> [$b['due_date'], (int)$b['id']]);
        return $rows;
    }

    /**
     * Server-side amount. Because payments settle the OLDEST debt first (FIFO, ADR-008), choosing a
     * later charge also includes every earlier open one; the athlete sees this before paying.
     * Credit (prepayment) already on the account is taken into account via the balance cap.
     * @param int[] $chargeIds empty = whole balance
     * @return array{amount:int, charges:array, ids:int[]}
     */
    public static function quote(int $athleteId, array $chargeIds): array
    {
        $open = self::openCharges($athleteId);
        $balance = Ledger::balances([$athleteId])[$athleteId] ?? 0;
        return self::pick($open, (int)$balance, $chargeIds);
    }

    /**
     * Pure part of quote() (unit-tested): $open must already be in FIFO order.
     * @param array<int, array{id:int|string, remaining:int|string}> $open
     * @return array{amount:int, charges:array, ids:int[]}
     */
    public static function pick(array $open, int $balance, array $chargeIds): array
    {
        $open = array_values($open);
        $chargeIds = array_values(array_unique(array_filter(array_map('intval', $chargeIds))));
        if (!$chargeIds) {
            $picked = $open;
        } else {
            $last = -1;
            foreach ($open as $i => $c) {
                if (in_array((int)$c['id'], $chargeIds, true)) {
                    $last = $i;
                }
            }
            $picked = $last >= 0 ? array_slice($open, 0, $last + 1) : [];
        }
        $sum = array_sum(array_map(static fn($c) => (int)$c['remaining'], $picked));
        $amount = max(0, min($sum, $balance));
        return ['amount' => $amount, 'charges' => $picked, 'ids' => array_map(static fn($c) => (int)$c['id'], $picked)];
    }

    public static function recentCount(int $athleteId): int
    {
        return (int)DB::value('SELECT COUNT(*) FROM {gateway_transactions} WHERE athlete_id = ? AND created_at >= ?',
            [$athleteId, date('Y-m-d H:i:s', time() - 3600)]);
    }

    /**
     * Start a payment. @return array{ok:bool, url:?string, error:?string, id:?int}
     */
    public static function start(int $athleteId, array $chargeIds): array
    {
        if (!self::enabled()) {
            return ['ok' => false, 'url' => null, 'error' => 'پرداخت آنلاین فعال نیست.', 'id' => null];
        }
        if (self::recentCount($athleteId) >= self::MAX_PER_HOUR) {
            return ['ok' => false, 'url' => null, 'error' => 'تعداد تلاش‌های پرداخت زیاد است؛ کمی بعد دوباره امتحان کنید.', 'id' => null];
        }
        $q = self::quote($athleteId, $chargeIds);
        if ($q['amount'] < self::MIN_AMOUNT) {
            return ['ok' => false, 'url' => null, 'error' => 'مبلغ قابل پرداخت کمتر از حداقل مجاز درگاه است.', 'id' => null];
        }
        if ($q['amount'] > Ledger::MAX_AMOUNT) {
            return ['ok' => false, 'url' => null, 'error' => 'مبلغ بیش از حد مجاز است.', 'id' => null];
        }
        $gw = self::gateway();
        $token = bin2hex(random_bytes(16));
        $id = DB::insert('gateway_transactions', [
            'athlete_id' => $athleteId, 'gateway' => $gw->name(), 'sandbox' => self::sandbox() ? 1 : 0, 'amount' => $q['amount'],
            'scope' => $chargeIds ? json_encode($q['ids']) : null, 'token' => $token, 'status' => 'new',
            'ip' => client_ip(), 'created_at' => now_sql(),
        ]);
        $a = DB::one('SELECT first_name, last_name, mobile FROM {athletes} WHERE id = ?', [$athleteId]);
        $callback = public_url('pay/callback', ['t' => $id, 'k' => $token]);
        try {
            $r = $gw->request($q['amount'] * 10, $callback, 'شهریه ' . APP_NAME . ' - ' . ($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? ''),
                ['mobile' => Sms::normalizeMobile($a['mobile'] ?? null), 'order_id' => 'GYM' . $id]);
        } catch (Throwable $e) {
            $r = ['ok' => false, 'authority' => null, 'code' => null, 'error' => mb_substr($e->getMessage(), 0, 200)];
        }
        if (!$r['ok']) {
            DB::run("UPDATE {gateway_transactions} SET status = 'failed', gateway_code = ?, error = ?, updated_at = ? WHERE id = ?",
                [$r['code'], mb_substr((string)$r['error'], 0, 255), now_sql(), $id]);
            return ['ok' => false, 'url' => null, 'error' => 'اتصال به درگاه ناموفق بود. کمی بعد دوباره امتحان کنید.', 'id' => $id];
        }
        DB::run("UPDATE {gateway_transactions} SET status = 'pending', authority = ?, updated_at = ? WHERE id = ?", [$r['authority'], now_sql(), $id]);
        Activity::log('pay.start', 'شروع پرداخت آنلاین ' . money($q['amount']), 'pay/transactions', $id);
        return ['ok' => true, 'url' => $gw->startUrl((string)$r['authority']), 'error' => null, 'id' => $id];
    }

    /**
     * Handle the gateway callback. Never trusts the query string beyond the authority, which must
     * match the stored one. @return array{status:string, tx:?array, message:string}
     */
    public static function callback(int $txId, string $token, array $query): array
    {
        $tx = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ?', [$txId]);
        if (!$tx || $token === '' || !hash_equals((string)$tx['token'], $token)) {
            return ['status' => 'invalid', 'tx' => null, 'message' => 'تراکنش پیدا نشد.'];
        }
        if (in_array($tx['status'], ['paid', 'failed', 'cancelled'], true)) {
            return ['status' => $tx['status'], 'tx' => $tx, 'message' => self::resultMessage($tx['status'])];
        }
        $gw = self::gateway((string)$tx['gateway'], (bool)$tx['sandbox']);
        $cb = $gw->callback($query);
        if ($cb['authority'] === '' || (string)$tx['authority'] === '' || !hash_equals((string)$tx['authority'], $cb['authority'])) {
            Activity::log('pay.tamper', 'بازگشت از درگاه با شناسه نامعتبر برای تراکنش ' . fa((string)$txId), 'pay/transactions', $txId);
            return ['status' => 'invalid', 'tx' => $tx, 'message' => 'اطلاعات بازگشتی از درگاه با این تراکنش مطابقت ندارد.'];
        }
        if (!$cb['ok']) {
            DB::run("UPDATE {gateway_transactions} SET status = 'cancelled', updated_at = ? WHERE id = ? AND status = 'pending'", [now_sql(), $txId]);
            $tx = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ?', [$txId]);
            return ['status' => (string)$tx['status'], 'tx' => $tx, 'message' => self::resultMessage((string)$tx['status'])];
        }
        return self::verify($txId);
    }

    /**
     * Verify once: claims the row (pending -> verifying), asks the gateway, records the payment.
     * Also used by the admin "re-check" (from failed/verifying too). @return array{status:string, tx:?array, message:string}
     */
    public static function verify(int $txId, bool $recheck = false): array
    {
        $from = $recheck ? "status IN ('pending','verifying','failed','cancelled') AND authority IS NOT NULL" : "status = 'pending'";
        $claimed = DB::run("UPDATE {gateway_transactions} SET status = 'verifying', updated_at = ? WHERE id = ? AND $from", [now_sql(), $txId])->rowCount();
        $tx = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ?', [$txId]);
        if (!$tx) {
            return ['status' => 'invalid', 'tx' => null, 'message' => 'تراکنش پیدا نشد.'];
        }
        if ($claimed !== 1) {
            return ['status' => (string)$tx['status'], 'tx' => $tx, 'message' => self::resultMessage((string)$tx['status'])];
        }
        try {
            $r = self::gateway((string)$tx['gateway'], (bool)$tx['sandbox'])->verify((string)$tx['authority'], (int)$tx['amount'] * 10);
        } catch (Throwable $e) {
            // Network trouble: back to pending so a later callback/re-check can finish it.
            DB::run("UPDATE {gateway_transactions} SET status = 'pending', error = ?, updated_at = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 255), now_sql(), $txId]);
            $tx['status'] = 'pending';
            return ['status' => 'pending', 'tx' => $tx, 'message' => 'تأیید پرداخت با درگاه انجام نشد. اگر مبلغ از حساب شما کم شده، باشگاه آن را بررسی و ثبت می‌کند.'];
        }
        if ($r['ok'] && $r['amount'] !== null && $r['amount'] !== (int)$tx['amount'] * 10) {
            $r = ['ok' => false, 'code' => $r['code'], 'error' => 'مبلغ تأییدشده درگاه (' . $r['amount'] . ' ریال) با مبلغ تراکنش برابر نیست', 'ref' => $r['ref'], 'card' => $r['card']];
            Activity::log('pay.mismatch', 'مغایرت مبلغ در تأیید تراکنش ' . fa((string)$txId), 'pay/transactions', $txId);
        }
        if (!$r['ok']) {
            DB::run("UPDATE {gateway_transactions} SET status = 'failed', gateway_code = ?, error = ?, updated_at = ? WHERE id = ? AND status = 'verifying'",
                [$r['code'], mb_substr((string)$r['error'], 0, 255), now_sql(), $txId]);
            $tx = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ?', [$txId]);
            return ['status' => 'failed', 'tx' => $tx, 'message' => self::resultMessage('failed')];
        }
        $paymentId = DB::transaction(static function () use ($txId, $r) {
            $row = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ? FOR UPDATE', [$txId]);
            if (!$row || $row['status'] !== 'verifying' || $row['payment_id']) {
                return (int)($row['payment_id'] ?? 0);
            }
            $pid = DB::insert('payments', [
                'athlete_id' => (int)$row['athlete_id'], 'amount' => (int)$row['amount'], 'method' => 'online',
                'reference' => mb_substr((string)$r['ref'], 0, 80), 'paid_on' => today_sql(),
                'note' => 'پرداخت آنلاین ' . (self::GATEWAYS[$row['gateway']] ?? $row['gateway']) . ((int)$row['sandbox'] ? ' (آزمایشی)' : '') . ' · تراکنش ' . $row['id'],
                'status' => 'ok', 'recorded_by' => null, 'created_at' => now_sql(),
            ]);
            DB::run("UPDATE {gateway_transactions} SET status = 'paid', payment_id = ?, ref_id = ?, card_pan = ?, gateway_code = ?, error = NULL, verified_at = ?, updated_at = ? WHERE id = ?",
                [$pid, mb_substr((string)$r['ref'], 0, 64), $r['card'], $r['code'], now_sql(), now_sql(), $txId]);
            Ledger::reallocate((int)$row['athlete_id']);
            return $pid;
        });
        $tx = DB::one('SELECT * FROM {gateway_transactions} WHERE id = ?', [$txId]);
        if ($paymentId && $tx['status'] === 'paid') {
            self::afterPaid($tx);
        }
        return ['status' => (string)$tx['status'], 'tx' => $tx, 'message' => self::resultMessage((string)$tx['status'])];
    }

    /** Side effects of a successful payment: audit, notification to admins, optional SMS receipt. Never throws. */
    private static function afterPaid(array $tx): void
    {
        try {
            $a = DB::one('SELECT first_name, last_name FROM {athletes} WHERE id = ?', [(int)$tx['athlete_id']]);
            $who = ($a['first_name'] ?? '') . ' ' . ($a['last_name'] ?? '');
            Activity::log('payment.online', 'پرداخت آنلاین ' . money((int)$tx['amount']) . ' از ' . $who, 'finance/receipt', (int)$tx['payment_id']);
            Notify::toAdmins('payment', 'پرداخت آنلاین: ' . money((int)$tx['amount']), $who . ' · پیگیری ' . fa((string)$tx['ref_id']),
                'finance/receipt', ['id' => (int)$tx['payment_id']], 'pay:' . $tx['id']);
            if (Sms::enabled('payment')) {
                $bal = Ledger::balances([(int)$tx['athlete_id']])[(int)$tx['athlete_id']] ?? 0;
                Sms::toAthlete((int)$tx['athlete_id'], 'payment', ['amount' => money((int)$tx['amount']), 'receipt' => (string)$tx['payment_id'],
                    'date' => Jdate::fromSql(today_sql()), 'balance' => $bal > 0 ? money($bal) : 'تسویه']);
            }
        } catch (Throwable $e) {
            error_log('after online payment: ' . $e->getMessage());
        }
    }

    public static function resultMessage(string $status): string
    {
        switch ($status) {
            case 'paid':
                return 'پرداخت با موفقیت انجام و در حساب شما ثبت شد.';
            case 'cancelled':
                return 'پرداخت انجام نشد یا لغو شد. مبلغی از حساب شما کم نشده است؛ اگر کم شده باشد، طی ۷۲ ساعت به حساب‌تان برمی‌گردد.';
            case 'failed':
                return 'پرداخت تأیید نشد. اگر مبلغی از حساب شما کم شده، حداکثر تا ۷۲ ساعت بعد برگشت داده می‌شود.';
            case 'verifying':
                return 'پرداخت در حال تأیید است؛ چند لحظه بعد صفحه شهریه را ببینید.';
            default:
                return 'پرداخت هنوز تکمیل نشده است.';
        }
    }
}
