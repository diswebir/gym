<?php
declare(strict_types=1);

/** Club settings: finance display, billing start, receipt header, public address (v4), online payment (v4). */
final class SettingsController
{
    private function data(array $s, array $errors, array $payErrors = []): array
    {
        return [
            'title' => t('nav.settings'), 'nav' => 'settings', 'errors' => $errors, 'payErrors' => $payErrors, 's' => $s,
            'detected' => detected_base_url(),
            'pay' => [
                'gateway' => Payment::gatewayName(), 'sandbox' => Payment::sandbox(),
                'hasMerchant' => (string)setting('pay_merchant', '') !== '', 'enabled' => Payment::enabled(),
                'callback' => public_url('pay/callback'),
            ],
            'version' => ['app' => APP_VERSION, 'schema' => Migrator::current()],
        ];
    }

    public function index(): void
    {
        view('settings/index', $this->data([
            'currency' => currency_unit(),
            'billing_j' => Jdate::fromSql(Ledger::billingStart()),
            'club_phone' => (string)setting('club_phone', ''),
            'club_address' => (string)setting('club_address', ''),
            'receipt_note' => (string)setting('receipt_note', ''),
            'public_base_url' => (string)setting('public_base_url', ''),
        ], $_SESSION['_pay_errors'] ?? []));
        unset($_SESSION['_pay_errors']);
    }

    public function save(): void
    {
        require_post();
        $s = [
            'currency' => post_str('currency', 10) === 'rial' ? 'rial' : 'toman',
            'billing_j' => post_num('billing_j'),
            'club_phone' => post_num('club_phone'),
            'club_address' => post_str('club_address', 250),
            'receipt_note' => post_str('receipt_note', 300),
            'public_base_url' => post_str('public_base_url', 200),
        ];
        $errors = [];
        $billing = Jdate::toSql($s['billing_j']);
        if ($billing === null) {
            $errors['billing_j'] = t('v.date');
        }
        if ($s['club_phone'] !== '' && !valid_phone($s['club_phone']) && !valid_mobile($s['club_phone'])) {
            $errors['club_phone'] = t('v.phone');
        }
        $base = normalize_base_url($s['public_base_url']);
        if ($base === null) {
            $errors['public_base_url'] = 'نشانی باید مثل https://club.ir/ یا https://site.ir/gym/ باشد (بدون ? و #).';
        }
        if ($errors) {
            flash('error', t('v.form'));
            view('settings/index', $this->data($s, $errors));
            return;
        }
        set_setting('currency', $s['currency']);
        set_setting('billing_start', (string)$billing);
        set_setting('club_phone', $s['club_phone']);
        set_setting('club_address', $s['club_address']);
        set_setting('receipt_note', $s['receipt_note']);
        set_setting('public_base_url', (string)$base);
        Activity::log('settings.save', 'تنظیمات باشگاه ذخیره شد', 'settings');
        flash('success', t('flash.saved'));
        redirect('settings');
    }

    /** Online payment gateway settings. The merchant id is write-only (encrypted, never rendered). */
    public function payment(): void
    {
        require_post();
        $gateway = post_str('gateway', 20);
        $sandbox = isset($_POST['sandbox']);
        $merchant = is_string($_POST['merchant'] ?? null) ? trim(to_latin_digits($_POST['merchant'])) : '';
        $errors = [];
        if (!array_key_exists($gateway, Payment::GATEWAYS)) {
            $errors['gateway'] = t('v.choice');
        }
        if ($merchant !== '') {
            $okFormat = $gateway === 'zarinpal'
                ? preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $merchant)
                : preg_match('/^[A-Za-z0-9\-]{3,64}$/', $merchant);
            if (!$okFormat) {
                $errors['merchant'] = $gateway === 'zarinpal' ? 'مرچنت زرین‌پال یک کد ۳۶ کاراکتری مثل xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx است.' : 'شناسه پذیرنده معتبر نیست.';
            }
        }
        $has = (string)setting('pay_merchant', '') !== '' && !isset($_POST['clear_merchant']);
        if ($gateway !== 'none' && !$sandbox && $merchant === '' && !$has) {
            $errors['merchant'] = 'برای حالت واقعی، شناسه پذیرنده (مرچنت) لازم است.';
        }
        if ($errors) {
            $_SESSION['_pay_errors'] = $errors;
            flash('error', t('v.form'));
            redirect('settings');
        }
        set_setting('pay_gateway', $gateway);
        set_setting('pay_sandbox', $sandbox ? '1' : '0');
        if (isset($_POST['clear_merchant'])) {
            set_setting('pay_merchant', '');
        } elseif ($merchant !== '') {
            set_setting('pay_merchant', Crypto::encrypt($merchant));
        }
        Activity::log('settings.payment', 'تنظیمات پرداخت آنلاین: ' . Payment::GATEWAYS[$gateway] . ($sandbox ? ' (آزمایشی)' : '') . ($merchant !== '' ? '، مرچنت تازه' : ''), 'settings');
        flash('success', 'تنظیمات پرداخت آنلاین ذخیره شد.');
        redirect('settings');
    }
}
