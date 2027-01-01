<section class="checkin-head">
  <?php if ($a['photo']): ?><img class="avatar avatar-xl" src="<?= e(url('athletes/photo', ['id' => $a['id']])) ?>" alt="" width="88" height="88"><?php else: ?><span class="avatar avatar-xl" aria-hidden="true"><?= e(initials($a['first_name'])) ?></span><?php endif; ?>
  <div>
    <p class="muted small num"><?= e(t('day.' . Jdate::weekdayIndex(today_sql()))) ?> <?= e(jdate_long(today_sql())) ?></p>
    <h2 class="checkin-name"><a href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a></h2>
    <?php if (!(int)$a['is_active']): ?><span class="badge badge-off">غیرفعال</span><?php endif; ?>
  </div>
</section>
<?php if (!$classes): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('calendar') ?></span><h2>امروز جلسه‌ای ندارد</h2><p>این ورزشکار امروز در <?= Auth::isAdmin() ? 'هیچ کلاسی' : 'کلاس‌های شما' ?> جلسه ندارد.</p></div>
<?php else: ?>
<div class="stack">
  <?php foreach ($classes as $c): ?>
  <section class="panel checkin-class<?= $c['cancelled'] !== null ? ' is-off' : '' ?>" aria-labelledby="ck-<?= (int)$c['id'] ?>">
    <header class="panel-head">
      <h2 id="ck-<?= (int)$c['id'] ?>"><?= e($c['title']) ?> <span class="panel-sub num"><?= e($c['sport_name']) ?> · <?= e(time_fa($c['start_time'])) ?> تا <?= e(time_fa($c['end_time'])) ?></span></h2>
      <?php if ($c['att']): ?><span class="badge badge-att-<?= e($c['att']) ?>">ثبت‌شده: <?= e(t('att.' . $c['att'])) ?></span><?php endif; ?>
    </header>
    <?php if ($c['cancelled'] !== null): ?>
      <p class="readonly-note"><?= icon('off') ?><span>تعطیل: <?= e($c['cancelled']) ?></span></p>
    <?php else: ?>
    <form method="post" action="<?= e(url('checkin', ['a' => $a['id'], 'k' => $k])) ?>" class="checkin-actions">
      <?= csrf_field() ?><input type="hidden" name="class_id" value="<?= (int)$c['id'] ?>">
      <?php foreach ($statuses as $st): ?>
      <button type="submit" name="status" value="<?= e($st) ?>" class="btn btn-lg checkin-btn checkin-<?= e($st) ?><?= $c['att'] === $st ? ' is-on' : '' ?>"<?= $c['att'] === $st ? ' aria-pressed="true"' : '' ?>><?= e(t('att.' . $st)) ?></button>
      <?php endforeach; ?>
    </form>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
</div>
<?php endif; ?>
