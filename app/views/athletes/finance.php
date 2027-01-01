<?php
/** Athlete financial tab (admin only). @var array $finance @var array $a */
$fe = $finErrors;
$fo = static fn(string $k, $d = '') => $finOld[$k] ?? $d;
$form = $finOld['_form'] ?? '';
$charges = $finance['charges'];
$payments = $finance['payments'];
$bal = $finance['balance'];
?>
<dl class="ledger-summary" aria-label="خلاصه حساب">
  <div><dt>جمع صورتحساب‌ها</dt><dd><?= e(amount_fa($finance['billed'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div><dt>جمع پرداخت‌ها</dt><dd><?= e(amount_fa($finance['paid'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div><dt>معوق</dt><dd class="<?= $finance['overdue'] > 0 ? 'text-danger' : '' ?>"><?= e(amount_fa($finance['overdue'])) ?> <small><?= e(currency_label()) ?></small></dd></div>
  <div class="is-balance <?= $bal > 0 ? 'is-debt' : 'is-clear' ?>"><dt><?= $bal < 0 ? 'بستانکار (پیش‌پرداخت)' : 'مانده بدهی' ?></dt><dd><?= e(amount_fa(abs($bal))) ?> <small><?= e(currency_label()) ?></small></dd></div>
</dl>

<div class="grid-2 grid-wide-first">
  <section class="panel panel-flush" aria-labelledby="charges-h">
    <header class="panel-head">
      <h2 id="charges-h">صورتحساب‌ها <span class="panel-sub">شهریه‌ها خودکار از ثبت‌نام‌ها صادر می‌شوند</span></h2>
    </header>
    <?php if (!$charges): ?>
      <div class="empty-state"><span class="empty-icon"><?= icon('receipt') ?></span><h2>صورتحسابی صادر نشده است</h2>
        <p><?= $activeEnrollments ? 'شهریه کلاس‌ها در سررسید خودکار صادر می‌شود؛ برای هزینه‌های دیگر (لباس، بیمه، آزمون) بدهی دستی ثبت کنید.' : 'با ثبت‌نام در کلاسی که شهریه دارد، صورتحساب خودکار صادر می‌شود.' ?></p></div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table responsive">
      <caption class="sr-only">صورتحساب‌های ورزشکار</caption>
      <thead><tr><th scope="col">شرح</th><th scope="col">سررسید</th><th scope="col" class="amount">مبلغ</th><th scope="col" class="amount">پرداخت‌شده</th><th scope="col">وضعیت</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
      <tbody>
      <?php foreach ($charges as $c): ?>
      <tr<?= $c['state'] === 'void' ? ' class="is-void"' : '' ?>>
        <td class="primary"><span><strong><?= e($c['title']) ?></strong>
          <span class="cell-sub"><?= e(t('charge.' . $c['kind'])) ?><?= (int)$c['discount'] > 0 ? ' · تخفیف ' . e(money((int)$c['discount'])) : '' ?><?= $c['note'] ? ' · ' . e($c['note']) : '' ?><?= $c['state'] === 'void' && !empty($c['void_reason']) ? ' · علت ابطال: ' . e($c['void_reason']) : '' ?></span></span></td>
        <td class="num" data-label="سررسید"><?= e(jdate_fa($c['due_date'])) ?></td>
        <td class="amount" data-label="مبلغ"><?= e(amount_fa($c['net'])) ?></td>
        <td class="amount" data-label="پرداخت‌شده"><?= e(amount_fa($c['paid'])) ?>
          <?php if ($c['state'] !== 'void' && $c['net'] > 0): ?><span class="pay-progress"><?= pbar($c['paid'] * 100 / $c['net'], 'ok') ?></span><?php endif; ?></td>
        <td data-label="وضعیت" class="pin"><span class="badge badge-dot badge-<?= e($c['state']) ?>"><?= e(t('state.' . $c['state'])) ?><?= !empty($c['partial']) ? ' (ناقص)' : '' ?></span></td>
        <td class="actions">
          <?php if ($c['state'] !== 'void'): ?>
          <?= dialog_link('<span>ابطال</span>', url('finance/void', ['type' => 'charge', 'id' => $c['id']]), 'tpl-void', url('finance/charge-void', ['id' => $c['id']]),
              'ابطال صورتحساب', '«' . $c['title'] . '» — ' . money((int)$c['net']) . '. پرداخت‌های تخصیص‌یافته به بدهی‌های دیگر یا اعتبار منتقل می‌شوند.', 'btn btn-sm btn-ghost', 'ابطال صورتحساب ' . $c['title']) ?>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>

  <div class="stack">
    <section class="panel" id="pay" aria-labelledby="pay-h">
      <h2 id="pay-h" class="section-title"><?= icon('wallet') ?>ثبت پرداخت</h2>
      <form method="post" action="<?= e(url('finance/payment')) ?>" class="stack" novalidate>
        <?= csrf_field() ?><input type="hidden" name="athlete_id" value="<?= (int)$a['id'] ?>">
        <?php $pe = $form === 'payment' ? $fe : []; ?>
        <div class="field">
          <label for="pay-amount">مبلغ <span class="req" aria-hidden="true">*</span></label>
          <?= money_input('amount', ($form === 'payment' && $fo('amount') !== '' && ctype_digit((string)$fo('amount'))) ? parse_amount((string)$fo('amount')) : null, $pe, true, 'pay-amount') ?>
          <?php if ($bal > 0): ?><div class="btn-row"><button type="button" class="btn btn-sm btn-ghost" data-fill-amount="<?= e((string)(currency_unit() === 'rial' ? $bal * 10 : $bal)) ?>" data-fill-target="pay-amount">کل مانده: <?= e(money($bal)) ?></button>
            <?php if ($finance['overdue'] > 0 && $finance['overdue'] < $bal): ?><button type="button" class="btn btn-sm btn-ghost" data-fill-amount="<?= e((string)(currency_unit() === 'rial' ? $finance['overdue'] * 10 : $finance['overdue'])) ?>" data-fill-target="pay-amount">فقط معوق</button><?php endif; ?></div><?php endif; ?>
          <?= field_error($pe, 'amount') ?>
        </div>
        <fieldset class="field">
          <legend>روش پرداخت</legend>
          <div class="seg" data-method-select="pay-ref">
            <?php foreach (Ledger::METHODS as $m): ?><label><input type="radio" name="method" value="<?= e($m) ?>"<?= checked(($form === 'payment' ? $fo('method', 'cash') : 'cash') === $m) ?>><span><?= e(t('pay.' . $m)) ?></span></label><?php endforeach; ?>
          </div>
          <?= field_error($pe, 'method') ?>
        </fieldset>
        <div class="row-2">
          <div class="field"><label for="pay-date">تاریخ پرداخت</label><?= str_replace('class="jdate"', 'class="jdate" data-max="today"', jdate_input('paid_j', $form === 'payment' ? (string)$fo('paid_j', Jdate::today()) : Jdate::today(), $pe, true, 'pay-date')) ?><?= field_error($pe, 'paid_j') ?></div>
          <div class="field"><label for="pay-ref">شماره پیگیری</label><input id="pay-ref" name="reference" type="text" dir="ltr" maxlength="80" value="<?= e($form === 'payment' ? $fo('reference') : '') ?>"<?= aria_err($pe, 'reference') ?>><?= field_error($pe, 'reference') ?></div>
        </div>
        <div class="field"><label for="pay-note">یادداشت (اختیاری)</label><input id="pay-note" name="note" type="text" maxlength="500" value="<?= e($form === 'payment' ? $fo('note') : '') ?>"></div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= icon('check') ?><span>ثبت پرداخت</span></button>
          <label class="check small"><input type="checkbox" name="print" value="1"> چاپ رسید</label>
        </div>
      </form>
    </section>

    <section class="panel" aria-labelledby="charge-h">
      <details class="disclosure" id="charge-form"<?= $form === 'charge' ? ' open' : '' ?>>
        <summary id="charge-h">ثبت بدهی یا هزینه دستی</summary>
        <?php $ce = $form === 'charge' ? $fe : []; ?>
        <form method="post" action="<?= e(url('finance/charge')) ?>" class="stack" novalidate>
          <?= csrf_field() ?><input type="hidden" name="athlete_id" value="<?= (int)$a['id'] ?>">
          <div class="field"><label for="ch-title">شرح <span class="req" aria-hidden="true">*</span></label><input id="ch-title" name="title" type="text" maxlength="190" placeholder="مثلاً: لباس ورزشی، بیمه، آزمون کمربند" value="<?= e($form === 'charge' ? $fo('title') : '') ?>"<?= aria_err($ce, 'title') ?>><?= field_error($ce, 'title') ?></div>
          <div class="row-2">
            <div class="field"><label for="ch-amount">مبلغ <span class="req" aria-hidden="true">*</span></label><?= money_input('amount', ($form === 'charge' && ctype_digit((string)$fo('amount'))) ? parse_amount((string)$fo('amount')) : null, $ce, true, 'ch-amount') ?><?= field_error($ce, 'amount') ?></div>
            <div class="field"><label for="ch-discount">تخفیف</label><?= money_input('discount', ($form === 'charge' && ctype_digit((string)$fo('discount'))) ? parse_amount((string)$fo('discount')) : null, $ce, false, 'ch-discount') ?><?= field_error($ce, 'discount') ?></div>
          </div>
          <div class="field"><label for="ch-due">سررسید</label><?= jdate_input('due_j', $form === 'charge' ? (string)$fo('due_j', Jdate::today()) : Jdate::today(), $ce, true, 'ch-due') ?><?= field_error($ce, 'due_j') ?></div>
          <div class="field"><label for="ch-note">یادداشت</label><input id="ch-note" name="note" type="text" maxlength="500" value="<?= e($form === 'charge' ? $fo('note') : '') ?>"></div>
          <button type="submit" class="btn btn-primary">ثبت بدهی</button>
        </form>
      </details>
    </section>
  </div>
</div>

<section class="panel panel-flush" aria-labelledby="payments-h">
  <header class="panel-head"><h2 id="payments-h">پرداخت‌ها</h2></header>
  <?php if (!$payments): ?>
    <div class="empty-state"><span class="empty-icon"><?= icon('wallet') ?></span><h2>هنوز پرداختی ثبت نشده است</h2><p>با ثبت پرداخت، مبلغ به ترتیب سررسید با صورتحساب‌ها تسویه و رسید صادر می‌شود.</p></div>
  <?php else: ?>
  <div class="table-wrap">
  <table class="table responsive">
    <caption class="sr-only">پرداخت‌های ورزشکار</caption>
    <thead><tr><th scope="col">رسید</th><th scope="col">تاریخ</th><th scope="col">روش</th><th scope="col">پیگیری</th><th scope="col" class="amount">مبلغ</th><th scope="col">ثبت‌کننده</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): $ok = $p['status'] === 'ok'; ?>
    <tr<?= $ok ? '' : ' class="is-void"' ?>>
      <td class="primary num">رسید <?= efa($p['id']) ?><?= $ok ? '' : ' <span class="badge badge-void">باطل</span>' ?></td>
      <td class="num" data-label="تاریخ"><?= e(jdate_fa($p['paid_on'])) ?></td>
      <td data-label="روش"><?= e(t('pay.' . $p['method'])) ?></td>
      <td class="num" data-label="پیگیری" dir="ltr"><?= $p['reference'] ? efa($p['reference']) : '—' ?></td>
      <td class="amount" data-label="مبلغ"><?= e(amount_fa((int)$p['amount'])) ?></td>
      <td data-label="ثبت"><?= e($p['recorder'] ?? '—') ?><?php if (!$ok && $p['void_reason']): ?><span class="cell-sub">علت ابطال: <?= e($p['void_reason']) ?></span><?php endif; ?></td>
      <td class="actions"><span class="row-actions">
        <a class="btn btn-sm btn-ghost" href="<?= e(url('finance/receipt', ['id' => $p['id']])) ?>"><?= icon('print') ?><span>رسید</span></a>
        <?php if ($ok): ?>
        <?= dialog_link('<span>ابطال</span>', url('finance/void', ['type' => 'payment', 'id' => $p['id']]), 'tpl-void', url('finance/payment-void', ['id' => $p['id']]),
            'ابطال رسید شماره ' . fa((string)$p['id']), money((int)$p['amount']) . ' از حساب ورزشکار کسر می‌شود؛ رسید با مهر «باطل شده» باقی می‌ماند.') ?>
        <?php endif; ?>
      </span></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?php endif; ?>
</section>

<template id="tpl-void"><?= partial('void_reason_form', ['inDialog' => true]) ?></template>
