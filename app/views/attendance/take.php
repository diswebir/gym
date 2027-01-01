<div class="toolbar">
  <nav class="date-nav" aria-label="انتخاب تاریخ جلسه">
    <a class="icon-btn" href="<?= e(url('attendance', ['class' => $class['id'], 'date' => Jdate::fromSql($prevDate)])) ?>" aria-label="روز قبل"><?= icon('chevron', 'icon flip') ?></a>
    <form method="get" action="<?= e(url('')) ?>" class="filters">
      <input type="hidden" name="r" value="attendance">
      <input type="hidden" name="class" value="<?= (int)$class['id'] ?>">
      <label class="sr-only" for="att-date">تاریخ</label>
      <?= jdate_input('date', Jdate::fromSql($date), [], true, 'att-date') ?>
      <button class="btn btn-sm" type="submit">برو</button>
    </form>
    <?php if ($nextDate): ?>
    <a class="icon-btn" href="<?= e(url('attendance', ['class' => $class['id'], 'date' => Jdate::fromSql($nextDate)])) ?>" aria-label="روز بعد"><?= icon('chevron') ?></a>
    <?php endif; ?>
  </nav>
  <a class="btn btn-ghost" href="<?= e(url('classes/show', ['id' => $class['id']])) ?>">بازگشت به کلاس</a>
</div>

<p class="session-line">
  <strong><?= e(t('day.' . Jdate::weekdayIndex($date))) ?> <?= e(jdate_long($date)) ?></strong>
  <span class="muted"> · <?= e($class['sport_name']) ?> · <span class="num"><?= e(time_fa($class['start_time'])) ?></span></span>
  <?php if (!$isClassDay): ?><span class="badge badge-warn">این روز جزو برنامه کلاس نیست</span><?php endif; ?>
</p>

<?php if ($cancelled !== null): ?>
<section class="callout callout-warn" role="status">
  <span class="callout-icon" aria-hidden="true"><?= icon('off') ?></span>
  <div class="grow"><h2>این جلسه تعطیل است</h2><p><?= e($cancelled) ?> — حضور و غیاب ثبت نمی‌شود و شهریه جلسه‌ای هم صادر نمی‌شود.</p></div>
  <a class="btn" href="<?= e(url('schedule')) ?>">برنامه هفتگی</a>
</section>
<?php elseif (!$roster): ?>
<div class="empty-state"><h2>در این تاریخ ورزشکاری در کلاس ثبت‌نام نداشته است</h2></div>
<?php else: ?>
<form method="post" action="<?= e(url('attendance', ['class' => $class['id']])) ?>" class="panel" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="date" value="<?= e(Jdate::fromSql($date)) ?>">
  <div class="att-toolbar">
    <button type="button" class="btn btn-sm" data-mark-all="present">همه حاضر</button>
    <span class="muted small"><?= efa(count($roster)) ?> نفر</span>
  </div>
  <ul class="att-list">
    <?php foreach ($roster as $r): $cur = $r['att'] ?? ''; ?>
    <li class="att-row">
      <fieldset>
        <legend class="att-name">
          <?php if ($r['photo']): ?><img class="avatar avatar-sm" src="<?= e(url('athletes/photo', ['id' => $r['id']])) ?>" alt="" width="32" height="32"><?php else: ?><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($r['first_name'])) ?></span><?php endif; ?>
          <span><?= e($r['first_name'] . ' ' . $r['last_name']) ?></span>
        </legend>
        <div class="seg seg-att">
          <?php foreach ($statuses as $st): ?>
          <label class="opt-<?= e($st) ?>"><input type="radio" name="att[<?= (int)$r['id'] ?>]" value="<?= e($st) ?>"<?= checked($cur === $st) ?>><span><?= e(t('att.' . $st)) ?></span></label>
          <?php endforeach; ?>
        </div>
      </fieldset>
    </li>
    <?php endforeach; ?>
  </ul>
  <div class="form-actions sticky-actions">
    <button type="submit" class="btn btn-primary">ذخیره حضور و غیاب</button>
  </div>
</form>
<?php endif; ?>
