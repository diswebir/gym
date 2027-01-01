<?php
$next = null;
foreach ($upcoming as $u) { if ($u['cancelled'] === null) { $next = $u; break; } }
$attPct = (int)($att['total'] ?? 0) ? (int)round((int)$att['present'] * 100 / (int)$att['total']) : null;
$dayLabel = static function (string $d): string {
    $diff = (int)round((strtotime($d) - strtotime(today_sql())) / 86400);
    return $diff === 0 ? 'امروز' : ($diff === 1 ? 'فردا' : t('day.' . Jdate::weekdayIndex($d)));
};
?>
<section class="portal-hero" aria-labelledby="hero-h">
  <div>
    <p class="band-eyebrow" id="hero-h">سلام <?= e($me['first_name']) ?>، جلسه بعدی شما</p>
    <?php if ($next): ?>
      <?php $live = $next['date'] === today_sql() && $next['class']['start_time'] <= date('H:i:s'); ?>
      <p class="portal-hero-when"><?php if ($live): ?>همین حالا <span class="band-now">در حال برگزاری</span><?php else: ?><?= e($dayLabel($next['date'])) ?> <span class="num"><?= e(time_fa($next['class']['start_time'])) ?></span><?php endif; ?></p>
      <p class="portal-hero-what"><?= e($next['class']['title']) ?> <small><?= e($next['class']['sport_name']) ?><?= $next['class']['coach_name'] ? ' · مربی: ' . e($next['class']['coach_name']) : '' ?><?= $next['class']['location'] ? ' · ' . e($next['class']['location']) : '' ?></small></p>
      <p class="band-meta num"><?= e(jdate_long($next['date'])) ?> · تا <?= e(time_fa($next['class']['end_time'])) ?></p>
    <?php else: ?>
      <p class="portal-hero-when">جلسه‌ای در پیش نیست</p>
      <p class="band-meta">در حال حاضر در کلاس فعالی ثبت‌نام ندارید.</p>
    <?php endif; ?>
  </div>
  <?php $offSoon = array_values(array_filter($upcoming, static fn($u) => $u['cancelled'] !== null)); if ($offSoon): ?>
  <ul class="portal-hero-off" aria-label="جلسه‌های تعطیل پیش رو">
    <?php foreach (array_slice($offSoon, 0, 2) as $o): ?>
    <li><?= icon('off') ?><span><strong><?= e($o['class']['title']) ?></strong> · <?= e($dayLabel($o['date'])) ?> <span class="num"><?= e(jdate_fa($o['date'])) ?></span> تعطیل است<?= $o['cancelled'] !== '' ? ': ' . e($o['cancelled']) : '' ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>

