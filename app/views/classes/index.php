<div class="toolbar">
  <form method="get" action="<?= e(url('')) ?>" class="filters">
    <input type="hidden" name="r" value="classes">
    <label class="sr-only" for="f-sport">رشته</label>
    <select id="f-sport" name="sport" data-autosubmit>
      <option value="">همه رشته‌ها</option>
      <?php foreach ($sports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $sportId) ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
  </form>
  <?php if ($admin): ?><a class="btn btn-primary" href="<?= e(url('classes/form', $sportId ? ['sport' => $sportId] : [])) ?>"><?= icon('plus') ?><span>کلاس جدید</span></a><?php endif; ?>
</div>

<?php if (!$classes): ?>
<div class="empty-state"><h2>کلاسی پیدا نشد</h2><?php if (!$admin): ?><p class="muted">هنوز کلاسی به شما واگذار نشده است.</p><?php endif; ?></div>
<?php else: ?>
<div class="card-grid">
  <?php foreach ($classes as $c): $full = (int)$c['enrolled'] >= (int)$c['capacity']; ?>
  <article class="tile class-tile<?= (int)$c['is_active'] ? '' : ' is-muted' ?>">
    <header class="tile-head">
      <div>
        <h2 class="tile-title"><a href="<?= e(url('classes/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a></h2>
        <p class="muted small"><?= e($c['sport_name']) ?> · <?= $c['coach_name'] ? e($c['coach_name']) : 'بدون مربی' ?></p>
      </div>
      <?php if (!(int)$c['is_active']): ?><span class="badge badge-off"><?= e(t('status.inactive')) ?></span><?php elseif ($full): ?><span class="badge badge-warn">تکمیل</span><?php endif; ?>
    </header>
    <div class="week" aria-label="روزهای کلاس: <?= e(days_label((int)$c['days_mask'])) ?>">
      <?php for ($i = 0; $i < 7; $i++): $on = (int)$c['days_mask'] & (1 << $i); ?>
      <span class="day<?= $on ? ' is-on' : '' ?>" aria-hidden="true"><?= e(t('dayshort.' . $i)) ?></span>
      <?php endfor; ?>
    </div>
    <p class="class-time num"><?= icon('clock') ?> <?= e(time_fa($c['start_time'])) ?> تا <?= e(time_fa($c['end_time'])) ?></p>
    <div class="capacity">
      <meter min="0" max="<?= (int)$c['capacity'] ?>" low="<?= (int)floor($c['capacity'] * 0.7) ?>" high="<?= (int)ceil($c['capacity'] * 0.9) ?>" optimum="0" value="<?= (int)$c['enrolled'] ?>" aria-label="ظرفیت پرشده"></meter>
      <span class="num small"><?= efa($c['enrolled']) ?> از <?= efa($c['capacity']) ?> نفر</span>
    </div>
    <?php if ($c['fee'] !== null): ?><p class="small muted">شهریه: <span class="num"><?= e(money((int)$c['fee'])) ?></span> · <?= e(t('fee.' . ($c['fee_period'] ?? 'monthly'))) ?></p><?php endif; ?>
    <footer class="tile-actions">
      <a class="btn btn-sm btn-primary" href="<?= e(url('attendance', ['class' => $c['id']])) ?>"><?= icon('attendance') ?><span>حضور و غیاب</span></a>
      <a class="btn btn-sm" href="<?= e(url('classes/show', ['id' => $c['id']])) ?>">جزئیات</a>
    </footer>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>
