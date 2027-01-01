<section class="auth-card" aria-labelledby="fg-title">
  <div>
    <p class="eyebrow">پنل ورزشکار</p>
    <h1 id="fg-title" class="auth-title">بازیابی رمز عبور</h1>
    <?php if ($canSms): ?>
    <p class="muted"><?= $step === 'start' ? 'کد ملی یا موبایل ثبت‌شده در باشگاه را وارد کنید تا یک کد ۶ رقمی به موبایل شما پیامک شود.' : 'کد پیامک‌شده را وارد کنید و رمز تازه بسازید.' ?></p>
    <?php endif; ?>
  </div>
  <?php if (!$canSms): ?>
    <div class="callout"><?= icon('phone') ?><div><h2>برای بازیابی رمز با باشگاه تماس بگیرید</h2>
      <p>ارسال پیامک در این باشگاه فعال نیست. پذیرش باشگاه برایتان کد فعال‌سازی تازه صادر می‌کند<?= $clubPhone !== '' ? '؛ تلفن: <a href="tel:' . e($clubPhone) . '" dir="ltr" class="num">' . e(fa($clubPhone)) . '</a>' : '' ?>.</p></div></div>
    <p class="auth-switch"><a href="<?= e(url('portal/activate')) ?>">کد فعال‌سازی دارم</a> · <a href="<?= e(url('portal/login')) ?>">بازگشت به ورود</a></p>
  <?php else: ?>
    <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if ($info !== ''): ?><div class="flash flash-info" role="status"><?= e($info) ?></div><?php endif; ?>
    <?php if ($step === 'start'): ?>
    <form method="post" action="<?= e(url('portal/forgot')) ?>" class="stack" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="send">
      <div class="field"><label for="login">کد ملی یا موبایل</label>
        <input id="login" name="login" type="text" inputmode="numeric" dir="ltr" autocomplete="username" maxlength="14" required value="<?= e(fa($login)) ?>" autofocus<?= aria_err($errors, 'login') ?>><?= field_error($errors, 'login') ?></div>
      <button type="submit" class="btn btn-primary btn-lg btn-block"><?= icon('sms') ?><span>ارسال کد</span></button>
    </form>
    <?php else: ?>
    <form method="post" action="<?= e(url('portal/forgot')) ?>" class="stack" novalidate>
      <?= csrf_field() ?><input type="hidden" name="action" value="reset">
      <p class="muted small">برای: <strong dir="ltr" class="num"><?= e(fa($login)) ?></strong> · <a href="<?= e(url('portal/forgot', ['step' => 'start'])) ?>">تغییر</a></p>
      <div class="field"><label for="code">کد ۶ رقمی</label>
        <input id="code" name="code" type="text" inputmode="numeric" dir="ltr" maxlength="8" required autocomplete="one-time-code" class="code-input num" placeholder="------"<?= aria_err($errors, 'code') ?>><?= field_error($errors, 'code') ?></div>
      <div class="field"><label for="password">رمز عبور جدید</label><input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password') ?>><?= field_error($errors, 'password') ?><p class="hint">حداقل ۸ کاراکتر، شامل عدد و حرف.</p></div>
      <div class="field"><label for="password2">تکرار رمز عبور</label><input id="password2" name="password2" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password2') ?>><?= field_error($errors, 'password2') ?></div>
      <button type="submit" class="btn btn-primary btn-lg btn-block">تغییر رمز و ورود</button>
    </form>
    <form method="post" action="<?= e(url('portal/forgot')) ?>" class="auth-switch">
      <?= csrf_field() ?><input type="hidden" name="action" value="resend">
      کد نرسید؟ <button type="submit" class="link-btn link">ارسال دوباره</button> <span class="muted small">(حداکثر ۳ بار در ساعت)</span>
    </form>
    <?php endif; ?>
    <p class="auth-switch"><a href="<?= e(url('portal/login')) ?>">بازگشت به ورود</a></p>
  <?php endif; ?>
</section>
