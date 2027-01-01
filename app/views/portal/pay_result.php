<?php $ok = $status === 'paid'; ?>
<section class="pay-result pay-result-<?= $ok ? 'ok' : ($status === 'invalid' ? 'bad' : 'warn') ?>" aria-labelledby="pr-h">
  <span class="pay-result-icon" aria-hidden="true"><?= icon($ok ? 'check' : 'alert') ?></span>
  <h1 id="pr-h"><?= $ok ? 'پرداخت موفق بود' : ($status === 'invalid' ? 'تراکنش معتبر نیست' : 'پرداخت تکمیل نشد') ?></h1>
  <p><?= e($message) ?></p>
  <?php if ($tx): ?>
  <dl class="facts">
    <div><dt>مبلغ</dt><dd class="num"><?= e(money((int)$tx['amount'])) ?></dd></div>
    <?php if ($tx['ref_id']): ?><div><dt>شماره پیگیری</dt><dd class="num" dir="ltr"><?= efa($tx['ref_id']) ?></dd></div><?php endif; ?>
    <?php if ($tx['card_pan']): ?><div><dt>کارت</dt><dd class="num" dir="ltr"><?= e(fa($tx['card_pan'])) ?></dd></div><?php endif; ?>
    <div><dt>شماره تراکنش</dt><dd class="num"><?= efa($tx['id']) ?></dd></div>
  </dl>
  <?php endif; ?>
  <div class="form-actions">
    <?php if ($signedIn): ?>
      <?php if ($ok && $tx && $tx['payment_id']): ?><a class="btn btn-primary" href="<?= e(url('portal/receipt', ['id' => $tx['payment_id']])) ?>"><?= icon('print') ?><span>مشاهده رسید</span></a><?php endif; ?>
      <a class="btn" href="<?= e(url('portal/finance')) ?>">بازگشت به شهریه</a>
    <?php else: ?>
      <a class="btn btn-primary" href="<?= e(url('portal/login')) ?>">ورود به پنل</a>
    <?php endif; ?>
  </div>
</section>
