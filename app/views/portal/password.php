<section class="panel form-narrow" aria-labelledby="pw-h">
  <h2 id="pw-h" class="section-title"><?= icon('key') ?>تغییر رمز پنل</h2>
  <form method="post" action="<?= e(url('portal/password')) ?>" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field"><label for="current">رمز فعلی</label><input id="current" name="current" type="password" dir="ltr" autocomplete="current-password" required<?= aria_err($errors, 'current') ?>><?= field_error($errors, 'current') ?></div>
    <div class="field"><label for="password">رمز جدید</label><input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password') ?>><?= field_error($errors, 'password') ?><p class="hint">حداقل ۸ کاراکتر، شامل عدد و حرف.</p></div>
    <div class="field"><label for="password2">تکرار رمز جدید</label><input id="password2" name="password2" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password2') ?>><?= field_error($errors, 'password2') ?></div>
    <button type="submit" class="btn btn-primary">ذخیره رمز</button>
  </form>
</section>
<section class="panel form-narrow" aria-labelledby="me-h">
  <h2 id="me-h" class="section-title">اطلاعات من</h2>
  <dl class="facts">
    <div><dt>نام</dt><dd><?= e($me['first_name'] . ' ' . $me['last_name']) ?></dd></div>
    <?php if ($me['national_code']): ?><div><dt>کد ملی</dt><dd class="num" dir="ltr"><?= efa($me['national_code']) ?></dd></div><?php endif; ?>
    <?php if ($me['mobile']): ?><div><dt>موبایل</dt><dd class="num" dir="ltr"><?= efa($me['mobile']) ?></dd></div><?php endif; ?>
    <?php if ($me['birth_date']): ?><div><dt>تولد</dt><dd class="num"><?= e(jdate_long($me['birth_date'])) ?></dd></div><?php endif; ?>
  </dl>
  <?php if (!$me['mobile']): ?>
  <form method="post" action="<?= e(url('portal/password')) ?>" class="stack" novalidate id="mobile-form">
    <?= csrf_field() ?>
    <div class="field"><label for="mobile">شماره موبایل <span class="req" aria-hidden="true">*</span></label><input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="09xxxxxxxxx" required<?= aria_err($errors, 'mobile') ?>><?= field_error($errors, 'mobile') ?><p class="hint">شماره موبایل شما ثبت نشده است؛ ثبت آن الزامی است (مثل ۰۹۱۲۱۲۳۴۵۶۷).</p></div>
    <button type="submit" class="btn btn-primary">ثبت موبایل</button>
  </form>
  <?php endif; ?>
  <p class="hint">برای اصلاح این اطلاعات با باشگاه تماس بگیرید.</p>
</section>
