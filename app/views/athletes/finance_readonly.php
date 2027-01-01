<?php
/** Coach view of an own athlete's account: read-only, unpaid charges only (ADR-008, v3). */
$bal = $finance['balance'];
$charges = $finance['charges'];
?>
<p class="readonly-note"><?= icon('eye') ?><span>نمای فقط‌خواندنی مربی: مانده و بدهی‌های پرداخت‌نشده. ثبت پرداخت و رسید با مدیر باشگاه است.</span></p>
<dl class="ledger-summary ledger-summary-2" aria-label="خلاصه حساب">
  <div class="is-balance <?= $bal > 0 ? 'is-debt' : 'is-clear' ?>"><dt><?= $bal < 0 ? 'بستانکار (پیش‌پرداخت)' : 'مانده بدهی' ?></dt><dd><?= e(amount_fa(abs($bal))) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div><dt>معوق (از سررسید گذشته)</dt><dd class="<?= $finance['overdue'] > 0 ? 'text-danger' : '' ?>"><?= e(amount_fa($finance['overdue'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
</dl>
<section class="panel panel-flush" aria-labelledby="unpaid-h">
  <header class="panel-head"><h2 id="unpaid-h">صورتحساب‌های پرداخت‌نشده</h2></header>
  <?php if (!$charges): ?>
    <div class="empty-state"><span class="empty-icon"><?= icon('check') ?></span><h2>بدهی پرداخت‌نشده‌ای ندارد</h2><p>همه صورتحساب‌های این ورزشکار تسویه شده است.</p></div>
  <?php else: ?>
  <div class="table-wrap">
  <table class="table responsive">
    <caption class="sr-only">صورتحساب‌های پرداخت‌نشده</caption>
    <thead><tr><th scope="col">شرح</th><th scope="col">سررسید</th><th scope="col" class="amount">مانده</th><th scope="col">وضعیت</th></tr></thead>
    <tbody>
    <?php foreach ($charges as $c): ?>
    <tr>
      <td class="primary"><?= e($c['title']) ?></td>
      <td class="num" data-label="سررسید"><?= e(jdate_fa($c['due_date'])) ?></td>
      <td class="amount" data-label="مانده"><?= e(amount_fa((int)$c['remaining'])) ?></td>
      <td class="pin" data-label="وضعیت"><span class="badge badge-dot badge-<?= e($c['state']) ?>"><?= e(t('state.' . $c['state'])) ?></span></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>
