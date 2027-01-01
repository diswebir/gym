<?php
$tabs = ['attendance' => ['حضور و غیاب', 'attendance'], 'members' => ['ورزشکاران فعال و ریزش', 'athletes'], 'revenue' => ['درآمد به تفکیک', 'reports'], 'payroll' => ['حق‌الزحمه مربیان', 'payroll']];
$monthly = in_array($tab, ['attendance', 'revenue', 'payroll'], true);
$modeLabel = ['none' => 'تعیین نشده', 'session' => 'به ازای هر جلسه', 'percent' => 'درصد از درآمد کلاس'];
?>
<nav class="tabs" aria-label="بخش‌های گزارش">
  <?php foreach ($tabs as $k => [$l, $ic]): ?>
  <a class="tab" href="<?= e(url('analytics', ['tab' => $k, 'm' => $mkey])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= icon($ic) ?><?= e($l) ?></a>
  <?php endforeach; ?>
</nav>

<div class="toolbar">
  <?php if ($monthly): ?>
  <form method="get" action="<?= e(url('')) ?>" class="filters" aria-label="انتخاب ماه">
    <input type="hidden" name="r" value="analytics"><input type="hidden" name="tab" value="<?= e($tab) ?>">
    <label for="an-m" class="small">ماه</label>
    <select id="an-m" name="m" data-autosubmit>
      <?php foreach ($months as [$s, $e2, $l]): $k = Analytics::monthKey($s); ?><option value="<?= e($k) ?>"<?= selected($k, $mkey) ?>><?= e(fa($l)) ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
  </form>
  <?php else: ?><p class="muted small">۱۲ ماه اخیر (شمسی)</p><?php endif; ?>
  <div class="btn-row">
    <?php if ($tab === 'attendance'): ?>
      <a class="btn" href="<?= e(url('analytics/csv', ['type' => 'attendance', 'm' => $mkey])) ?>" download><?= icon('download') ?><span>CSV کلاس‌ها</span></a>
      <a class="btn" href="<?= e(url('analytics/csv', ['type' => 'coaches', 'm' => $mkey])) ?>" download><?= icon('download') ?><span>CSV مربیان</span></a>
    <?php else: ?>
      <a class="btn" href="<?= e(url('analytics/csv', ['type' => $tab, 'm' => $mkey])) ?>" download><?= icon('download') ?><span>خروجی CSV</span></a>
    <?php endif; ?>
  </div>
</div>

