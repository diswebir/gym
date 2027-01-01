<?php
$inc = $kpis['month_income']; $prev = $kpis['prev_income'];
$delta = $prev > 0 ? (int)round(($inc - $prev) * 100 / $prev) : null;
$o = static fn(string $k, $d = '') => $old[$k] ?? $d;
[$div, $unitWord] = Chart::moneyScale(max(array_map(static fn($x) => $x[1], $daily)) ?: 1);
$items = [];
foreach ($daily as [$d, $v]) {
    $items[] = ['label' => fa((string)Jdate::parts($d)[2]), 'value' => $v, 'tip' => t('day.' . Jdate::weekdayIndex($d)) . ' ' . fa(Jdate::longFromSql($d)),
        'tipValue' => money($v), 'current' => $d === today_sql()];
}
$hasIncome = array_sum(array_map(static fn($x) => $x[1], $daily)) > 0;
?>
<div class="toolbar">
  <p class="muted small">شهریه‌ها از <strong class="num"><?= e(jdate_long($billingStart)) ?></strong> به بعد خودکار صادر می‌شوند (تنظیمات). پرداخت‌ها به ترتیب سررسید با بدهی‌ها تسویه می‌شوند.</p>
  <div class="btn-row">
    <a class="btn" href="<?= e(url('finance/payments')) ?>"><?= icon('receipt') ?><span>دریافتی‌ها</span></a>
    <a class="btn" href="<?= e(url('reports')) ?>"><?= icon('reports') ?><span>گزارش‌ها</span></a>
    <form method="post" action="<?= e(url('finance/generate')) ?>" class="inline">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span>صدور شهریه‌های سررسیدشده</span></button>
    </form>
  </div>
</div>

<section class="kpi-strip" aria-label="خلاصه مالی">
  <div class="kpi">
    <span class="kpi-label"><?= icon('wallet') ?>دریافتی <?= e(fa($kpis['month_label'])) ?></span>
    <span class="kpi-value"><?= e(amount_fa($inc)) ?><small><?= e(currency_label()) ?></small></span>
    <span class="kpi-meta"><?php if ($delta !== null): ?><span class="trend <?= $delta > 0 ? 'trend-up' : ($delta < 0 ? 'trend-down' : 'trend-flat') ?>"><?= $delta > 0 ? '▲' : ($delta < 0 ? '▼' : '') ?> <?= efa(abs($delta)) ?>٪</span> نسبت به ماه قبل<?php else: ?>ماه قبل: <?= e(amount_fa($prev)) ?><?php endif; ?></span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= icon('receipt') ?>مانده مطالبات</span>
    <span class="kpi-value"><?= e(amount_fa($kpis['outstanding'])) ?><small><?= e(currency_label()) ?></small></span>
    <span class="kpi-meta"><?= efa(count($debtors)) ?> ورزشکار بدهکار</span>
  </div>
  <div class="kpi<?= $kpis['overdue_count'] > 0 ? ' kpi-alert' : '' ?>">
    <span class="kpi-label"><?= icon('alert') ?>معوق</span>
    <span class="kpi-value"><?= efa($kpis['overdue_count']) ?><small>نفر</small></span>
    <span class="kpi-meta num"><?= e(money($kpis['overdue_amount'])) ?> از سررسید گذشته</span>
  </div>
  <div class="kpi">
    <span class="kpi-label"><?= icon('chart') ?>۳۰ روز اخیر</span>
    <span class="kpi-value"><?= e(amount_fa(array_sum(array_map(static fn($x) => $x[1], $daily)))) ?><small><?= e(currency_label()) ?></small></span>
    <?= Chart::spark(array_map(static fn($x) => $x[1], $daily), 'روند دریافتی ۳۰ روز اخیر') ?>
  </div>
</section>

