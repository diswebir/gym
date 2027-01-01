<?php
$now = date('H:i:s');
$marked = 0;
$nOff = 0;
foreach ($todayClasses as $c) {
    if ($c['cancelled'] !== null) {
        $nOff++;
    } elseif ((int)$c['marked'] > 0) {
        $marked++;
    }
}
$nToday = count($todayClasses) - $nOff;
$attMax = 0;
foreach ($attTrend as $t) {
    $attMax = max($attMax, $t[2]);
}
$trendItems = [];
foreach ($attTrend as [$d, $pr, $tot]) {
    $trendItems[] = [
        'label' => fa((string)Jdate::parts($d)[2]),
        'value' => $pr, 'value2' => $tot,
        'tip' => t('day.' . Jdate::weekdayIndex($d)) . ' ' . fa(Jdate::longFromSql($d)),
        'tipValue' => $tot ? fa((string)$pr) . ' حاضر از ' . fa((string)$tot) : 'بدون جلسه ثبت‌شده',
        'current' => $d === today_sql(),
    ];
}
?>
<?php if ($noCoachLink): ?>
<div class="flash flash-info" role="status">حساب شما هنوز به پروفایل مربی وصل نشده است. از مدیر باشگاه بخواهید آن را تنظیم کند.</div>
<?php endif; ?>
<?php if (!empty($noMobile)): ?>
<div class="flash flash-info" role="status" data-nomobile="<?= (int)$noMobile ?>"><?= efa($noMobile) ?> ورزشکار فعال شماره موبایل ندارد. <a href="<?= e(url('athletes', ['status' => 'nomobile'])) ?>">فهرست بدون موبایل</a></div>
<?php endif; ?>

<section class="today-band" aria-labelledby="band-h">
  <div>
    <p class="band-eyebrow" id="band-h">برنامه امروز</p>
    <p class="band-date"><?= e(t('day.' . $todayIdx)) ?></p>
    <p class="band-meta num"><?= e(jdate_long(today_sql())) ?> · <?= $nToday ? efa($nToday) . ' کلاس' : 'بدون کلاس' ?><?= $nOff ? ' · ' . efa($nOff) . ' تعطیل' : '' ?></p>
    <?php if ($nToday): ?>
    <div class="band-progress">
      <?= pbar($marked * 100 / $nToday, 'lime', 'حضور ثبت‌شده برای ' . fa((string)$marked) . ' از ' . fa((string)$nToday) . ' کلاس') ?>
      <small class="num">حضور و غیاب <?= efa($marked) ?> از <?= efa($nToday) ?> کلاس ثبت شده</small>
    </div>
    <?php endif; ?>
  </div>
  <?php if (!$todayClasses): ?>
  <div class="band-empty"><p>امروز کلاسی برنامه‌ریزی نشده است.<br><a class="link" href="<?= e(url('schedule')) ?>">مشاهده برنامه هفتگی</a></p></div>
  <?php else: ?>
  <ol class="band-classes" aria-label="کلاس‌های امروز به ترتیب ساعت">
    <?php foreach ($todayClasses as $c):
      $isNow = $now >= $c['start_time'] && $now < $c['end_time'];
      $isDone = $now >= $c['end_time'];
      $done = (int)$c['marked'] > 0;
      $off = $c['cancelled'] !== null; ?>
    <li class="band-class<?= $isNow && !$off ? ' is-now' : '' ?><?= ($isDone && $done) || $off ? ' is-done' : '' ?><?= $off ? ' is-off' : '' ?>">
      <p class="band-class-time num"><?= e(time_fa($c['start_time'])) ?> <small>تا <?= e(time_fa($c['end_time'])) ?></small></p>
      <?php if ($off): ?><span class="band-off">تعطیل: <?= e($c['cancelled']) ?></span><?php elseif ($isNow): ?><span class="band-now">در حال برگزاری</span><?php endif; ?>
      <a class="title" href="<?= e(url('classes/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a>
      <p><?= e($c['sport_name']) ?><?= $c['coach_name'] ? ' · ' . e($c['coach_name']) : '' ?> · <span class="num"><?= efa($c['enrolled']) ?>/<?= efa($c['capacity']) ?></span></p>
      <?php if (!$off): ?>
      <a class="btn btn-sm<?= $done ? '' : ' btn-accent' ?>" href="<?= e(url('attendance', ['class' => $c['id']])) ?>">
        <?= $done ? icon('check') . '<span>ثبت شد (' . efa($c['marked']) . ')</span>' : icon('attendance') . '<span>ثبت حضور</span>' ?>
      </a>
      <?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>