<?php if ($tab === 'attendance'): ?>
  <?php
  $tot = ['sessions' => 0, 'records' => 0, 'present' => 0];
  foreach ($byClass as $r) { $tot['sessions'] += $r['sessions']; $tot['records'] += $r['records']; $tot['present'] += $r['present']; }
  $rate = $tot['records'] ? (int)round($tot['present'] * 100 / $tot['records']) : null;
  $items = [];
  foreach (array_filter($byClass, static fn($r) => $r['records'] > 0) as $r) {
      $items[] = ['label' => mb_substr($r['title'], 0, 12), 'value' => $r['rate'], 'tip' => $r['title'], 'tipValue' => fa((string)$r['rate']) . '٪ حضور', 'tipExtra' => fa((string)$r['sessions']) . ' جلسه'];
  }
  ?>
  <section class="kpi-strip" aria-label="خلاصه <?= e(fa($label)) ?>">
    <div class="kpi"><span class="kpi-label">نرخ حضور باشگاه</span><span class="kpi-value num"><?= $rate === null ? '—' : efa($rate) . '٪' ?></span><span class="kpi-meta"><?= e(fa($label)) ?></span></div>
    <div class="kpi"><span class="kpi-label">جلسه برگزارشده</span><span class="kpi-value num"><?= efa($tot['sessions']) ?></span><span class="kpi-meta">جلسه‌هایی که حضور ثبت شده</span></div>
    <div class="kpi"><span class="kpi-label">حضور ثبت‌شده</span><span class="kpi-value num"><?= efa($tot['present']) ?></span><span class="kpi-meta num">از <?= efa($tot['records']) ?> رکورد</span></div>
  </section>
  <?php if ($items): ?>
  <section class="panel" aria-labelledby="ar-h"><header class="panel-head"><h2 id="ar-h">نرخ حضور به تفکیک کلاس <span class="panel-sub">درصد</span></h2></header>
    <div class="chart-box"><?= Chart::bars($items, 'نرخ حضور به تفکیک کلاس', ['height' => 240, 'width' => 980]) ?></div></section>
  <?php endif; ?>
  <div class="grid-2 grid-wide-first">
    <section class="panel panel-flush" aria-labelledby="ac-h">
      <header class="panel-head"><h2 id="ac-h">کلاس‌ها</h2></header>
      <?php if (!$byClass): ?><div class="empty-inline"><?= icon('chart') ?><span>داده‌ای نیست.</span></div><?php else: ?>
      <div class="table-wrap"><table class="table responsive">
        <thead><tr><th scope="col">کلاس</th><th scope="col">مربی</th><th scope="col" class="num">جلسه</th><th scope="col" class="num">حاضر / کل</th><th scope="col">نرخ حضور</th></tr></thead>
        <tbody><?php foreach ($byClass as $r): ?>
        <tr<?= $r['records'] ? '' : ' class="is-muted"' ?>><td class="primary"><?= e($r['title']) ?><span class="cell-sub"><?= e($r['sport_name']) ?></span></td><td data-label="مربی"><?= e($r['coach_name'] ?? '—') ?></td>
          <td class="num" data-label="جلسه"><?= efa($r['sessions']) ?></td><td class="num" data-label="حاضر / کل"><?= efa($r['present']) ?> / <?= efa($r['records']) ?></td>
          <td data-label="نرخ"><?php if ($r['rate'] !== null): ?><span class="rate"><?= pbar((float)$r['rate'], $r['rate'] >= 75 ? 'ok' : ($r['rate'] >= 50 ? 'warn' : 'danger'), 'نرخ حضور') ?><span class="num"><?= efa($r['rate']) ?>٪</span></span><?php else: ?>—<?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
      <?php endif; ?>
    </section>
    <section class="panel panel-flush" aria-labelledby="aco-h">
      <header class="panel-head"><h2 id="aco-h">مربیان</h2></header>
      <?php if (!$byCoach): ?><div class="empty-inline"><?= icon('coaches') ?><span>داده‌ای نیست.</span></div><?php else: ?>
      <ul class="list"><?php foreach ($byCoach as $c): ?>
        <li class="list-row"><span class="grow"><strong><?= e($c['coach_name']) ?></strong><small class="muted block num"><?= efa($c['classes']) ?> کلاس · <?= efa($c['sessions']) ?> جلسه · <?= efa($c['present']) ?> حضور</small>
          <?= $c['rate'] !== null ? pbar((float)$c['rate'], $c['rate'] >= 75 ? 'ok' : 'warn', 'نرخ حضور') : '' ?></span><span class="num"><?= $c['rate'] === null ? '—' : efa($c['rate']) . '٪' ?></span></li>
      <?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
  </div>

<?php elseif ($tab === 'members'): ?>
  <?php
  $last = end($members) ?: ['active' => 0, 'new' => 0, 'churned' => 0];
  $prev = count($members) > 1 ? $members[count($members) - 2] : null;
  $items = array_map(static fn($m) => ['label' => explode(' ', $m['label'])[0], 'value' => $m['active'], 'value2' => $m['new'], 'tip' => $m['label'],
      'tipValue' => fa((string)$m['active']) . ' فعال', 'tipExtra' => fa((string)$m['new']) . ' جدید · ' . fa((string)$m['churned']) . ' ریزش', 'current' => $m['current']], $members);
  ?>
  <section class="kpi-strip" aria-label="این ماه">
    <div class="kpi"><span class="kpi-label">ورزشکار فعال این ماه</span><span class="kpi-value num"><?= efa($last['active']) ?></span><span class="kpi-meta num"><?= $prev ? 'ماه قبل: ' . efa($prev['active']) : '' ?></span></div>
    <div class="kpi"><span class="kpi-label">ثبت‌نام جدید</span><span class="kpi-value num"><?= efa($last['new']) ?></span><span class="kpi-meta">پرونده‌های ساخته‌شده در این ماه</span></div>
    <div class="kpi<?= $last['churned'] > 0 ? ' kpi-alert' : '' ?>"><span class="kpi-label">ریزش</span><span class="kpi-value num"><?= efa($last['churned']) ?></span><span class="kpi-meta">ماه قبل فعال، این ماه نه</span></div>
  </section>
  <section class="panel" aria-labelledby="mt-h">
    <header class="panel-head"><h2 id="mt-h">روند ۱۲ ماهه</h2><div class="chart-legend"><span><i></i>فعال</span><span><i class="alt"></i>ثبت‌نام جدید</span></div></header>
    <div class="chart-box"><?= Chart::bars($items, 'ورزشکاران فعال و ثبت‌نام جدید در ۱۲ ماه اخیر', ['height' => 260, 'width' => 980]) ?></div>
    <div class="table-wrap"><table class="table responsive">
      <thead><tr><th scope="col">ماه</th><th scope="col" class="num">فعال</th><th scope="col" class="num">جدید</th><th scope="col" class="num">ریزش</th></tr></thead>
      <tbody><?php foreach (array_reverse($members) as $m): ?><tr><td class="primary"><?= e(fa($m['label'])) ?></td><td class="num" data-label="فعال"><?= efa($m['active']) ?></td><td class="num" data-label="جدید"><?= efa($m['new']) ?></td><td class="num<?= $m['churned'] ? ' text-danger' : '' ?>" data-label="ریزش"><?= efa($m['churned']) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="hint">«فعال» یعنی در آن ماه ثبت‌نام کلاس یا اشتراک معتبر داشته یا حضور/ورودی برایش ثبت شده است.</p>
  </section>

