<section class="panel form-narrow">
  <dl class="facts">
    <div><dt>نام</dt><dd><?= e($u['full_name']) ?></dd></div>
    <div><dt>نام کاربری</dt><dd dir="ltr"><code><?= e($u['username']) ?></code></dd></div>
    <div><dt>نقش</dt><dd><?= e(t('role.' . $u['role'])) ?></dd></div>
  </dl>
</section>
<form method="post" action="<?= e(url('account')) ?>" class="panel form-narrow stack" novalidate id="mobile-form">
  <?= csrf_field() ?>
  <h2 class="section-title">شماره موبایل</h2>
  <div class="field">
    <label for="mobile">موبایل <span class="req" aria-hidden="true">*</span></label>
    <input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="09xxxxxxxxx" required value="<?= e($mobile) ?>"<?= aria_err($errors, 'mobile') ?>>
    <p class="hint">الزامی؛ مثل ۰۹۱۲۱۲۳۴۵۶۷.</p>
    <?= field_error($errors, 'mobile') ?>
  </div>
  <div class="form-actions"><button type="submit" class="btn btn-primary">ذخیره موبایل</button></div>
</form>
<form method="post" action="<?= e(url('account')) ?>" class="panel form-narrow stack" novalidate>
  <?= csrf_field() ?>
  <h2 class="section-title">تغییر رمز عبور</h2>
  <div class="field">
    <label for="current">رمز عبور فعلی</label>
    <input id="current" name="current" type="password" dir="ltr" autocomplete="current-password" required<?= aria_err($errors, 'current') ?>>
    <?= field_error($errors, 'current') ?>
  </div>
  <div class="field">
    <label for="new">رمز عبور جدید</label>
    <input id="new" name="new" type="password" dir="ltr" autocomplete="new-password" minlength="8" required<?= aria_err($errors, 'new') ?>>
    <p class="hint">حداقل ۸ کاراکتر.</p>
    <?= field_error($errors, 'new') ?>
  </div>
  <div class="field">
    <label for="confirm">تکرار رمز عبور جدید</label>
    <input id="confirm" name="confirm" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'confirm') ?>>
    <?= field_error($errors, 'confirm') ?>
  </div>
  <div class="form-actions"><button type="submit" class="btn btn-primary">تغییر رمز</button></div>
</form>
