<?php $total = array_sum($stats); ?>
<section class="stat-grid" aria-label="خلاصه حضور">
  <div class="stat stat-ok"><span class="stat-label">حاضر</span><span class="stat-num num"><?= efa($stats['present']) ?></span></div>
  <div class="stat"><span class="stat-label">با تأخیر</span><span class="stat-num num"><?= efa($stats['late']) ?></span></div>
  <div class="stat<?= $stats['absent'] ? ' stat-alert' : '' ?>"><span class="stat-label">غایب</span><span class="stat-num num"><?= efa($stats['absent']) ?></span></div>
  <div class="stat"><span class="stat-label">غیبت موجه</span><span class="stat-num num"><?= efa($stats['excused']) ?></span></div>
</section>
<section class="panel" aria-labelledby="m-h">
  <header class="panel-head"><h2 id="m-h">حضور ماهانه <span class="panel-sub">شش ماه اخیر</span></h2>
    <div class="chart-legend"><span><i></i>حاضر</span><span><i class="alt"></i>کل جلسه‌های ثبت‌شده</span></div></header>
  <?php if (!$total): ?><div class="empty-inline"><?= icon('chart') ?><span>هنوز حضور و غیابی برای شما ثبت نشده است.</span></div>
  <?php else: ?><div class="chart-box"><?= Chart::bars($items, 'حضور ماهانه', ['height' => 200, 'maxLabels' => 6]) ?></div><?php endif; ?>
</section>
<section class="panel panel-flush" aria-labelledby="l-h">
  <header class="panel-head"><h2 id="l-h">سابقه جلسه‌ها</h2></header>
  <?php if (!$rows): ?><div class="empty-inline"><?= icon('attendance') ?><span>سابقه‌ای نیست.</span></div><?php else: ?>
  <div class="table-wrap"><table class="table responsive">
    <thead><tr><th scope="col">تاریخ</th><th scope="col">کلاس</th><th scope="col">وضعیت</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td class="primary num"><?= e(t('day.' . Jdate::weekdayIndex($r['session_date']))) ?> <?= e(jdate_fa($r['session_date'])) ?></td><td data-label="کلاس"><?= e($r['title']) ?></td>
        <td class="pin" data-label="وضعیت"><span class="badge badge-att-<?= e($r['status']) ?>"><?= e(t('att.' . $r['status'])) ?></span></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
