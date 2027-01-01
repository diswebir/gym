<?php
$todayIdx = Jdate::weekdayIndex(today_sql());
?>
<section class="week-agenda" aria-label="برنامه هفتگی کلاس‌های من">
  <?php for ($d = 0; $d < 7; $d++):
    $list = array_values(array_filter($classes, static fn($c) => (int)$c['days_mask'] & (1 << $d))); ?>
  <div class="agenda-day<?= $d === $todayIdx ? ' is-today' : '' ?><?= $list ? '' : ' is-empty' ?>">
    <h2 class="agenda-day-h"><?= e(t('day.' . $d)) ?><?php if ($d === $todayIdx): ?> <span class="chip">امروز</span><?php endif; ?></h2>
    <?php if (!$list): ?><p class="muted small">بدون کلاس</p><?php else: ?>
    <?php foreach ($list as $c): ?>
    <div class="agenda-item"><span class="num agenda-time"><?= e(time_fa($c['start_time'])) ?>–<?= e(time_fa($c['end_time'])) ?></span><strong><?= e($c['title']) ?></strong>
      <small class="muted"><?= e($c['sport_name']) ?><?= $c['coach_name'] ? ' · ' . e($c['coach_name']) : '' ?><?= $c['location'] ? ' · ' . e($c['location']) : '' ?></small></div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>
  <?php endfor; ?>
</section>

<section class="panel" aria-labelledby="next-h">
  <header class="panel-head"><h2 id="next-h">دو هفته آینده <span class="panel-sub">جلسه‌های تعطیل و تعطیلات باشگاه مشخص شده‌اند</span></h2></header>
  <?php if (!$upcoming): ?><div class="empty-inline"><?= icon('schedule') ?><span>جلسه‌ای در پیش نیست.</span></div><?php else: ?>
  <ol class="session-list">
    <?php foreach ($upcoming as $u): ?>
    <li class="<?= $u['cancelled'] !== null ? 'is-off' : '' ?>">
      <span class="session-date"><strong><?= e(t('day.' . Jdate::weekdayIndex($u['date']))) ?></strong><small class="num"><?= e(jdate_fa($u['date'])) ?></small></span>
      <span class="grow"><strong><?= e($u['class']['title']) ?></strong><small class="muted block num"><?= e(time_fa($u['class']['start_time'])) ?> تا <?= e(time_fa($u['class']['end_time'])) ?></small></span>
      <?php if ($u['cancelled'] !== null): ?><span class="badge badge-off" title="<?= e($u['cancelled']) ?>">تعطیل<?= $u['cancelled'] !== '' ? ': ' . e(mb_substr($u['cancelled'], 0, 30)) : '' ?></span><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>