<?php if ($admin && $finance):
  $inc = $finance['month_income']; $prev = $finance['prev_income'];
  $delta = $prev > 0 ? (int)round(($inc - $prev) * 100 / $prev) : null;
  $sparkVals = array_map(static fn($x) => $x[1], $finance['daily']); ?>
<section class="kpi-strip" aria-label="شاخص‌های کلیدی">
  <a class="kpi" href="<?= e(url('athletes')) ?>">
    <span class="kpi-label"><?= icon('athletes') ?>ورزشکار فعال</span>
    <span class="kpi-value"><?= efa(number_format($stats['athletes'], 0, '.', '٬')) ?></span>
    <span class="kpi-meta num"><?= efa($stats['enrollments']) ?> ثبت‌نام جاری در <?= efa($stats['classes']) ?> کلاس</span>
  </a>
  <a class="kpi" href="<?= e(url('finance/payments')) ?>">
    <span class="kpi-label"><?= icon('wallet') ?>دریافتی <?= e(fa($finance['month_label'])) ?></span>
    <span class="kpi-value"><?= e(amount_fa($inc)) ?><small><?= e(currency_label()) ?></small></span>
    <span class="kpi-meta">
      <?php if ($delta !== null): ?><span class="trend <?= $delta > 0 ? 'trend-up' : ($delta < 0 ? 'trend-down' : 'trend-flat') ?>"><?= $delta > 0 ? '▲' : ($delta < 0 ? '▼' : '') ?> <?= efa(abs($delta)) ?>٪</span> نسبت به ماه قبل
      <?php else: ?>ماه قبل: <?= e(amount_fa($prev)) ?><?php endif; ?>
    </span>
    <?= Chart::spark($sparkVals, 'روند دریافتی ۳۰ روز اخیر') ?>
  </a>
  <a class="kpi" href="<?= e(url('athletes', ['status' => 'debtors'])) ?>">
    <span class="kpi-label"><?= icon('receipt') ?>مانده مطالبات</span>
    <span class="kpi-value"><?= e(amount_fa($finance['outstanding'])) ?><small><?= e(currency_label()) ?></small></span>
    <span class="kpi-meta">کل بدهی باز ورزشکاران</span>
  </a>
  <a class="kpi<?= $finance['overdue_count'] > 0 ? ' kpi-alert' : '' ?>" href="<?= e(url('finance')) ?>#debtors-h">
    <span class="kpi-label"><?= icon('alert') ?>بدهی معوق</span>
    <span class="kpi-value"><?= efa($finance['overdue_count']) ?><small>نفر</small></span>
    <span class="kpi-meta num"><?= $finance['overdue_amount'] > 0 ? e(money($finance['overdue_amount'])) . ' از سررسید گذشته' : 'هیچ بدهی معوقی نیست' ?></span>
  </a>
</section>
<?php else: ?>
<section class="kpi-strip" aria-label="آمار کلاس‌های من">
  <a class="kpi" href="<?= e(url('classes')) ?>"><span class="kpi-label"><?= icon('classes') ?>کلاس‌های من</span><span class="kpi-value"><?= efa($stats['classes']) ?></span></a>
  <a class="kpi" href="<?= e(url('athletes')) ?>"><span class="kpi-label"><?= icon('athletes') ?>ورزشکاران من</span><span class="kpi-value"><?= efa($stats['athletes']) ?></span></a>
  <div class="kpi"><span class="kpi-label"><?= icon('enrollments') ?>ثبت‌نام جاری</span><span class="kpi-value"><?= efa($stats['enrollments']) ?></span></div>
  <div class="kpi"><span class="kpi-label"><?= icon('attendance') ?>نرخ حضور ۱۴ روز</span><span class="kpi-value"><?= $attRate === null ? '—' : efa($attRate) . '٪' ?></span></div>
</section>
<?php endif; ?>

