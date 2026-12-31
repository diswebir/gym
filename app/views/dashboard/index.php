<?php
$cards = $admin
    ? [['athletes', 'ورزشکار فعال', $stats['athletes'], url('athletes')],
       ['classes', 'کلاس فعال', $stats['classes'], url('classes')],
       ['enrollments', 'ثبت‌نام جاری', $stats['enrollments'], url('enrollments')],
       ['coaches', 'مربی', $stats['coaches'], url('coaches')],
       ['sports', 'رشته ورزشی', $stats['sports'], url('sports')]]
    : [['classes', 'کلاس‌های من', $stats['classes'], url('classes')],
       ['athletes', 'ورزشکاران من', $stats['athletes'], url('athletes')],
       ['enrollments', 'ثبت‌نام جاری', $stats['enrollments'], null]];
?>
<?php if ($noCoachLink): ?>
<div class="flash flash-info" role="status">حساب شما هنوز به پروفایل مربی وصل نشده است. از مدیر باشگاه بخواهید آن را تنظیم کند.</div>
<?php endif; ?>

<section aria-label="آمار کلی" class="stat-grid">
  <?php foreach ($cards as [$ic, $label, $n, $href]): ?>
  <?php $tag = $href ? 'a' : 'div'; ?>
  <<?= $tag ?> class="stat"<?= $href ? ' href="' . e($href) . '"' : '' ?>>
    <span class="stat-icon"><?= icon($ic) ?></span>
    <span class="stat-num"><?= efa(number_format($n, 0, '.', '٬')) ?></span>
    <span class="stat-label"><?= e($label) ?></span>
  </<?= $tag ?>>
  <?php endforeach; ?>
</section>

<div class="grid-2">
  <section class="panel" aria-labelledby="today-h">
    <header class="panel-head">
      <h2 id="today-h">کلاس‌های امروز <span class="chip"><?= e(t('day.' . $todayIdx)) ?></span></h2>
      <a class="link" href="<?= e(url('classes')) ?>">همه کلاس‌ها</a>
    </header>
    <?php if (!$todayClasses): ?>
      <p class="empty">امروز کلاسی برنامه‌ریزی نشده است.</p>
    <?php else: ?>
    <ol class="timeline-day">
      <?php foreach ($todayClasses as $c): ?>
      <li class="slot">
        <div class="slot-time"><span><?= e(time_fa($c['start_time'])) ?></span><small><?= e(time_fa($c['end_time'])) ?></small></div>
        <div class="slot-body">
          <a class="slot-title" href="<?= e(url('classes/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a>
          <p class="muted small"><?= e($c['sport_name']) ?><?= $c['coach_name'] ? ' · ' . e($c['coach_name']) : '' ?> · <?= efa($c['enrolled']) ?>/<?= efa($c['capacity']) ?> نفر</p>
        </div>
        <a class="btn btn-sm<?= (int)$c['marked'] > 0 ? '' : ' btn-primary' ?>" href="<?= e(url('attendance', ['class' => $c['id']])) ?>">
          <?= (int)$c['marked'] > 0 ? 'حضور ثبت شد (' . efa($c['marked']) . ')' : 'ثبت حضور' ?>
        </a>
      </li>
      <?php endforeach; ?>
    </ol>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="recent-h">
    <header class="panel-head">
      <h2 id="recent-h">آخرین ثبت‌نام‌ها</h2>
      <?php if ($admin): ?><a class="link" href="<?= e(url('enrollments')) ?>">مدیریت ثبت‌نام</a><?php endif; ?>
    </header>
    <?php if (!$recent): ?>
      <p class="empty">هنوز ثبت‌نامی انجام نشده است.</p>
    <?php else: ?>
    <ul class="list">
      <?php foreach ($recent as $r): ?>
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

<?php if ($admin && $stats['sports'] === 0): ?>
<section class="panel onboarding">
  <h2>شروع کار</h2>
  <ol class="steps">
    <li><a href="<?= e(url('sports/form')) ?>">یک رشته ورزشی تعریف کنید</a></li>
    <li><a href="<?= e(url('coaches/form')) ?>">مربیان را اضافه کنید</a></li>
    <li><a href="<?= e(url('classes/form')) ?>">کلاس‌ها و برنامه هفتگی را بسازید</a></li>
    <li><a href="<?= e(url('athletes/form')) ?>">ورزشکاران را ثبت و در کلاس‌ها ثبت‌نام کنید</a></li>
  </ol>
</section>
<?php endif; ?>
