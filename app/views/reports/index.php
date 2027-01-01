<?php
$maxM = max(array_map(static fn($m) => max($m['income'], $m['billed']), $months)) ?: 1;
[$div, $unitWord] = Chart::moneyScale($maxM);
$curM = Jdate::parts(today_sql());
$items = [];
$yearIncome = 0;
$yearBilled = 0;
foreach ($months as $m) {
    $yearIncome += $m['income'];
    $yearBilled += $m['billed'];
    $items[] = ['label' => $m['short'], 'value' => $m['income'], 'value2' => $m['billed'], 'tip' => $m['label'],
        'tipValue' => 'دریافتی: ' . money($m['income']), 'tipExtra' => 'صادرشده: ' . money($m['billed']),
        'current' => $jy === $curM[0] && $m['month'] === $curM[1]];
}
$maxSport = max(array_map(static fn($r) => (int)$r['income'], $bySport) ?: [1]);
?>
<div class="toolbar">
  <form method="get" action="<?= e(url('')) ?>" class="filters" aria-label="انتخاب سال">
    <input type="hidden" name="r" value="reports">
    <label for="rp-year" class="small">سال</label>
    <select id="rp-year" name="year" data-autosubmit>
      <?php foreach ($years as $y): ?><option value="<?= (int)$y ?>"<?= selected($y, $jy) ?>><?= efa($y) ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
  </form>
  <a class="btn" href="<?= e(url('reports/csv', ['type' => 'monthly', 'year' => $jy])) ?>" download><?= icon('download') ?><span>خروجی ماهانه (CSV)</span></a>
</div>

<section class="panel" aria-labelledby="monthly-h">
  <header class="panel-head">
    <h2 id="monthly-h">درآمد ماهانه <?= efa($jy) ?> <span class="panel-sub">ارقام نمودار به <?= e($unitWord) ?></span></h2>
    <div class="chart-legend"><span><i></i>دریافتی</span><span><i class="alt"></i>صادرشده</span></div>
  </header>
  <div class="chart-box"><?= Chart::bars($items, 'درآمد ماهانه سال ' . fa((string)$jy), ['divisor' => $div, 'height' => 300, 'width' => 980]) ?></div>
  <div class="table-wrap">
    <table class="table responsive">
      <caption class="sr-only">جدول درآمد ماهانه</caption>
      <thead><tr><th scope="col">ماه</th><th scope="col" class="amount">دریافتی</th><th scope="col" class="amount">صادرشده</th><th scope="col" class="num">تعداد پرداخت</th></tr></thead>
      <tbody>
      <?php foreach ($months as $m): ?>
      <tr<?= ($m['income'] || $m['billed']) ? '' : ' class="is-muted"' ?>><td class="primary"><?= e(fa($m['label'])) ?></td><td class="amount" data-label="دریافتی"><?= e(amount_fa($m['income'])) ?></td><td class="amount" data-label="صادرشده"><?= e(amount_fa($m['billed'])) ?></td><td class="num" data-label="تعداد"><?= efa($m['count']) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
      <tfoot><tr><td>جمع سال (<?= e(currency_label()) ?>)</td><td class="amount"><?= e(amount_fa($yearIncome)) ?></td><td class="amount"><?= e(amount_fa($yearBilled)) ?></td><td></td></tr></tfoot>
    </table>
  </div>
</section>

<section class="panel" aria-labelledby="range-h">
  <header class="panel-head">
    <h2 id="range-h">درآمد به تفکیک رشته و کلاس</h2>
    <form method="get" action="<?= e(url('')) ?>" class="filters" aria-label="بازه گزارش">
      <input type="hidden" name="r" value="reports"><input type="hidden" name="year" value="<?= (int)$jy ?>">
      <label class="sr-only" for="rg-from">از</label><?= jdate_input('from', $fromJ, [], false, 'rg-from') ?>
      <span class="muted small">تا</span>
      <label class="sr-only" for="rg-to">تا</label><?= jdate_input('to', $toJ, [], false, 'rg-to') ?>
      <button class="btn btn-sm" type="submit">اعمال</button>
    </form>
  </header>
  <p class="muted small">جمع دریافتی این بازه: <strong class="num"><?= e(money($rangeTotal)) ?></strong><?php if ($credit > 0): ?> · از این مبلغ <span class="num"><?= e(money($credit)) ?></span> هنوز به بدهی‌ای تخصیص نیافته (پیش‌پرداخت).<?php endif; ?></p>
  <div class="grid-2">
    <div>
      <div class="panel-head"><h3 class="section-title">به تفکیک رشته</h3><a class="btn btn-sm btn-ghost" href="<?= e(url('reports/csv', ['type' => 'sport', 'from' => $fromJ, 'to' => $toJ])) ?>" download><?= icon('download') ?><span>CSV</span></a></div>
      <?php if (!$bySport): ?><div class="empty-inline"><?= icon('chart') ?><span>در این بازه درآمدی به کلاس‌ها تخصیص نیافته است.</span></div><?php else: ?>
      <ul class="list">
        <?php foreach ($bySport as $r): ?>
        <li class="list-row"><span class="grow"><strong><?= e($r['name']) ?></strong><?= pbar((int)$r['income'] * 100 / $maxSport) ?></span><span class="num"><?= e(amount_fa((int)$r['income'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
    <div>
      <div class="panel-head"><h3 class="section-title">به تفکیک کلاس</h3><a class="btn btn-sm btn-ghost" href="<?= e(url('reports/csv', ['type' => 'class', 'from' => $fromJ, 'to' => $toJ])) ?>" download><?= icon('download') ?><span>CSV</span></a></div>
      <?php if (!$byClass): ?><div class="empty-inline"><?= icon('chart') ?><span>داده‌ای برای این بازه نیست.</span></div><?php else: ?>
      <div class="table-wrap">
      <table class="table responsive">
        <caption class="sr-only">درآمد به تفکیک کلاس</caption>
        <thead><tr><th scope="col">کلاس</th><th scope="col">رشته</th><th scope="col" class="amount">دریافتی</th></tr></thead>
        <tbody>
        <?php foreach ($byClass as $r): ?>
        <tr><td class="primary"><?= e($r['title']) ?></td><td data-label="رشته"><?= e($r['sport'] ?? '—') ?></td><td class="amount" data-label="دریافتی"><?= e(amount_fa((int)$r['income'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>
