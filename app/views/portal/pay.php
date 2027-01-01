<?php
/** Portal: online payment. The total shown here is a preview; the server recomputes it on submit. */
$total = max(0, min($balance, array_sum(array_map(static fn($c) => (int)$c['remaining'], $open))));
$stLabel = Payment::STATUSES;
?>
<?php if (!$enabled): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('lock') ?></span><h2>پرداخت آنلاین فعال نیست</h2><p>برای پرداخت شهریه به پذیرش باشگاه مراجعه کنید.</p><a class="btn" href="<?= e(url('portal/finance')) ?>">بازگشت به شهریه</a></div>
<?php elseif ($total <= 0): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('check') ?></span><h2>بدهی‌ای برای پرداخت ندارید</h2><p>حساب شما تسویه است<?= $balance < 0 ? ' و ' . e(money(-$balance)) . ' اعتبار دارید' : '' ?>.</p><a class="btn" href="<?= e(url('portal/finance')) ?>">بازگشت به شهریه</a></div>
<?php else: ?>
<form method="post" action="<?= e(url('portal/pay')) ?>" class="pay-layout" data-pay-form>
  <?= csrf_field() ?>
  <section class="panel pay-main" aria-labelledby="pay-h">
    <h2 id="pay-h" class="section-title"><?= icon('wallet') ?>چه مبلغی پرداخت می‌کنید؟</h2>
    <div class="pay-modes">
      <label class="pay-mode"><input type="radio" name="mode" value="all" checked data-pay-mode>
        <span><strong>کل مانده حساب</strong><small class="num"><?= e(money($total)) ?></small></span></label>
      <label class="pay-mode"><input type="radio" name="mode" value="charges" data-pay-mode>
        <span><strong>انتخاب صورتحساب‌ها</strong><small>بخشی از بدهی را بپردازید</small></span></label>
    </div>
    <fieldset class="pay-charges" data-pay-charges>
      <legend class="sr-only">صورتحساب‌های باز</legend>
      <?php foreach ($open as $i => $c): ?>
      <label class="pay-charge<?= $c['state'] === 'overdue' ? ' is-overdue' : '' ?>">
        <input type="checkbox" name="charges[]" value="<?= (int)$c['id'] ?>" data-remaining="<?= (int)$c['remaining'] ?>" data-idx="<?= $i ?>">
        <span class="grow"><strong><?= e($c['title']) ?></strong><small class="muted block num">سررسید <?= e(jdate_fa($c['due_date'])) ?><?= $c['state'] === 'overdue' ? ' · از سررسید گذشته' : '' ?></small></span>
        <span class="amount num"><?= e(amount_fa((int)$c['remaining'])) ?></span>
      </label>
      <?php endforeach; ?>
      <p class="hint"><?= icon('info') ?> پرداخت‌ها به ترتیب سررسید روی قدیمی‌ترین بدهی می‌نشینند؛ با انتخاب یک صورتحساب، صورتحساب‌های قدیمی‌تر هم انتخاب می‌شوند.</p>
    </fieldset>
  </section>
  <aside class="panel pay-side" aria-labelledby="sum-h">
    <h2 id="sum-h" class="sr-only">خلاصه پرداخت</h2>
    <p class="pay-total-label">مبلغ قابل پرداخت</p>
    <p class="pay-total num"><span data-pay-total data-all="<?= (int)$total ?>" data-cap="<?= (int)max(0, $balance) ?>"><?= e(amount_fa($total)) ?></span> <small><?= e(currency_label()) ?></small></p>
    <p class="muted small">درگاه: <strong><?= e($gateway) ?></strong><?php if ($sandbox): ?> <span class="badge badge-warn">آزمایشی</span><?php endif; ?></p>
    <button type="submit" class="btn btn-accent btn-lg btn-block" data-pay-btn><?= icon('lock') ?><span>پرداخت امن</span></button>
    <p class="hint">به صفحه بانکی درگاه منتقل می‌شوید؛ اطلاعات کارت را فقط در آن صفحه وارد کنید. پس از پرداخت، رسید خودکار در پنل ثبت می‌شود.</p>
  </aside>
</form>
<?php endif; ?>

<?php if ($recent): ?>
<section class="panel panel-flush" aria-labelledby="rec-h">
  <header class="panel-head"><h2 id="rec-h">تلاش‌های اخیر پرداخت آنلاین</h2></header>
  <ul class="list">
    <?php foreach ($recent as $r): ?>
    <li class="list-row"><span class="grow"><strong class="num"><?= e(money((int)$r['amount'])) ?></strong><small class="muted block num"><?= e(jdate_fa(substr($r['created_at'], 0, 10))) ?> · <?= e(time_fa(substr($r['created_at'], 11, 8))) ?><?= $r['ref_id'] ? ' · پیگیری ' . efa($r['ref_id']) : '' ?></small></span>
      <span class="badge badge-dot badge-<?= $r['status'] === 'paid' ? 'paid' : (in_array($r['status'], ['failed', 'cancelled'], true) ? 'void' : 'unpaid') ?>"><?= e($stLabel[$r['status']] ?? $r['status']) ?></span>
      <?php if ($r['payment_id']): ?><a class="btn btn-sm" href="<?= e(url('portal/receipt', ['id' => $r['payment_id']])) ?>"><?= icon('print') ?><span>رسید</span></a><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
