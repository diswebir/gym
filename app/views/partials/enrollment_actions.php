<?php /** Row actions for one enrollment (admin). @var array $en (id, status, end_date) @var string $back */
$canRenew = $en['status'] !== 'active' || !empty($en['end_date']); ?>
<span class="row-actions">
  <a class="btn btn-sm btn-ghost" href="<?= e(url('enrollments/edit', ['id' => $en['id'], 'back' => $back])) ?>" aria-label="ویرایش ثبت‌نام"><?= icon('edit') ?><span class="hide-sm">ویرایش</span></a>
  <?php if ($canRenew): ?><a class="btn btn-sm btn-ghost" href="<?= e(url('enrollments/renew', ['id' => $en['id'], 'back' => $back])) ?>"><?= icon('refresh') ?><span><?= $en['status'] === 'active' ? 'تمدید' : 'ثبت‌نام مجدد' ?></span></a><?php endif; ?>
  <?php if ($en['status'] === 'active'): ?>
  <?= dialog_link('<span>پایان / لغو</span>', url('enrollments/end', ['id' => $en['id'], 'back' => $back]), 'tpl-enr-end', url('enrollments/end', ['id' => $en['id']]),
      'پایان یا لغو ثبت‌نام', trim(($en['first_name'] ?? '') . ' ' . ($en['last_name'] ?? '') . (isset($en['class_title']) ? ' — ' . $en['class_title'] : (isset($en['title']) ? ' — ' . $en['title'] : '')))) ?>
  <?php endif; ?>
</span>
