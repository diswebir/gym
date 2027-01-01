<div class="toolbar">
  <p class="muted"><?= $unread ? efa($unread) . ' اعلان خوانده‌نشده' : 'همه اعلان‌ها خوانده شده‌اند.' ?></p>
  <?php if ($unread): ?><form method="post" action="<?= e(url('notifications/read')) ?>"><?= csrf_field() ?><button type="submit" class="btn"><?= icon('check') ?><span>همه خوانده شد</span></button></form><?php endif; ?>
</div>
<section class="panel panel-flush" aria-labelledby="nt-h">
  <h2 id="nt-h" class="sr-only">اعلان‌ها</h2>
  <?php if (!$rows): ?><div class="empty-state"><span class="empty-icon"><?= icon('bell') ?></span><h2>اعلانی ندارید</h2><p>پرداخت‌های آنلاین، اشتراک‌های رو به پایان، بدهی‌های معوق و تولدها این‌جا نمایش داده می‌شوند.</p></div><?php else: ?>
  <ul class="notif-list">
    <?php foreach ($rows as $n): $new = $n['read_at'] === null; ?>
    <li class="notif notif-<?= e($n['kind']) ?><?= $new ? ' is-new' : '' ?>">
      <span class="notif-icon" aria-hidden="true"><?= icon(['payment' => 'wallet', 'plan' => 'ticket', 'overdue' => 'alert', 'birthday' => 'cake'][$n['kind']] ?? 'bell') ?></span>
      <form method="post" action="<?= e(url('notifications/read')) ?>" class="notif-body">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$n['id'] ?>"><input type="hidden" name="go" value="1">
        <button type="submit" class="notif-link"><strong><?= e($n['title']) ?></strong><?= $n['body'] ? '<span class="muted">' . e($n['body']) . '</span>' : '' ?></button>
        <small class="muted num"><?= e(Notify::KINDS[$n['kind']] ?? '') ?> · <?= e(ago_fa($n['created_at'])) ?></small>
      </form>
      <?php if ($new): ?><span class="badge badge-active">تازه</span><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
