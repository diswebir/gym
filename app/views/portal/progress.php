<?php if ($levels): ?>
<section class="chips-row" aria-label="رشته‌ها و سطح">
  <?php foreach ($levels as $l): ?><span class="level-chip"><strong><?= e($l['name']) ?></strong><?= $l['level'] ? ' · ' . e($l['level']) : '' ?><?= $l['started_on'] ? ' <small class="num">از ' . e(jdate_fa($l['started_on'])) . '</small>' : '' ?></span><?php endforeach; ?>
</section>
<?php endif; ?>
<section class="panel" aria-labelledby="ch-h">
  <header class="panel-head"><h2 id="ch-h">نمودار پیشرفت</h2></header>
  <?php if (!$series): ?>
    <div class="empty-inline"><?= icon('chart') ?><span>مربی شما هنوز ارزیابی عددی ثبت نکرده است. پس از اولین ارزیابی، نمودارها این‌جا نمایش داده می‌شوند.</span></div>
  <?php else: ?>
  <div class="chart-grid">
    <?php foreach ($series as $label => $pts): $first = $pts[0][1]; $lastV = $pts[count($pts) - 1][1]; $diff = $lastV - $first; ?>
    <figure class="chart-card">
      <figcaption><strong><?= e($label) ?></strong>
        <span class="num">آخرین: <?= efa(rtrim(rtrim(number_format($lastV, 2, '.', ''), '0'), '.')) ?></span>
        <?php if (count($pts) > 1): ?><span class="delta num <?= $diff > 0 ? 'up' : ($diff < 0 ? 'down' : '') ?>"><?= $diff > 0 ? '+' : '' ?><?= efa(rtrim(rtrim(number_format($diff, 2, '.', ''), '0'), '.') ?: '0') ?></span><?php endif; ?></figcaption>
      <?= Chart::line($pts, $label) ?>
    </figure>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<?php if ($rows): ?>
<section class="panel panel-flush" aria-labelledby="as-h">
  <header class="panel-head"><h2 id="as-h">ارزیابی‌ها</h2></header>
  <div class="table-wrap"><table class="table responsive">
    <thead><tr><th scope="col">تاریخ</th><th scope="col">رشته</th><th scope="col" class="num">وزن</th><th scope="col">شاخص</th><th scope="col" class="num">امتیاز</th><th scope="col">یادداشت مربی</th></tr></thead>
    <tbody><?php foreach ($rows as $m): ?>
    <tr><td class="primary num"><?= e(jdate_fa($m['assessed_on'])) ?></td><td data-label="رشته"><?= e($m['sport_name'] ?? '—') ?></td>
      <td class="num" data-label="وزن"><?= $m['weight'] !== null ? efa(rtrim(rtrim((string)$m['weight'], '0'), '.')) : '—' ?></td>
      <td data-label="شاخص"><?= $m['metric_name'] ? e($m['metric_name']) . ': <span class="num">' . efa(rtrim(rtrim((string)$m['metric_value'], '0'), '.')) . '</span>' : '—' ?></td>
      <td class="num" data-label="امتیاز"><?= $m['score'] !== null ? efa($m['score']) : '—' ?></td>
      <td data-label="یادداشت"><?= $m['notes'] ? e($m['notes']) : '—' ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
</section>
<?php endif; ?>
