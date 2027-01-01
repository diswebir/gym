<?php
$rows = ($maxH - $minH) * 4;
$todayIdx = array_search(today_sql(), $days, true);
$prevWeek = Jdate::fromSql(date('Y-m-d', strtotime($weekStart . ' -7 days')));
$nextWeek = Jdate::fromSql(date('Y-m-d', strtotime($weekStart . ' +7 days')));
$q = array_filter(['coach' => $admin ? $coachF : null, 'sport' => $sportF, 'loc' => $locF]);
$o = static fn(string $k, $d = '') => $old[$k] ?? $d;
$sportTone = static fn(int $id) => 'tone-' . ($id % 6);
?>
<div class="toolbar sched-toolbar">
  <div class="week-nav">
    <a class="icon-btn" href="<?= e(url('schedule', $q + ['week' => $prevWeek])) ?>" aria-label="هفته قبل"><?= icon('chevron', 'icon flip-rtl') ?></a>
    <p class="week-label num"><strong>هفته <?= e(jdate_fa($days[0])) ?></strong> تا <?= e(jdate_fa($days[6])) ?></p>
    <a class="icon-btn" href="<?= e(url('schedule', $q + ['week' => $nextWeek])) ?>" aria-label="هفته بعد"><?= icon('chevron') ?></a>
    <?php if ($todayIdx === false): ?><a class="btn btn-sm" href="<?= e(url('schedule', $q)) ?>">این هفته</a><?php endif; ?>
  </div>
  <form method="get" action="<?= e(url('')) ?>" class="filters" aria-label="فیلتر برنامه">
    <input type="hidden" name="r" value="schedule"><input type="hidden" name="week" value="<?= e(Jdate::fromSql($weekStart)) ?>">
    <?php if ($admin): ?>
    <label class="sr-only" for="f-coach">مربی</label>
    <select id="f-coach" name="coach" data-autosubmit><option value="">همه مربیان</option><?php foreach ($coaches as $c): ?><option value="<?= (int)$c['id'] ?>"<?= selected($c['id'], $coachF) ?>><?= e($c['full_name']) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <label class="sr-only" for="f-sport">رشته</label>
    <select id="f-sport" name="sport" data-autosubmit><option value="">همه رشته‌ها</option><?php foreach ($sports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $sportF) ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
    <?php if ($locations): ?>
    <label class="sr-only" for="f-loc">محل</label>
    <select id="f-loc" name="loc" data-autosubmit><option value="">همه سالن‌ها</option><?php foreach ($locations as $l): ?><option value="<?= e($l) ?>"<?= selected($l, $locF) ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <?php endif; ?>
    <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
  </form>
</div>

<?php if (!$classes): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('schedule') ?></span><h2>کلاسی با این فیلترها نیست</h2><p><?= $admin ? 'فیلترها را تغییر دهید یا کلاس تازه‌ای بسازید.' : 'هنوز کلاسی به شما اختصاص داده نشده است.' ?></p><?php if ($admin): ?><a class="btn btn-primary" href="<?= e(url('classes/form')) ?>"><?= icon('plus') ?><span>کلاس جدید</span></a><?php endif; ?></div>
<?php else: ?>
<section class="sched" aria-label="جدول زمانی هفته">
  <div class="sched-grid" role="presentation">
    <div class="sched-corner"></div>
    <?php foreach ($days as $d => $date): ?>
    <div class="sched-dayhead gc<?= 2 + $d * 4 ?> gs4<?= $d === $todayIdx ? ' is-today' : '' ?><?= isset($off['all|' . $date]) ? ' is-holiday' : '' ?>">
      <strong><?= e(t('day.' . $d)) ?></strong><small class="num"><?= efa(Jdate::parts($date)[2]) ?> <?= e(Jdate::MONTHS[Jdate::parts($date)[1]]) ?></small>
      <?php if (isset($off['all|' . $date])): ?><span class="sched-holiday" title="<?= e($off['all|' . $date]['reason']) ?>">تعطیل</span><?php endif; ?>
    </div>
    <div class="sched-daycol gc<?= 2 + $d * 4 ?> gs4 gr2 gh<?= (int)min(96, $rows) ?><?= $d === $todayIdx ? ' is-today' : '' ?><?= isset($off['all|' . $date]) ? ' is-holiday' : '' ?>"></div>
    <?php endforeach; ?>
    <?php for ($h = $minH; $h < $maxH; $h++): ?>
    <div class="sched-hour gr<?= 2 + ($h - $minH) * 4 ?> gh4"><span class="num"><?= efa(sprintf('%02d:00', $h)) ?></span></div>
    <?php endfor; ?>
    <?php foreach ($events as $ev):
      $c = $ev['class'];
      $span = $ev['lanes'] === 1 ? 4 : ($ev['lanes'] === 2 ? 2 : 1);
      $col = 2 + $ev['day'] * 4 + $ev['lane'] * $span;
      $off1 = $ev['cancel']; ?>
    <a class="sched-ev <?= e($sportTone((int)$c['sport_id'])) ?> gc<?= $col ?> gs<?= $span ?> gr<?= (int)$ev['row'] ?> gh<?= (int)min(96, $ev['span']) ?><?= $off1 ? ' is-off' : '' ?><?= $ev['span'] <= 4 ? ' is-short' : '' ?>"
       href="<?= e(url('classes/show', ['id' => $c['id']])) ?>"
       title="<?= e($c['title'] . ' · ' . time_fa($c['start_time']) . '–' . time_fa($c['end_time']) . ($off1 ? ' · تعطیل: ' . $off1['reason'] : '')) ?>">
      <span class="sched-ev-time num"><?= e(time_fa($c['start_time'])) ?>–<?= e(time_fa($c['end_time'])) ?></span>
      <strong><?= e($c['title']) ?></strong>
      <?php if ($off1): ?><span class="sched-ev-off">تعطیل</span><?php else: ?>
      <span class="sched-ev-meta"><?= $c['coach_name'] ? e($c['coach_name']) . ' · ' : '' ?><span class="num"><?= efa($c['enrolled']) ?>/<?= efa($c['capacity']) ?></span><?= $c['location'] ? ' · ' . e($c['location']) : '' ?></span>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>