<div class="grid-2 grid-wide-first">
  <section class="panel" aria-labelledby="att-h">
    <header class="panel-head">
      <h2 id="att-h">روند حضور <span class="panel-sub">۱۴ روز اخیر</span></h2>
      <div class="chart-legend"><span><i></i>حاضر</span><span><i class="alt"></i>کل ثبت‌شده</span><?php if ($attRate !== null): ?><strong class="num">نرخ حضور <?= efa($attRate) ?>٪</strong><?php endif; ?></div>
    </header>
    <?php if ($attMax === 0): ?>
      <div class="empty-inline"><?= icon('chart') ?><span>در دو هفته اخیر حضور و غیابی ثبت نشده است. با ثبت حضور کلاس‌ها، روند این‌جا نمایش داده می‌شود.</span></div>
    <?php else: ?>
      <div class="chart-box"><?= Chart::bars($trendItems, 'روند حضور ۱۴ روز اخیر', ['height' => 220, 'maxLabels' => 14]) ?></div>
    <?php endif; ?>
  </section>

  <?php if ($admin && $finance): ?>
  <section class="panel" aria-labelledby="debt-h">
    <header class="panel-head">
      <h2 id="debt-h">بیشترین بدهی</h2>
      <a class="link" href="<?= e(url('finance')) ?>">همه بدهکاران</a>
    </header>
    <?php if (!$finance['debtors']): ?>
      <div class="empty-inline"><?= icon('check') ?><span>همه حساب‌ها تسویه است.</span></div>
    <?php else: ?>
    <div>
      <?php foreach ($finance['debtors'] as $d): ?>
      <div class="debtor">
        <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($d['first_name'])) ?></span>
        <span class="grow"><a class="name" href="<?= e(url('athletes/show', ['id' => $d['id'], 'tab' => 'finance'])) ?>"><?= e($d['first_name'] . ' ' . $d['last_name']) ?></a>
          <?php if ($d['mobile']): ?><small class="muted block num" dir="ltr"><?= efa($d['mobile']) ?></small><?php endif; ?></span>
        <span class="amount num"><?= e(amount_fa($d['balance'])) ?><?php if ($d['overdue'] > 0): ?><small>معوق از <?= e(jdate_fa($d['oldest_due'])) ?></small><?php endif; ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
  <?php else: ?>
  <section class="panel" aria-labelledby="mydebt-h">
    <header class="panel-head">
      <h2 id="mydebt-h">بدهی شاگردان من <span class="panel-sub">فقط مشاهده؛ پرداخت را مدیر ثبت می‌کند</span></h2>
    </header>
    <?php if (empty($finance['debtors'])): ?>
      <div class="empty-inline"><?= icon('check') ?><span>هیچ‌کدام از شاگردان شما بدهی باز ندارند.</span></div>
    <?php else: ?>
    <div>
      <?php foreach ($finance['debtors'] as $d): ?>
      <div class="debtor">
        <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($d['first_name'])) ?></span>
        <span class="grow"><a class="name" href="<?= e(url('athletes/show', ['id' => $d['id'], 'tab' => 'finance'])) ?>"><?= e($d['first_name'] . ' ' . $d['last_name']) ?></a>
          <?php if ($d['overdue'] > 0): ?><small class="muted block num">معوق: <?= e(money($d['overdue'])) ?></small><?php endif; ?></span>
        <span class="amount num"><?= e(amount_fa($d['balance'])) ?><?php if ($d['overdue'] > 0): ?><small>از <?= e(jdate_fa($d['oldest_due'])) ?></small><?php endif; ?></span>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>

<?php if (!$admin): ?>
<div class="grid-2">
  <section class="panel" aria-labelledby="recent-h">
    <header class="panel-head"><h2 id="recent-h">آخرین ثبت‌نام‌ها</h2></header>
    <?php if (!$recent): ?><div class="empty-inline"><?= icon('enrollments') ?><span>هنوز ثبت‌نامی در کلاس‌های شما نیست.</span></div><?php else: ?>
    <ul class="list">
      <?php foreach (array_slice($recent, 0, 6) as $r): ?>
      <li class="list-row"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($r['first_name'])) ?></span>
        <span class="grow"><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><small class="muted block"><?= e($r['class_title']) ?></small></span>
        <span class="num muted small"><?= e(jdate_fa($r['start_date'])) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  <?= partial('birthdays', ['birthdays' => $birthdays]) ?>
</div>
<?php endif; ?>

