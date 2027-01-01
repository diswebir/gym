<?php $total = count($res['athletes']) + count($res['classes']) + count($res['coaches']); ?>
<form method="get" action="<?= e(url('')) ?>" class="search-hero" role="search">
  <input type="hidden" name="r" value="search">
  <div class="search-box"><?= icon('search') ?><label class="sr-only" for="sq">عبارت جستجو</label>
    <input id="sq" name="q" type="search" value="<?= e($q) ?>" placeholder="نام، کد ملی، موبایل، نام کلاس یا رشته…" autofocus></div>
  <button class="btn btn-primary" type="submit">جستجو</button>
</form>
<?php if (mb_strlen($q) < 2): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('search') ?></span><h2>دنبال چه می‌گردید؟</h2><p>حداقل دو حرف بنویسید. ارقام فارسی و انگلیسی هر دو پذیرفته می‌شوند.</p></div>
<?php elseif ($total === 0): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('search') ?></span><h2>نتیجه‌ای برای «<?= e($q) ?>» پیدا نشد</h2><p><?= $admin ? 'املای نام یا بخشی از کد ملی/موبایل را امتحان کنید.' : 'فقط ورزشکاران و کلاس‌های خودتان جستجو می‌شوند.' ?></p></div>
<?php else: ?>
<p class="muted result-count num"><?= efa($total) ?> نتیجه برای «<?= e($q) ?>»</p>
<div class="grid-3 search-results">
  <section class="panel" aria-labelledby="sr-a"><h2 id="sr-a" class="section-title"><?= icon('athletes') ?>ورزشکاران <span class="chip num"><?= efa(count($res['athletes'])) ?></span></h2>
    <?php if (!$res['athletes']): ?><p class="empty">موردی نیست.</p><?php else: ?><ul class="list">
    <?php foreach ($res['athletes'] as $a): ?><li class="list-row<?= (int)$a['is_active'] ? '' : ' is-muted' ?>"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($a['first_name'])) ?></span>
      <span class="grow"><a href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></a><small class="muted block num" dir="ltr"><?= efa($a['national_code'] ?: $a['mobile'] ?: '') ?></small></span></li><?php endforeach; ?>
    </ul><?php endif; ?></section>
  <section class="panel" aria-labelledby="sr-c"><h2 id="sr-c" class="section-title"><?= icon('classes') ?>کلاس‌ها <span class="chip num"><?= efa(count($res['classes'])) ?></span></h2>
    <?php if (!$res['classes']): ?><p class="empty">موردی نیست.</p><?php else: ?><ul class="list">
    <?php foreach ($res['classes'] as $c): ?><li class="list-row<?= (int)$c['is_active'] ? '' : ' is-muted' ?>"><span class="grow"><a href="<?= e(url('classes/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a><small class="muted block"><?= e($c['sport_name']) ?> · <?= e(days_label((int)$c['days_mask'], true)) ?> · <span class="num"><?= e(time_fa($c['start_time'])) ?></span></small></span></li><?php endforeach; ?>
    </ul><?php endif; ?></section>
  <?php if ($admin): ?>
  <section class="panel" aria-labelledby="sr-o"><h2 id="sr-o" class="section-title"><?= icon('coaches') ?>مربیان <span class="chip num"><?= efa(count($res['coaches'])) ?></span></h2>
    <?php if (!$res['coaches']): ?><p class="empty">موردی نیست.</p><?php else: ?><ul class="list">
    <?php foreach ($res['coaches'] as $c): ?><li class="list-row<?= (int)$c['is_active'] ? '' : ' is-muted' ?>"><span class="grow"><a href="<?= e(url('coaches/form', ['id' => $c['id']])) ?>"><?= e($c['full_name']) ?></a><small class="muted block num" dir="ltr"><?= efa($c['mobile'] ?? '') ?></small></span></li><?php endforeach; ?>
    </ul><?php endif; ?></section>
  <?php endif; ?>
</div>
<?php endif; ?>