</section>

<section class="week-agenda sched-agenda" aria-label="برنامه روزبه‌روز">
  <?php foreach ($days as $d => $date):
    $list = array_values(array_filter($events, static fn($ev) => $ev['day'] === $d));
    usort($list, static fn($x, $y) => strcmp($x['class']['start_time'], $y['class']['start_time'])); ?>
  <div class="agenda-day<?= $d === $todayIdx ? ' is-today' : '' ?><?= $list ? '' : ' is-empty' ?>">
    <h2 class="agenda-day-h"><span><?= e(t('day.' . $d)) ?> <small class="muted num"><?= e(jdate_fa($date)) ?></small></span><?php if ($d === $todayIdx): ?><span class="chip">امروز</span><?php endif; ?></h2>
    <?php if (!$list): ?><p class="muted small">بدون کلاس</p><?php endif; ?>
    <?php foreach ($list as $ev): $c = $ev['class']; ?>
    <a class="agenda-item <?= e($sportTone((int)$c['sport_id'])) ?><?= $ev['cancel'] ? ' is-off' : '' ?>" href="<?= e(url('classes/show', ['id' => $c['id']])) ?>">
      <span class="num agenda-time"><?= e(time_fa($c['start_time'])) ?>–<?= e(time_fa($c['end_time'])) ?></span><strong><?= e($c['title']) ?></strong>
      <small class="muted"><?= $ev['cancel'] ? 'تعطیل: ' . e($ev['cancel']['reason']) : e(($c['coach_name'] ?: 'بدون مربی') . ($c['location'] ? ' · ' . $c['location'] : '')) ?></small>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($admin): ?>
<div class="grid-2 grid-narrow-first">
  <section class="panel" aria-labelledby="cx-h">
    <h2 id="cx-h" class="section-title"><?= icon('off') ?>تعطیلی جلسه یا روز تعطیل</h2>
    <form method="post" action="<?= e(url('schedule/cancel')) ?>" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="cx-class">کلاس</label>
        <select id="cx-class" name="class_id"<?= aria_err($errors, 'class_id') ?>>
          <option value="0">همه کلاس‌ها (تعطیلی باشگاه)</option>
          <?php foreach ($allClasses as $c): ?><option value="<?= (int)$c['id'] ?>"<?= selected($c['id'], $o('class_id')) ?>><?= e($c['title']) ?></option><?php endforeach; ?>
        </select>
        <?= field_error($errors, 'class_id') ?>
      </div>
      <div class="field"><label for="cx-date">تاریخ</label><?= jdate_input('date_j', (string)$o('date_j', Jdate::today()), $errors, true, 'cx-date') ?><?= field_error($errors, 'date_j') ?></div>
      <div class="field"><label for="cx-reason">علت <span class="req" aria-hidden="true">*</span></label><input id="cx-reason" name="reason" type="text" maxlength="190" placeholder="مثلاً: تعطیلی رسمی، مسابقات، تعمیر سالن" value="<?= e($o('reason')) ?>"<?= aria_err($errors, 'reason') ?>><?= field_error($errors, 'reason') ?></div>
      <label class="check"><input type="checkbox" name="notify" value="1"<?= checked((bool)$o('notify', $smsOn)) ?>> اطلاع‌رسانی با پیامک به ورزشکاران</label>
      <p class="hint">در روز تعطیل، حضور و غیاب ثبت نمی‌شود و شهریه جلسه‌ای صادر نمی‌شود؛ حضورهای ثبت‌شده‌ی آن روز پاک می‌شوند. شهریه ماهانه و دوره‌ای تغییری نمی‌کند.</p>
      <button type="submit" class="btn btn-primary">ثبت تعطیلی</button>
    </form>
  </section>
  <section class="panel panel-flush" aria-labelledby="up-h">
    <header class="panel-head"><h2 id="up-h">تعطیلی‌های پیش رو</h2></header>
    <?php if (!$upcoming): ?><div class="empty-inline"><?= icon('check') ?><span>تعطیلی‌ای ثبت نشده است.</span></div><?php else: ?>
    <div class="table-wrap"><table class="table responsive">
      <thead><tr><th scope="col">تاریخ</th><th scope="col">کلاس</th><th scope="col">علت</th><th scope="col" class="num">پیامک</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
      <tbody><?php foreach ($upcoming as $u): ?>
      <tr><td class="primary num"><?= e(t('day.' . Jdate::weekdayIndex($u['session_date']))) ?> <?= e(jdate_fa($u['session_date'])) ?></td>
        <td data-label="کلاس"><?= $u['class_title'] ? e($u['class_title']) : '<span class="badge badge-warn">همه کلاس‌ها</span>' ?></td>
        <td data-label="علت"><?= e($u['reason']) ?></td>
        <td class="num" data-label="پیامک"><?= efa($u['notified']) ?></td>
        <td class="actions"><form method="post" action="<?= e(url('schedule/restore', ['id' => $u['id']])) ?>" class="inline" data-confirm="تعطیلی لغو شود و جلسه طبق برنامه برگزار شود؟" data-confirm-ok="لغو تعطیلی"><?= csrf_field() ?><button type="submit" class="btn btn-sm btn-ghost">لغو تعطیلی</button></form></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>