<?php if ($admin && $finance): ?>
<div class="grid-2">
  <section class="panel" aria-labelledby="exp-h">
    <header class="panel-head"><h2 id="exp-h">اشتراک‌های رو به پایان <span class="panel-sub">۷ روز یا ۲ جلسه مانده</span></h2><a class="link" href="<?= e(url('plans')) ?>">اشتراک‌ها</a></header>
    <?php if (!$finance['expiring']): ?><div class="empty-inline"><?= icon('ticket') ?><span>اشتراکی در آستانه پایان نیست.</span></div><?php else: ?>
    <ul class="list"><?php foreach ($finance['expiring'] as $m): ?>
      <li class="list-row"><a class="cell-person grow" href="<?= e(url('athletes/show', ['id' => $m['athlete_id'], 'tab' => 'plans'])) ?>"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($m['first_name'])) ?></span><span><strong><?= e($m['first_name'] . ' ' . $m['last_name']) ?></strong><span class="cell-sub"><?= e($m['title']) ?> · تا <?= e(jdate_fa($m['end_date'])) ?></span></span></a>
        <span class="badge badge-warn num"><?= $m['kind'] === 'sessions' && $m['remaining'] <= Membership::WARN_SESSIONS ? efa($m['remaining']) . ' جلسه' : efa($m['days_left']) . ' روز' ?></span></li>
    <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
  <section class="panel door-panel" aria-labelledby="door-h">
    <header class="panel-head"><h2 id="door-h">امروز در پذیرش</h2><a class="btn btn-sm btn-accent" href="<?= e(url('kiosk')) ?>"><?= icon('scan') ?><span>کیوسک ورود</span></a></header>
    <dl class="door-stats">
      <div><dt>ورود ثبت‌شده</dt><dd class="num"><a href="<?= e(url('kiosk/today')) ?>"><?= efa($finance['checkins_today']) ?></a></dd></div>
      <div><dt>پرداخت آنلاین</dt><dd class="num"><a href="<?= e(url('pay/transactions', ['status' => 'paid'])) ?>"><?= efa((int)$finance['online_today']['n']) ?></a><small><?= e(money((int)$finance['online_today']['s'])) ?></small></dd></div>
    </dl>
  </section>
</div>
<?php endif; ?>

<?php if ($admin): ?>
<div class="grid-2">
  <section class="panel" aria-labelledby="act-h">
    <header class="panel-head"><h2 id="act-h">فعالیت‌های اخیر</h2></header>
    <?php if (!$activity): ?>
      <div class="empty-inline"><?= icon('clock') ?><span>هنوز فعالیتی ثبت نشده است.</span></div>
    <?php else: ?>
    <ol class="feed">
      <?php foreach ($activity as $a):
        $kind = strpos($a['action'], 'void') !== false ? 'void' : (strpos($a['action'], 'payment') === 0 ? 'payment' : (strpos($a['action'], 'enrollment') === 0 ? 'enroll' : 'other'));
        $ic = ['payment' => 'wallet', 'void' => 'x', 'enroll' => 'enrollments', 'other' => 'edit'][$kind]; ?>
      <li class="feed-<?= e($kind) ?>">
        <span class="feed-dot" aria-hidden="true"><?= icon($ic) ?></span>
        <div><p><?php if ($a['route'] && $a['ref_id']): ?><a href="<?= e(url($a['route'], ['id' => $a['ref_id']])) ?>"><?= e($a['summary']) ?></a><?php else: ?><?= e($a['summary']) ?><?php endif; ?></p>
          <small><?= e($a['full_name'] ?? 'سیستم') ?> · <time datetime="<?= e($a['created_at']) ?>"><?= e(ago_fa($a['created_at'])) ?></time></small></div>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </section>

  <div class="stack">
  <?= partial('birthdays', ['birthdays' => $birthdays]) ?>
  <section class="panel" aria-labelledby="recent-h">
    <header class="panel-head">
      <h2 id="recent-h">آخرین ثبت‌نام‌ها</h2>
      <a class="link" href="<?= e(url('enrollments')) ?>">مدیریت ثبت‌نام</a>
    </header>
    <?php if (!$recent): ?>
      <div class="empty-inline"><?= icon('enrollments') ?><span>هنوز ثبت‌نامی انجام نشده است.</span></div>
    <?php else: ?>
    <ul class="list">
      <?php foreach (array_slice($recent, 0, 6) as $r): ?>
      <li class="list-row">
        <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($r['first_name'])) ?></span>
        <span class="grow">
          <a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a>
          <small class="muted block"><?= e($r['class_title']) ?></small>
        </span>
        <span class="num muted small"><?= e(jdate_fa($r['start_date'])) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
  </div>
</div>
<?php endif; ?>

<?php if ($admin && $stats['sports'] === 0): ?>
<section class="panel onboarding" aria-labelledby="onb-h">
  <h2 id="onb-h" class="section-title">شروع کار</h2>
  <ol class="steps">
    <li><a href="<?= e(url('sports/form')) ?>">یک رشته ورزشی تعریف کنید</a></li>
    <li><a href="<?= e(url('coaches/form')) ?>">مربیان را اضافه کنید</a></li>
    <li><a href="<?= e(url('classes/form')) ?>">کلاس‌ها، برنامه هفتگی و شهریه را بسازید</a></li>
    <li><a href="<?= e(url('athletes/form')) ?>">ورزشکاران را ثبت و در کلاس‌ها ثبت‌نام کنید</a></li>
  </ol>
</section>
<?php endif; ?>
