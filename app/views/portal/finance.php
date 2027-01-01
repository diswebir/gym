<?php $bal = $st['balance']; ?>
<dl class="ledger-summary" aria-label="خلاصه حساب">
  <div><dt>جمع شهریه‌ها</dt><dd><?= e(amount_fa($st['billed'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div><dt>جمع پرداخت‌ها</dt><dd><?= e(amount_fa($st['paid'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div><dt>از سررسید گذشته</dt><dd class="<?= $st['overdue'] > 0 ? 'text-danger' : '' ?>"><?= e(amount_fa($st['overdue'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div class="is-balance <?= $bal > 0 ? 'is-debt' : 'is-clear' ?>"><dt><?= $bal < 0 ? 'اعتبار (پیش‌پرداخت)' : 'مانده' ?></dt><dd><?= e(amount_fa(abs($bal))) ?> <small><?= e(currency_label()) ?></small></dd></div>
</dl>
<?php if ($bal > 0 && !empty($payEnabled)): ?>
<div class="pay-cta"><span><?= icon('wallet') ?><span>مانده <strong class="num"><?= e(money($bal)) ?></strong> را آنلاین بپردازید؛ رسید فوری صادر می‌شود.</span></span>
  <a class="btn btn-accent" href="<?= e(url('portal/pay')) ?>"><?= icon('lock') ?><span>پرداخت آنلاین</span></a></div>
<?php elseif ($bal > 0): ?><p class="readonly-note"><?= icon('info') ?><span>برای پرداخت به پذیرش باشگاه مراجعه کنید؛ پس از ثبت، رسید این‌جا نمایش داده می‌شود.</span></p><?php endif; ?>
<div class="grid-2 grid-wide-first">
<section class="panel panel-flush" aria-labelledby="c-h">
  <header class="panel-head"><h2 id="c-h">صورتحساب‌ها</h2></header>
  <?php if (!$st['charges']): ?><div class="empty-inline"><?= icon('receipt') ?><span>صورتحسابی صادر نشده است.</span></div><?php else: ?>
  <div class="table-wrap"><table class="table responsive">
    <thead><tr><th scope="col">شرح</th><th scope="col">سررسید</th><th scope="col" class="amount">مبلغ</th><th scope="col" class="amount">مانده</th><th scope="col">وضعیت</th></tr></thead>
    <tbody><?php foreach ($st['charges'] as $c): ?>
    <tr><td class="primary"><?= e($c['title']) ?><?= (int)$c['discount'] > 0 ? '<span class="cell-sub">تخفیف ' . e(money((int)$c['discount'])) . '</span>' : '' ?></td>
      <td class="num" data-label="سررسید"><?= e(jdate_fa($c['due_date'])) ?></td>
      <td class="amount" data-label="مبلغ"><?= e(amount_fa($c['net'])) ?></td>
      <td class="amount" data-label="مانده"><?= e(amount_fa($c['remaining'])) ?></td>
      <td class="pin" data-label="وضعیت"><span class="badge badge-dot badge-<?= e($c['state']) ?>"><?= e(t('state.' . $c['state'])) ?></span></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<section class="panel panel-flush" aria-labelledby="p-h">
  <header class="panel-head"><h2 id="p-h">پرداخت‌ها و رسیدها</h2></header>
  <?php if (!$st['payments']): ?><div class="empty-inline"><?= icon('wallet') ?><span>هنوز پرداختی ثبت نشده است.</span></div><?php else: ?>
  <ul class="list receipt-list">
    <?php foreach ($st['payments'] as $p): $ok = $p['status'] === 'ok'; ?>
    <li class="list-row<?= $ok ? '' : ' is-muted' ?>">
      <span class="grow"><strong class="num"><?= e(money((int)$p['amount'])) ?></strong><?= $ok ? '' : ' <span class="badge badge-void">باطل</span>' ?>
        <small class="muted block num"><?= e(jdate_fa($p['paid_on'])) ?> · <?= e(t('pay.' . $p['method'])) ?> · رسید <?= efa($p['id']) ?></small></span>
      <a class="btn btn-sm" href="<?= e(url('portal/receipt', ['id' => $p['id']])) ?>"><?= icon('print') ?><span>رسید</span></a>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
</div>