<div class="grid-2 grid-wide-first">
  <section class="panel panel-flush" aria-labelledby="debtors-h" id="debtors">
    <header class="panel-head">
      <h2 id="debtors-h">بدهکاران <span class="panel-sub">بیشترین بدهی معوق در بالا</span></h2>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('reports/csv', ['type' => 'debtors'])) ?>" download><?= icon('download') ?><span>خروجی اکسل</span></a>
    </header>
    <?php if (!$debtors): ?>
      <div class="empty-state"><span class="empty-icon"><?= icon('check') ?></span><h2>بدهکاری وجود ندارد</h2><p>همه حساب‌ها تسویه است. شهریه‌های جدید در سررسید خودکار صادر می‌شوند.</p></div>
    <?php else: ?>
    <form method="post" action="<?= e(url('sms/debtors')) ?>" id="debt-sms" class="bulk-bar" data-confirm="یادآوری بدهی برای ورزشکاران انتخاب‌شده پیامک شود؟" data-confirm-ok="ارسال پیامک">
      <?= csrf_field() ?>
      <label class="check small"><input type="checkbox" data-check-all="debt-sms"> انتخاب همه</label>
      <span class="muted small">افرادی که در <?= efa((int)setting('sms_debt_interval_days', '7')) ?> روز اخیر یادآوری گرفته‌اند خودکار رد می‌شوند.</span>
      <button type="submit" class="btn btn-sm btn-primary"><?= icon('sms') ?><span>یادآوری پیامکی به انتخاب‌شده‌ها</span></button>
    </form>
    <div class="table-wrap">
    <table class="table responsive">
      <caption class="sr-only">فهرست بدهکاران</caption>
      <thead><tr><th scope="col">ورزشکار</th><th scope="col" class="amount">مانده</th><th scope="col" class="amount">معوق</th><th scope="col">قدیمی‌ترین سررسید</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
      <tbody>
      <?php foreach ($debtors as $d): ?>
      <tr>
        <td class="primary"><span class="pick"><input type="checkbox" name="ids[]" value="<?= (int)$d['id'] ?>" form="debt-sms" aria-label="انتخاب <?= e($d['first_name'] . ' ' . $d['last_name']) ?>"<?= $d['mobile'] ? ($d['overdue'] > 0 ? ' checked' : '') : ' disabled title="موبایل ثبت نشده"' ?>></span><a class="cell-person" href="<?= e(url('athletes/show', ['id' => $d['id'], 'tab' => 'finance'])) ?>"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($d['first_name'])) ?></span><span><strong><?= e($d['first_name'] . ' ' . $d['last_name']) ?></strong><?php if ($d['mobile']): ?><span class="cell-sub num" dir="ltr"><?= efa($d['mobile']) ?></span><?php endif; ?></span></a></td>
        <td class="amount" data-label="مانده"><?= e(amount_fa($d['balance'])) ?></td>
        <td class="amount<?= $d['overdue'] > 0 ? ' text-danger' : '' ?>" data-label="معوق"><?= $d['overdue'] > 0 ? e(amount_fa($d['overdue'])) : '—' ?></td>
        <td class="num" data-label="سررسید"><?= $d['oldest_due'] ? e(jdate_fa($d['oldest_due'])) : '—' ?></td>
        <td class="actions"><a class="btn btn-sm" href="<?= e(url('athletes/show', ['id' => $d['id'], 'tab' => 'finance'])) ?>#pay">ثبت پرداخت</a></td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>

  <div class="stack">
    <section class="panel" aria-labelledby="quick-pay-h">
      <h2 id="quick-pay-h" class="section-title">ثبت سریع پرداخت</h2>
      <?php if (!$athletes): ?>
        <p class="empty">ورزشکار فعالی ثبت نشده است.</p>
      <?php else: ?>
      <form method="post" action="<?= e(url('finance/payment')) ?>" class="stack" novalidate>
        <?= csrf_field() ?><input type="hidden" name="from" value="finance">
        <div class="field">
          <label for="qp-athlete">ورزشکار</label>
          <select id="qp-athlete" name="athlete_id" required<?= aria_err($errors, 'athlete_id') ?>>
            <option value="">انتخاب کنید</option>
            <?php foreach ($athletes as $a): ?><option value="<?= (int)$a['id'] ?>"<?= selected($a['id'], $o('athlete_id', $preAthlete)) ?>><?= e($a['last_name'] . '، ' . $a['first_name']) ?><?= $a['national_code'] ? ' — ' . efa($a['national_code']) : '' ?></option><?php endforeach; ?>
          </select>
          <?= field_error($errors, 'athlete_id') ?>
        </div>
        <div class="row-2">
          <div class="field"><label for="qp-amount">مبلغ</label><?= money_input('amount', ($o('amount') !== '' && ctype_digit((string)$o('amount'))) ? parse_amount((string)$o('amount')) : null, $errors, true, 'qp-amount') ?><?= field_error($errors, 'amount') ?></div>
          <div class="field"><label for="qp-date">تاریخ</label><?= jdate_input('paid_j', (string)$o('paid_j', Jdate::today()), $errors, true, 'qp-date') ?><?= field_error($errors, 'paid_j') ?></div>
        </div>
        <fieldset class="field">
          <legend>روش پرداخت</legend>
          <div class="seg" data-method-select="qp-ref">
            <?php foreach (Ledger::METHODS as $m): ?><label><input type="radio" name="method" value="<?= e($m) ?>"<?= checked($o('method', 'cash') === $m) ?>><span><?= e(t('pay.' . $m)) ?></span></label><?php endforeach; ?>
          </div>
        </fieldset>
        <div class="field"><label for="qp-ref">شماره پیگیری / مرجع</label><input id="qp-ref" name="reference" type="text" dir="ltr" maxlength="80" value="<?= e($o('reference')) ?>"<?= aria_err($errors, 'reference') ?>><?= field_error($errors, 'reference') ?></div>
        <div class="form-actions">
          <button type="submit" class="btn btn-primary"><?= icon('check') ?><span>ثبت پرداخت</span></button>
          <label class="check small"><input type="checkbox" name="print" value="1"> چاپ رسید پس از ثبت</label>
        </div>
      </form>
      <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="recent-pay-h">
      <header class="panel-head"><h2 id="recent-pay-h">آخرین پرداخت‌ها</h2><a class="link" href="<?= e(url('finance/payments')) ?>">همه</a></header>
      <?php if (!$recent): ?>
        <div class="empty-inline"><?= icon('receipt') ?><span>هنوز پرداختی ثبت نشده است.</span></div>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($recent as $p): ?>
        <li class="list-row<?= $p['status'] === 'ok' ? '' : ' is-muted' ?>">
          <span class="grow"><a href="<?= e(url('athletes/show', ['id' => $p['athlete_id'], 'tab' => 'finance'])) ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a>
            <small class="muted block"><?= e(t('pay.' . $p['method'])) ?> · <span class="num"><?= e(jdate_fa($p['paid_on'])) ?></span><?= $p['status'] === 'ok' ? '' : ' · باطل' ?></small></span>
          <strong class="num"><?= e(amount_fa((int)$p['amount'])) ?></strong>
          <a class="icon-btn icon-btn-sm" href="<?= e(url('finance/receipt', ['id' => $p['id']])) ?>" aria-label="رسید شماره <?= efa($p['id']) ?>" title="رسید"><?= icon('receipt') ?></a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<section class="panel" aria-labelledby="daily-h">
  <header class="panel-head"><h2 id="daily-h">دریافتی روزانه <span class="panel-sub">۳۰ روز اخیر · ارقام به <?= e($unitWord) ?></span></h2></header>
  <?php if (!$hasIncome): ?>
    <div class="empty-inline"><?= icon('chart') ?><span>در ۳۰ روز اخیر پرداختی ثبت نشده است.</span></div>
  <?php else: ?>
    <div class="chart-box"><?= Chart::bars($items, 'دریافتی روزانه ۳۰ روز اخیر', ['divisor' => $div, 'height' => 220, 'width' => 980, 'maxLabels' => 15]) ?></div>
  <?php endif; ?>
</section>
