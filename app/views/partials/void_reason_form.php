<?php /** Void with a mandatory reason. @var string $action @var bool $inDialog @var string $cancelUrl @var string $okLabel */ ?>
<form method="post" action="<?= e($action ?? '') ?>" class="stack dialog-form">
  <?= csrf_field() ?>
  <div class="field">
    <label for="<?= e($fid = 'reason-' . bin2hex(random_bytes(3))) ?>">علت ابطال <span class="req" aria-hidden="true">*</span></label>
    <textarea id="<?= e($fid) ?>" name="reason" rows="3" maxlength="255" minlength="3" required placeholder="مثلاً: ثبت تکراری، مبلغ اشتباه، انصراف ورزشکار"><?= e($reason ?? '') ?></textarea>
    <p class="hint">علت در سابقه مالی و گزارش فعالیت‌ها ثبت می‌شود و قابل حذف نیست.</p>
    <?= field_error($errors ?? [], 'reason') ?>
  </div>
  <div class="dialog-actions">
    <?php if (!empty($inDialog)): ?><button type="button" class="btn" data-dialog-close>انصراف</button><?php else: ?><a class="btn" href="<?= e($cancelUrl ?? url('finance')) ?>">انصراف</a><?php endif; ?>
    <button type="submit" class="btn btn-danger"><?= e($okLabel ?? 'باطل کن') ?></button>
  </div>
</form>
