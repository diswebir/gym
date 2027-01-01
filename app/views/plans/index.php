<div class="toolbar">
  <p class="muted">محصولاتی که جدا از کلاس‌ها فروخته می‌شوند، مثل «باشگاه ماهانه» یا «بسته ۱۲ جلسه‌ای». فروش از پرونده ورزشکار (زبانه اشتراک‌ها) انجام می‌شود و ورود در کیوسک جلسه کم می‌کند.</p>
  <a class="btn btn-primary" href="<?= e(url('plans/form')) ?>"><?= icon('plus') ?><span>اشتراک جدید</span></a>
</div>
<?php if (!$plans): ?>
<div class="empty-state"><span class="empty-icon"><?= icon('ticket') ?></span><h2>هنوز اشتراکی تعریف نشده است</h2><p>مثلاً «باشگاه ماهانه» (زمانی، ۳۰ روز) یا «بسته ۱۲ جلسه» (۱۲ جلسه در ۶۰ روز).</p><a class="btn btn-primary" href="<?= e(url('plans/form')) ?>"><?= icon('plus') ?><span>تعریف اولین اشتراک</span></a></div>
<?php else: ?>
<div class="card-grid">
  <?php foreach ($plans as $p): ?>
  <article class="tile plan-tile<?= (int)$p['is_active'] ? '' : ' is-muted' ?>">
    <header class="tile-head">
      <h2 class="tile-title"><?= e($p['title']) ?></h2>
      <span class="badge <?= $p['kind'] === 'sessions' ? 'badge-warn' : 'badge-active' ?>"><?= $p['kind'] === 'sessions' ? 'جلسه‌ای' : 'زمانی' ?></span>
    </header>
    <p class="plan-price num"><?= e(amount_fa((int)$p['price'])) ?> <small><?= e(currency_label()) ?></small></p>
    <p class="muted small num"><?= $p['kind'] === 'sessions' ? efa((int)$p['sessions']) . ' جلسه در ' : '' ?><?= efa((int)$p['duration_days']) ?> روز<?= $p['sport_name'] ? ' · ' . e($p['sport_name']) : '' ?><?= (int)$p['is_active'] ? '' : ' · غیرفعال' ?></p>
    <?php if ($p['description']): ?><p class="muted small clamp"><?= e($p['description']) ?></p><?php endif; ?>
    <dl class="mini-stats">
      <div><dt>فعال</dt><dd class="num"><?= efa($p['active_count']) ?></dd></div>
      <div><dt>کل فروش</dt><dd class="num"><?= efa($p['sold']) ?></dd></div>
    </dl>
    <footer class="tile-actions">
      <a class="btn btn-sm btn-ghost" href="<?= e(url('plans/form', ['id' => $p['id']])) ?>"><?= icon('edit') ?><span><?= e(t('common.edit')) ?></span></a>
    </footer>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<section class="panel panel-flush" aria-labelledby="exp-h">
  <header class="panel-head"><h2 id="exp-h">رو به پایان <span class="panel-sub">۷ روز یا ۲ جلسه مانده</span></h2></header>
  <?php if (!$expiring): ?><div class="empty-inline"><?= icon('check') ?><span>اشتراکی در آستانه پایان نیست.</span></div><?php else: ?>
  <ul class="list">
    <?php foreach ($expiring as $m): ?>
    <li class="list-row">
      <a class="cell-person grow" href="<?= e(url('athletes/show', ['id' => $m['athlete_id'], 'tab' => 'plans'])) ?>"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($m['first_name'])) ?></span><span><strong><?= e($m['first_name'] . ' ' . $m['last_name']) ?></strong><span class="cell-sub"><?= e($m['title']) ?></span></span></a>
      <span class="badge badge-warn num"><?= $m['kind'] === 'sessions' && $m['remaining'] <= Membership::WARN_SESSIONS ? efa($m['remaining']) . ' جلسه' : efa($m['days_left']) . ' روز' ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
