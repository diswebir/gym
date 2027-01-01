<?php $modeLabel = ['none' => 'تعیین نشده', 'session' => 'به ازای هر جلسه', 'percent' => 'درصد از درآمد کلاس']; ?>
<div class="receipt-actions">
  <button type="button" class="btn btn-primary" data-print><?= icon('print') ?><span>چاپ صورت‌حساب</span></button>
  <a class="btn" href="<?= e(url('analytics', ['tab' => 'payroll', 'm' => Analytics::monthKey($from)])) ?>">بازگشت به حق‌الزحمه</a>
</div>
<article class="receipt statement" aria-labelledby="st-title">
  <header class="receipt-head">
    <div>
      <h1><?= e(APP_NAME) ?></h1>
      <?php if ($club['address'] !== ''): ?><p><?= e($club['address']) ?></p><?php endif; ?>
      <?php if ($club['phone'] !== ''): ?><p class="num">تلفن: <span dir="ltr"><?= efa($club['phone']) ?></span></p><?php endif; ?>
    </div>
    <div class="receipt-no">
      <span class="small">دوره</span>
      <strong><?= e(fa($label)) ?></strong>
      <span class="small num"><?= e(jdate_fa($from)) ?> تا <?= e(jdate_fa($to)) ?></span>
    </div>
  </header>
  <p class="receipt-title" id="st-title">صورت‌حساب حق‌الزحمه مربی</p>
  <dl class="receipt-facts">
    <div><dt>مربی</dt><dd><?= e($p['full_name']) ?></dd></div>
    <div><dt>روش محاسبه</dt><dd><?= e($modeLabel[$p['pay_mode']] ?? '') ?><?= $p['pay_mode'] === 'session' ? ' — ' . e(money($p['pay_rate'])) : ($p['pay_mode'] === 'percent' ? ' — ' . efa($p['pay_rate']) . '٪' : '') ?></dd></div>
    <div><dt>جلسه برگزارشده</dt><dd class="num"><?= efa($p['sessions']) ?></dd></div>
    <div><dt>حضور ثبت‌شده</dt><dd class="num"><?= efa($p['present']) ?></dd></div>
  </dl>
  <table>
    <caption class="sr-only">به تفکیک کلاس</caption>
    <thead><tr><th scope="col">کلاس</th><th scope="col" class="num">جلسه</th><th scope="col" class="num">حضور</th><th scope="col" class="amount">درآمد کلاس</th><th scope="col" class="amount">حق‌الزحمه</th></tr></thead>
    <tbody>
    <?php foreach ($p['classes'] as $c): ?>
      <tr><td><?= e($c['title']) ?></td><td class="num"><?= efa($c['sessions']) ?></td><td class="num"><?= efa($c['present']) ?></td><td class="amount"><?= e(amount_fa($c['revenue'])) ?></td><td class="amount"><?= e(amount_fa($c['pay'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="receipt-amount"><span>جمع قابل پرداخت</span><strong><?= e(money($p['pay'])) ?></strong></div>
  <p class="receipt-words">به حروف: <?= e(num_to_words_fa(currency_unit() === 'rial' ? $p['pay'] * 10 : $p['pay'])) ?> <?= e(currency_label()) ?></p>
  <?php if ($sessions): ?>
  <table class="statement-sessions">
    <caption>ریز جلسه‌ها</caption>
    <thead><tr><th scope="col">تاریخ</th><th scope="col">کلاس</th><th scope="col" class="num">حاضر / ثبت‌شده</th></tr></thead>
    <tbody><?php foreach ($sessions as $s): ?><tr><td class="num"><?= e(jdate_fa($s['session_date'])) ?></td><td><?= e($s['title']) ?></td><td class="num"><?= efa((int)$s['present']) ?> / <?= efa((int)$s['records']) ?></td></tr><?php endforeach; ?></tbody>
  </table>
  <?php endif; ?>
  <footer class="receipt-foot">
    <div class="receipt-sign">امضای مربی</div>
    <div class="receipt-sign">مهر و امضای باشگاه</div>
  </footer>
  <p class="receipt-note">جلسه برگزارشده = جلسه‌ای که حضور و غیاب آن ثبت شده است. این برگه با سامانه <?= e(APP_NAME) ?> تهیه شده است.</p>
</article>
