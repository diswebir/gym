<div class="toolbar">
  <p class="muted">مدیران به همه بخش‌ها از جمله امور مالی دسترسی دارند. حساب ورود مربیان از صفحه <a href="<?= e(url('coaches')) ?>">مربیان</a> مدیریت می‌شود؛ مربی‌ها به بخش مالی دسترسی ندارند.</p>
  <a class="btn btn-primary" href="<?= e(url('users/form')) ?>"><?= icon('plus') ?><span>مدیر جدید</span></a>
</div>
<div class="table-wrap">
<table class="table responsive">
  <caption class="sr-only">کاربران سامانه</caption>
  <thead><tr><th scope="col">نام</th><th scope="col">نام کاربری</th><th scope="col">نقش</th><th scope="col">آخرین ورود</th><th scope="col">وضعیت</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
  <tbody>
  <?php foreach ($users as $u): $isMe = (int)$u['id'] === $me; ?>
  <tr<?= (int)$u['is_active'] ? '' : ' class="is-muted"' ?>>
    <td class="primary"><span class="cell-person"><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($u['full_name'])) ?></span><span><strong><?= e($u['full_name']) ?></strong><?php if ($isMe): ?> <span class="chip">شما</span><?php endif; ?><?php if ($u['role'] === 'coach' && $u['coach_name']): ?><span class="cell-sub">مربی: <?= e($u['coach_name']) ?></span><?php endif; ?></span></span></td>
    <td data-label="نام کاربری"><code dir="ltr"><?= e($u['username']) ?></code></td>
    <td data-label="نقش"><span class="badge <?= $u['role'] === 'admin' ? 'badge-admin' : '' ?>"><?= e(t('role.' . $u['role'])) ?></span></td>
    <td class="num" data-label="آخرین ورود"><?= $u['last_login_at'] ? e(ago_fa($u['last_login_at'])) : '<span class="muted">هرگز</span>' ?></td>
    <td data-label="وضعیت"><span class="badge badge-dot <?= (int)$u['is_active'] ? 'badge-active' : 'badge-off' ?>"><?= e(t((int)$u['is_active'] ? 'status.active' : 'status.inactive')) ?></span></td>
    <td class="actions">
      <?php if ($u['role'] === 'admin'): ?>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('users/form', ['id' => $u['id']])) ?>"><?= icon('edit') ?><span><?= e(t('common.edit')) ?></span></a>
        <?php if (!$isMe): ?>
        <form method="post" action="<?= e(url('users/toggle', ['id' => $u['id']])) ?>" class="inline"<?= (int)$u['is_active'] ? ' data-confirm="حساب «' . e($u['username']) . '» غیرفعال شود؟ این کاربر دیگر نمی‌تواند وارد شود." data-confirm-ok="غیرفعال کن"' : '' ?>>
          <?= csrf_field() ?><button type="submit" class="btn btn-sm<?= (int)$u['is_active'] ? ' btn-danger' : '' ?>"><?= (int)$u['is_active'] ? 'غیرفعال‌سازی' : 'فعال‌سازی' ?></button>
        </form>
        <?php endif; ?>
      <?php elseif ($u['coach_id']): ?>
        <a class="btn btn-sm btn-ghost" href="<?= e(url('coaches/form', ['id' => $u['coach_id']])) ?>">پروفایل مربی</a>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
