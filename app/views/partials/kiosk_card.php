<?php
/** Kiosk athlete card (rendered on the server for both the no-JS page and the JSON lookup). @var array $c */
$a = $c['athlete'];
$toneIcon = ['danger' => 'alert', 'warn' => 'alert', 'info' => 'info', 'ok' => 'check'];
$nothing = !$c['memberships'] && !array_filter($c['classes'], static fn($x) => $x['cancelled'] === null);
$head = $c['tone'] === 'danger' ? 'نیاز به بررسی' : ($c['tone'] === 'warn' ? 'مجاز، با هشدار' : 'مجاز به ورود');
?>
<article class="kcard kcard-<?= e($c['tone']) ?>" data-card="<?= (int)$a['id'] ?>">
  <header class="kcard-head">
    <?php if ($a['photo']): ?><img class="kcard-photo" src="<?= e($a['photo']) ?>" alt="عکس <?= e($a['name']) ?>" width="120" height="120"><?php else: ?><span class="kcard-photo kcard-initial" aria-hidden="true"><?= e($a['initial']) ?></span><?php endif; ?>
    <div class="kcard-id">
      <p class="kcard-verdict"><?= icon($toneIcon[$c['tone']] ?? 'info') ?><span><?= e($head) ?></span></p>
      <h2 class="kcard-name"><?= e($a['name']) ?></h2>
      <a class="kcard-profile" href="<?= e($a['profile']) ?>">پرونده ورزشکار</a>
    </div>
  </header>
  <?php if ($c['warnings']): ?>
  <ul class="kcard-alerts">
    <?php foreach ($c['warnings'] as $w): ?><li class="kw-<?= e($w['tone']) ?>"><?= icon($toneIcon[$w['tone']] ?? 'info') ?><span><?= e($w['text']) ?></span></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <form method="post" action="<?= e(url('kiosk/checkin')) ?>" class="kcard-form" data-checkin-form>
    <?= csrf_field() ?>
    <input type="hidden" name="athlete_id" value="<?= (int)$a['id'] ?>">
    <input type="hidden" name="method" value="typed" data-method>
    <input type="hidden" name="force" value="0" data-force>
    <?php if ($nothing): ?><input type="hidden" name="none" value="1"><?php endif; ?>
    <?php if ($c['memberships']): ?>
    <fieldset class="kopts">
      <legend>اشتراک</legend>
      <?php foreach ($c['memberships'] as $m): ?>
      <label class="kopt"><input type="radio" name="membership_id" value="<?= (int)$m['id'] ?>"<?= checked($m['id'] === $c['default_membership']) ?>>
        <span class="kopt-body"><strong><?= e($m['title']) ?></strong>
          <small class="num"><?= $m['kind'] === 'sessions' ? efa($m['remaining']) . ' از ' . efa($m['total']) . ' جلسه مانده · ' : '' ?>تا <?= e($m['end']) ?> (<?= efa($m['days_left']) ?> روز)</small>
          <?php if ($m['kind'] === 'sessions' && $m['total']): ?><?= pbar($m['remaining'] * 100 / $m['total'], $m['expiring'] ? 'warn' : 'ok', 'جلسه‌های مانده') ?><?php endif; ?>
        </span><?php if ($m['kind'] === 'sessions'): ?><span class="kopt-tag">−۱ جلسه</span><?php endif; ?></label>
      <?php endforeach; ?>
      <label class="kopt kopt-none"><input type="radio" name="membership_id" value="0"<?= checked(!$c['default_membership']) ?>><span class="kopt-body"><strong>بدون کسر از اشتراک</strong></span></label>
    </fieldset>
    <?php endif; ?>
    <?php if ($c['classes']): ?>
    <fieldset class="kopts">
      <legend>کلاس امروز</legend>
      <?php foreach ($c['classes'] as $cl): $off = $cl['cancelled'] !== null; ?>
      <label class="kopt<?= $off ? ' is-off' : '' ?>"><input type="radio" name="class_id" value="<?= (int)$cl['id'] ?>"<?= checked($cl['id'] === $c['default_class']) ?><?= $off ? ' disabled' : '' ?>>
        <span class="kopt-body"><strong><?= e($cl['title']) ?></strong><small class="num"><?= e($cl['time']) ?><?= $off ? ' · تعطیل' . ($cl['cancelled'] !== '' ? ': ' . e($cl['cancelled']) : '') : '' ?><?= $cl['att_label'] ? ' · ثبت‌شده: ' . e($cl['att_label']) : '' ?></small></span>
        <?php if (!$off): ?><span class="kopt-tag">حاضر</span><?php endif; ?></label>
      <?php endforeach; ?>
      <label class="kopt kopt-none"><input type="radio" name="class_id" value="0"<?= checked(!$c['default_class']) ?>><span class="kopt-body"><strong>بدون حضور در کلاس</strong></span></label>
    </fieldset>
    <?php endif; ?>
    <div class="kcard-actions">
      <button type="submit" class="btn btn-xl btn-block <?= $nothing ? 'btn-danger' : 'btn-accent' ?>" data-checkin-btn><?= icon('check') ?><span><?= $nothing ? 'ثبت ورود بدون اشتراک' : 'ثبت ورود' ?></span></button>
      <button type="submit" class="btn btn-lg btn-block" data-force-btn hidden>ثبت دوباره (جلسه دوم امروز)</button>
    </div>
  </form>
</article>
