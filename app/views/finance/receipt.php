<?php $void = $p['status'] !== 'ok'; ?>
<div class="receipt-actions">
  <button type="button" class="btn btn-primary" data-print><?= icon('print') ?><span>چاپ رسید</span></button>
  <?php if (!empty($portal)): ?>
  <a class="btn" href="<?= e(url('portal/finance')) ?>">بازگشت به شهریه و پرداخت‌ها</a>
  <?php else: ?>
  <a class="btn" href="<?= e(url('athletes/show', ['id' => $p['athlete_id'], 'tab' => 'finance'])) ?>">بازگشت به پرونده مالی</a>
  <?php endif; ?>
</div>
<article class="receipt" aria-labelledby="rc-title">
  <header class="receipt-head">
    <div>
      <h1><?= e(APP_NAME) ?></h1>
      <?php if ($club['address'] !== ''): ?><p><?= e($club['address']) ?></p><?php endif; ?>
      <?php if ($club['phone'] !== ''): ?><p class="num">تلفن: <span dir="ltr"><?= efa($club['phone']) ?></span></p><?php endif; ?>
    </div>
    <div class="receipt-no">
      <span class="small">شماره رسید</span>
      <strong class="num"><?= efa(str_pad((string)$p['id'], 5, '0', STR_PAD_LEFT)) ?></strong>
      <span class="small num"><?= e(jdate_long($p['paid_on'])) ?></span>
    </div>
  </header>
  <p class="receipt-title" id="rc-title">رسید دریافت وجه <?php if ($void): ?><span class="receipt-void">باطل شده</span><?php endif; ?></p>
  <dl class="receipt-facts">
    <div><dt>دریافت از</dt><dd><?= e($p['first_name'] . ' ' . $p['last_name']) ?></dd></div>
    <?php if ($p['national_code']): ?><div><dt>کد ملی</dt><dd class="num"><?= efa($p['national_code']) ?></dd></div><?php endif; ?>
    <div><dt>روش پرداخت</dt><dd><?= e(t('pay.' . $p['method'])) ?></dd></div>
    <?php if ($p['reference']): ?><div><dt>شماره پیگیری</dt><dd class="num" dir="ltr"><?= efa($p['reference']) ?></dd></div><?php endif; ?>
  </dl>
  <div class="receipt-amount"><span>مبلغ دریافتی</span><strong><?= e(money((int)$p['amount'])) ?></strong></div>
  <p class="receipt-words">به حروف: <?= e(num_to_words_fa(currency_unit() === 'rial' ? (int)$p['amount'] * 10 : (int)$p['amount'])) ?> <?= e(currency_label()) ?></p>
  <?php if ($allocs): ?>
  <table>
    <caption class="sr-only">بابت</caption>
    <thead><tr><th scope="col">بابت</th><th scope="col">سررسید</th><th scope="col" class="amount">مبلغ</th></tr></thead>
    <tbody>
    <?php foreach ($allocs as $al): ?>
      <tr><td><?= e($al['title']) ?></td><td class="num"><?= e(jdate_fa($al['due_date'])) ?></td><td class="amount"><?= e(amount_fa((int)$al['amount'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
  <?php if ($p['note']): ?><p class="small">یادداشت: <?= e($p['note']) ?></p><?php endif; ?>
  <footer class="receipt-foot">
    <div><span class="small">مانده حساب ورزشکار (هنگام چاپ)</span><br><strong class="num"><?= $balance > 0 ? e(money($balance)) . ' بدهکار' : ($balance < 0 ? e(money(-$balance)) . ' بستانکار' : 'تسویه') ?></strong></div>
    <div class="receipt-sign">ثبت: <?= e($p['recorder'] ?? ($p['method'] === 'online' ? 'درگاه آنلاین (خودکار)' : '—')) ?><br>مهر و امضای باشگاه</div>
  </footer>
  <?php if ($club['note'] !== ''): ?><p class="receipt-note"><?= e($club['note']) ?></p><?php endif; ?>
</article>
