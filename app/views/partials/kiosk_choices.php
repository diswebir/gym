<div class="kiosk-choices">
  <h2>چند ورزشکار با این شماره ثبت شده‌اند</h2>
  <p class="muted">روی نام ورزشکار بزنید.</p>
  <div class="kiosk-choice-grid">
    <?php foreach ($choices as $ch): ?>
    <a class="kiosk-choice" href="<?= e(url('kiosk', ['id' => $ch['id']])) ?>" data-pick="<?= (int)$ch['id'] ?>">
      <?php if ($ch['photo']): ?><img class="avatar avatar-lg" src="<?= e($ch['photo']) ?>" alt="" width="64" height="64"><?php else: ?><span class="avatar avatar-lg" aria-hidden="true"><?= e($ch['initial']) ?></span><?php endif; ?>
      <strong><?= e($ch['name']) ?></strong>
    </a>
    <?php endforeach; ?>
  </div>
</div>