<?php elseif ($tab === 'revenue'): ?>
  <?php
  $srcLabel = ['class' => 'کلاس', 'plan' => 'اشتراک', 'other' => 'سایر'];
  $max = max(array_map(static fn($r) => $r['amount'], $revenue['rows']) ?: [1]);
  $tmax = max(array_map(static fn($t) => $t['received'], $trend) ?: [1]) ?: 1;
  [$div, $unitWord] = Chart::moneyScale($tmax);
  $items = array_map(static fn($t) => ['label' => explode(' ', $t['label'])[0], 'value' => $t['received'], 'value2' => $t['plan'], 'tip' => $t['label'],
      'tipValue' => 'دریافتی: ' . money($t['received']), 'tipExtra' => 'کلاس: ' . money($t['class']) . ' · اشتراک: ' . money($t['plan'])], $trend);
  $bySrc = ['class' => 0, 'plan' => 0, 'other' => 0];
  foreach ($revenue['rows'] as $r) { $bySrc[$r['src']] += $r['amount']; }
  ?>
  <section class="kpi-strip" aria-label="درآمد <?= e(fa($label)) ?>">
    <div class="kpi"><span class="kpi-label">دریافتی <?= e(fa($label)) ?></span><span class="kpi-value num"><?= e(amount_fa($revenue['received'])) ?> <small><?= e(currency_label()) ?></small></span><span class="kpi-meta num">آنلاین: <?= e(money($revenue['online'])) ?></span></div>
    <div class="kpi"><span class="kpi-label">کلاس‌ها</span><span class="kpi-value num"><?= e(amount_fa($bySrc['class'])) ?></span><span class="kpi-meta">شهریه تخصیص‌یافته</span></div>
    <div class="kpi"><span class="kpi-label">اشتراک‌ها و بسته‌ها</span><span class="kpi-value num"><?= e(amount_fa($bySrc['plan'])) ?></span><span class="kpi-meta num">سایر: <?= e(money($bySrc['other'])) ?> · پیش‌پرداخت: <?= e(money($revenue['credit'])) ?></span></div>
  </section>
  <div class="grid-2 grid-wide-first">
    <section class="panel panel-flush" aria-labelledby="rv-h">
      <header class="panel-head"><h2 id="rv-h">به تفکیک کلاس و اشتراک</h2></header>
      <?php if (!$revenue['rows']): ?><div class="empty-inline"><?= icon('reports') ?><span>در این ماه درآمدی ثبت نشده است.</span></div><?php else: ?>
      <ul class="list"><?php foreach ($revenue['rows'] as $r): ?>
        <li class="list-row"><span class="grow"><strong><?= e($r['name']) ?></strong> <span class="chip"><?= e($srcLabel[$r['src']]) ?></span><?= pbar($r['amount'] * 100 / $max, $r['src'] === 'plan' ? 'lime' : '', 'سهم') ?></span>
          <span class="num"><?= e(amount_fa($r['amount'])) ?><small class="muted block"><?= efa($r['payers']) ?> نفر</small></span></li>
      <?php endforeach; ?></ul>
      <?php endif; ?>
    </section>
    <section class="panel" aria-labelledby="rt-h">
      <header class="panel-head"><h2 id="rt-h">۶ ماه اخیر <span class="panel-sub">به <?= e($unitWord) ?></span></h2><div class="chart-legend"><span><i></i>کل دریافتی</span><span><i class="alt"></i>اشتراک‌ها</span></div></header>
      <div class="chart-box"><?= Chart::bars($items, 'درآمد شش ماه اخیر', ['divisor' => $div, 'height' => 260, 'width' => 560]) ?></div>
    </section>
  </div>