<?php $plan = $plans[0] ?? null; $nStats = $plan ? 4 : 3; ?>
<section class="stat-grid portal-stats<?= $nStats % 2 ? ' is-odd' : '' ?>" aria-label="خلاصه من">
  <a class="stat<?= $balance > 0 ? ($overdue > 0 ? ' stat-alert' : '') : ' stat-ok' ?>" href="<?= e(url($balance > 0 && $payEnabled ? 'portal/pay' : 'portal/finance')) ?>">
    <span class="stat-label"><?= $balance > 0 ? 'مانده شهریه' : ($balance < 0 ? 'اعتبار شما' : 'شهریه') ?></span>
    <span class="stat-num num"><?= $balance === 0 ? 'تسویه' : e(amount_fa(abs($balance))) ?><?php if ($balance !== 0): ?> <small class="unit-sm"><?= e(currency_label()) ?></small><?php endif; ?></span>
    <?php if ($overdue > 0): ?><span class="stat-label text-danger num"><?= e(money($overdue)) ?> از سررسید گذشته</span><?php endif; ?>
    <?php if ($balance > 0 && $payEnabled): ?><span class="stat-action"><?= icon('lock') ?>پرداخت آنلاین</span><?php endif; ?>
  </a>
  <?php if ($plan): ?>
  <a class="stat<?= $plan['expiring'] ? ' stat-warn' : '' ?>" href="#plans-h">
    <span class="stat-label">اشتراک: <?= e($plan['title']) ?></span>
    <span class="stat-num num"><?= $plan['kind'] === 'sessions' ? efa((int)$plan['remaining']) . ' <small class="unit-sm">جلسه مانده</small>' : efa(Membership::daysLeft($plan)) . ' <small class="unit-sm">روز مانده</small>' ?></span>
    <span class="stat-label num">تا <?= e(jdate_fa($plan['end_date'])) ?></span>
  </a>
  <?php endif; ?>
  <a class="stat" href="<?= e(url('portal/attendance')) ?>">
    <span class="stat-label">حضور ۳۰ روز اخیر</span>
    <span class="stat-num num"><?= $attPct === null ? '—' : efa($attPct) . '٪' ?></span>
    <span class="stat-label num"><?= efa((int)($att['present'] ?? 0)) ?> جلسه از <?= efa((int)($att['total'] ?? 0)) ?></span>
  </a>
  <a class="stat" href="<?= e(url('portal/progress')) ?>">
    <span class="stat-label">آخرین ارزیابی</span>
    <?php if ($last): ?>
      <span class="stat-num num"><?= $last['weight'] !== null ? efa(rtrim(rtrim((string)$last['weight'], '0'), '.')) . ' <small class="unit-sm">کیلو</small>' : ($last['score'] !== null ? efa($last['score']) . ' <small class="unit-sm">امتیاز</small>' : efa(rtrim(rtrim((string)$last['metric_value'], '0'), '.'))) ?></span>
      <span class="stat-label num"><?= e(jdate_fa($last['assessed_on'])) ?></span>
    <?php else: ?><span class="stat-num">—</span><span class="stat-label">هنوز ثبت نشده</span><?php endif; ?>
  </a>
</section>

<div class="grid-2 grid-wide-first">
  <section class="panel" aria-labelledby="up-h">
    <header class="panel-head"><h2 id="up-h">جلسه‌های پیش رو</h2><a class="link" href="<?= e(url('portal/schedule')) ?>">برنامه کامل</a></header>
    <?php if (!$upcoming): ?><div class="empty-inline"><?= icon('schedule') ?><span>جلسه‌ای در سه هفته آینده نیست.</span></div><?php else: ?>
    <ol class="session-list">
      <?php foreach ($upcoming as $u): ?>
      <li class="<?= $u['cancelled'] !== null ? 'is-off' : '' ?>">
        <span class="session-date"><strong><?= e($dayLabel($u['date'])) ?></strong><small class="num"><?= e(jdate_fa($u['date'])) ?></small></span>
        <span class="grow"><strong><?= e($u['class']['title']) ?></strong><small class="muted block num"><?= e(time_fa($u['class']['start_time'])) ?> تا <?= e(time_fa($u['class']['end_time'])) ?><?= $u['class']['location'] ? ' · ' . e($u['class']['location']) : '' ?></small></span>
        <?php if ($u['cancelled'] !== null): ?><span class="badge badge-off">تعطیل</span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </section>
  <section class="panel" aria-labelledby="cls-h">
    <?php if ($plans): ?>
    <header class="panel-head"><h2 id="plans-h">اشتراک‌های من</h2></header>
    <ul class="list"><?php foreach ($plans as $m): ?><li class="list-row"><?= partial('membership_line', ['m' => $m]) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <header class="panel-head"><h2 id="cls-h">کلاس‌های من</h2></header>
    <?php if (!$classes): ?><div class="empty-inline"><?= icon('classes') ?><span>ثبت‌نام فعالی ندارید.</span></div><?php else: ?>
    <ul class="list">
      <?php foreach ($classes as $c): ?>
      <li class="list-row"><span class="grow"><strong><?= e($c['title']) ?></strong>
        <small class="muted block"><?= e($c['sport_name']) ?> · <?= e(days_label((int)$c['days_mask'])) ?></small>
        <small class="muted block num">تا <?= $c['end_date'] ? e(jdate_fa($c['end_date'])) : 'پایان دستی' ?></small></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>
