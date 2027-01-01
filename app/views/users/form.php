<?php $crumbs = [[t('nav.users'), url('users')]]; $isMe = (int)$u['id'] === $me; ?>
<form method="post" action="<?= e(url('users/save', ['id' => $u['id']])) ?>" class="panel form-narrow stack" novalidate>
  <?= csrf_field() ?>
  <div class="form-section">
    <div class="field">
      <label for="full_name">نام و نام خانوادگی <span class="req" aria-hidden="true">*</span></label>
      <input id="full_name" name="full_name" type="text" maxlength="150" required value="<?= e($u['full_name']) ?>"<?= aria_err($errors, 'full_name') ?>>
      <?= field_error($errors, 'full_name') ?>
    </div>
    <div class="field">
      <label for="username">نام کاربری (انگلیسی) <span class="req" aria-hidden="true">*</span></label>
      <input id="username" name="username" type="text" dir="ltr" maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false" required value="<?= e($u['username']) ?>"<?= aria_err($errors, 'username') ?>>
      <?= field_error($errors, 'username') ?>
    </div>
    <div class="field">
      <label for="mobile">موبایل <span class="req" aria-hidden="true">*</span></label>
      <input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="09xxxxxxxxx" required value="<?= e((string)($u['mobile'] ?? '')) ?>"<?= aria_err($errors, 'mobile') ?>>
      <?= field_error($errors, 'mobile') ?>
    </div>
  </div>
  <div class="form-section">
    <h2><?= $u['id'] ? 'تغییر رمز عبور' : 'رمز عبور' ?></h2>
    <?php if ($u['id']): ?><p class="hint">برای حفظ رمز فعلی، این دو فیلد را خالی بگذارید.</p><?php endif; ?>
    <div class="row-2">
      <div class="field">
        <label for="password">رمز عبور<?= $u['id'] ? ' جدید' : '' ?></label>
        <input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" minlength="8"<?= $u['id'] ? '' : ' required' ?><?= aria_err($errors, 'password') ?>>
        <?= field_error($errors, 'password') ?>
      </div>
      <div class="field">
        <label for="password2">تکرار رمز</label>
        <input id="password2" name="password2" type="password" dir="ltr" autocomplete="new-password"<?= aria_err($errors, 'password2') ?>>
        <?= field_error($errors, 'password2') ?>
      </div>
    </div>
    <p class="hint">حداقل ۸ کاراکتر.</p>
  </div>
  <div class="form-section">
    <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)(int)$u['is_active']) ?><?= $isMe ? ' disabled' : '' ?>> حساب فعال است</label>
    <?php if ($isMe): ?><input type="hidden" name="is_active" value="1"><p class="hint">حساب خودتان را نمی‌توانید غیرفعال کنید.</p><?php endif; ?>
    <?= field_error($errors, 'is_active') ?>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e(url('users')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