<?php else: ?>
  <?php $totalPay = array_sum(array_column($payroll, 'pay')); ?>
  <section class="kpi-strip" aria-label="حق‌الزحمه <?= e(fa($label)) ?>">
    <div class="kpi"><span class="kpi-label">جمع حق‌الزحمه <?= e(fa($label)) ?></span><span class="kpi-value num"><?= e(amount_fa($totalPay)) ?> <small><?= e(currency_label()) ?></small></span><span class="kpi-meta num"><?= efa(count($payroll)) ?> مربی</span></div>
    <div class="kpi"><span class="kpi-label">جلسه برگزارشده</span><span class="kpi-value num"><?= efa(array_sum(array_column($payroll, 'sessions'))) ?></span><span class="kpi-meta">جلسه‌هایی که حضور ثبت شده</span></div>
    <div class="kpi"><span class="kpi-label">درآمد کلاس‌های مربیان</span><span class="kpi-value num"><?= e(amount_fa(array_sum(array_column($payroll, 'revenue')))) ?></span><span class="kpi-meta">پایه محاسبه درصدی</span></div>
  </section>
  <section class="panel panel-flush" aria-labelledby="py-h">
    <header class="panel-head"><h2 id="py-h">حق‌الزحمه مربیان <span class="panel-sub"><?= e(fa($label)) ?></span></h2><a class="link" href="<?= e(url('coaches')) ?>">تنظیم نرخ مربیان</a></header>
    <?php if (!$payroll): ?><div class="empty-inline"><?= icon('coaches') ?><span>مربی‌ای تعریف نشده است.</span></div><?php else: ?>
    <div class="table-wrap"><table class="table responsive">
      <thead><tr><th scope="col">مربی</th><th scope="col">روش محاسبه</th><th scope="col" class="num">جلسه</th><th scope="col" class="num">حضور</th><th scope="col" class="amount">درآمد کلاس‌ها</th><th scope="col" class="amount">حق‌الزحمه</th><th scope="col"><span class="sr-only">صورت‌حساب</span></th></tr></thead>
      <tbody><?php foreach ($payroll as $p): ?>
      <tr<?= $p['pay_mode'] === 'none' ? ' class="is-muted"' : '' ?>>
        <td class="primary"><?= e($p['full_name']) ?><span class="cell-sub num"><?= efa(count($p['classes'])) ?> کلاس</span></td>
        <td data-label="روش"><?= e($modeLabel[$p['pay_mode']] ?? '') ?><?php if ($p['pay_mode'] === 'session'): ?><span class="cell-sub num"><?= e(money($p['pay_rate'])) ?> هر جلسه</span><?php elseif ($p['pay_mode'] === 'percent'): ?><span class="cell-sub num"><?= efa($p['pay_rate']) ?>٪</span><?php endif; ?></td>
        <td class="num" data-label="جلسه"><?= efa($p['sessions']) ?></td>
        <td class="num" data-label="حضور"><?= efa($p['present']) ?></td>
        <td class="amount" data-label="درآمد"><?= e(amount_fa($p['revenue'])) ?></td>
        <td class="amount" data-label="حق‌الزحمه"><strong><?= e(amount_fa($p['pay'])) ?></strong></td>
        <td class="pin"><a class="btn btn-sm" href="<?= e(url('analytics/statement', ['coach' => $p['coach_id'], 'm' => $mkey])) ?>" target="_blank" rel="noopener"><?= icon('print') ?><span>صورت‌حساب</span></a></td>
      </tr>
      <?php endforeach; ?></tbody>
      <tfoot><tr><td colspan="5">جمع (<?= e(currency_label()) ?>)</td><td class="amount"><?= e(amount_fa($totalPay)) ?></td><td></td></tr></tfoot>
    </table></div>
    <?php endif; ?>
  </section>
  <p class="hint">جلسه برگزارشده = جلسه‌ای از کلاس مربی که برایش حضور و غیاب ثبت شده است. در روش درصدی، مبنا درآمد تخصیص‌یافته به شهریه کلاس‌های مربی با تاریخ پرداخت در همین ماه است.</p>
<?php endif; ?>
