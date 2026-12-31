<div class="toolbar">
  <p class="muted">رشته‌هایی که در باشگاه آموزش داده می‌شود. برای هر رشته می‌توانید کلاس بسازید و ورزشکار و مربی تعیین کنید.</p>
  <a class="btn btn-primary" href="<?= e(url('sports/form')) ?>"><?= icon('plus') ?><span>رشته جدید</span></a>
</div>

<?php if (!$sports): ?>
<div class="empty-state"><h2>هنوز رشته‌ای ثبت نشده است</h2><p class="muted">مثلاً «کاراته»، «بدنسازی» یا «والیبال».</p></div>
<?php else: ?>
<div class="card-grid">
  <?php foreach ($sports as $s): ?>
  <article class="tile<?= (int)$s['is_active'] ? '' : ' is-muted' ?>">
    <header class="tile-head">
      <h2 class="tile-title"><?= e($s['name']) ?></h2>
      <?php if (!(int)$s['is_active']): ?><span class="badge badge-off"><?= e(t('status.inactive')) ?></span><?php endif; ?>
    </header>
    <?php if ($s['description']): ?><p class="muted small clamp"><?= e($s['description']) ?></p><?php endif; ?>
    <dl class="mini-stats">
      <div><dt>ورزشکار</dt><dd class="num"><?= efa($s['athletes']) ?></dd></div>
      <div><dt>کلاس</dt><dd class="num"><?= efa($s['classes']) ?></dd></div>
      <div><dt>مربی</dt><dd class="num"><?= efa($s['coaches']) ?></dd></div>
    </dl>
    <footer class="tile-actions">
      <a class="btn btn-sm" href="<?= e(url('athletes', ['sport' => $s['id'], 'status' => 'all'])) ?>">ورزشکاران</a>
      <a class="btn btn-sm" href="<?= e(url('classes', ['sport' => $s['id']])) ?>">کلاس‌ها</a>
      <a class="btn btn-sm btn-ghost" href="<?= e(url('sports/form', ['id' => $s['id']])) ?>"><?= icon('edit') ?><span><?= e(t('common.edit')) ?></span></a>
    </footer>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
