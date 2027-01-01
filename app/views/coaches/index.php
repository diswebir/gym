<div class="toolbar">
  <p class="muted">مربیان، رشته‌ها و دسترسی ورود آن‌ها. مربی با حساب خودش فقط کلاس‌ها و ورزشکاران خودش را می‌بیند.</p>
  <a class="btn btn-primary" href="<?= e(url('coaches/form')) ?>"><?= icon('plus') ?><span>مربی جدید</span></a>
</div>

<?php if (!$coaches): ?>
<div class="empty-state"><span class="empty-icon"><?= icon('coaches') ?></span><h2>هنوز مربی‌ای ثبت نشده است</h2><p>برای هر مربی می‌توانید حساب ورود بسازید تا حضور و غیاب و ارزیابی کلاس‌های خودش را ثبت کند.</p><a class="btn btn-primary" href="<?= e(url('coaches/form')) ?>"><?= icon('plus') ?><span>مربی جدید</span></a></div>
<?php else: ?>
<div class="table-wrap">
<table class="table responsive">
  <caption class="sr-only">فهرست مربیان</caption>
  <thead><tr><th scope="col">نام</th><th scope="col">رشته‌ها</th><th scope="col">کلاس فعال</th><th scope="col">موبایل</th><th scope="col">حساب ورود</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
  <tbody>
  <?php foreach ($coaches as $c): ?>
  <tr<?= (int)$c['is_active'] ? '' : ' class="is-muted"' ?>>
    <td class="primary"><span class="cell-person"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($c['full_name'])) ?></span><strong><?= e($c['full_name']) ?></strong><?php if (!(int)$c['is_active']): ?> <span class="badge badge-off"><?= e(t('status.inactive')) ?></span><?php endif; ?></span></td>
    <td data-label="رشته‌ها"><?= $c['sports'] ? e($c['sports']) : '<span class="muted">' . e(t('common.none')) . '</span>' ?></td>
    <td class="num" data-label="کلاس فعال"><?= efa($c['classes']) ?></td>
    <td class="num" data-label="موبایل"><span dir="ltr"><?= $c['mobile'] ? efa($c['mobile']) : '—' ?></span></td>
    <td data-label="حساب ورود"><?php if ($c['username']): ?><code dir="ltr"><?= e($c['username']) ?></code> <?= (int)$c['login_active'] ? '' : '<span class="badge badge-off">غیرفعال</span>' ?><?php else: ?><span class="muted">ندارد</span><?php endif; ?></td>
    <td class="actions"><a class="btn btn-sm btn-ghost" href="<?= e(url('coaches/form', ['id' => $c['id']])) ?>"><?= icon('edit') ?><span><?= e(t('common.edit')) ?></span></a></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
