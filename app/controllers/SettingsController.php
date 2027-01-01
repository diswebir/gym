<?php
declare(strict_types=1);

/** Club settings used by finance: display unit, billing start, receipt header/footer. */
final class SettingsController
{
    public function index(): void
    {
        view('settings/index', [
            'title' => t('nav.settings'), 'nav' => 'settings', 'errors' => [],
            's' => [
                'currency' => currency_unit(),
                'billing_j' => Jdate::fromSql(Ledger::billingStart()),
                'club_phone' => (string)setting('club_phone', ''),
                'club_address' => (string)setting('club_address', ''),
                'receipt_note' => (string)setting('receipt_note', ''),
            ],
            'version' => ['app' => APP_VERSION, 'schema' => Migrator::current()],
        ]);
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
        ];
        $errors = [];
        $billing = Jdate::toSql($s['billing_j']);
        if ($billing === null) {
            $errors['billing_j'] = t('v.date');
        }
        if ($s['club_phone'] !== '' && !valid_phone($s['club_phone']) && !valid_mobile($s['club_phone'])) {
            $errors['club_phone'] = t('v.phone');
        }
        if ($errors) {
            flash('error', t('v.form'));
            view('settings/index', ['title' => t('nav.settings'), 'nav' => 'settings', 'errors' => $errors, 's' => $s,
                'version' => ['app' => APP_VERSION, 'schema' => Migrator::current()]]);
            return;
        }
        set_setting('currency', $s['currency']);
        set_setting('billing_start', (string)$billing);
        set_setting('club_phone', $s['club_phone']);
        set_setting('club_address', $s['club_address']);
        set_setting('receipt_note', $s['receipt_note']);
        Activity::log('settings.save', 'تنظیمات باشگاه ذخیره شد', 'settings');
        flash('success', t('flash.saved'));
        redirect('settings');
    }
}
