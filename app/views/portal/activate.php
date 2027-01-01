<section class="auth-card" aria-labelledby="act-title">
  <div>
    <p class="eyebrow">پنل ورزشکار</p>
    <h1 id="act-title" class="auth-title">فعال‌سازی پنل</h1>
    <p class="muted">کد ۸ حرفی که باشگاه داده (پیامک یا کاغذ) را وارد کنید و رمز دلخواهتان را بسازید. کد یک‌بار مصرف است.</p>
  </div>
  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('portal/activate')) ?>" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field"><label for="login">کد ملی یا موبایل</label><input id="login" name="login" type="text" inputmode="numeric" dir="ltr" maxlength="14" required value="<?= e(fa($login)) ?>" autocomplete="username"></div>
    <div class="field"><label for="code">کد فعال‌سازی</label><input id="code" name="code" type="text" dir="ltr" maxlength="12" required autocomplete="one-time-code" autocapitalize="characters" placeholder="ABCD-2345" class="code-input"></div>
    <div class="field"><label for="password">رمز عبور جدید</label><input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password') ?>><?= field_error($errors, 'password') ?><p class="hint">حداقل ۸ کاراکتر، شامل عدد و حرف.</p></div>
    <div class="field"><label for="password2">تکرار رمز عبور</label><input id="password2" name="password2" type="password" dir="ltr" autocomplete="new-password" required<?= aria_err($errors, 'password2') ?>><?= field_error($errors, 'password2') ?></div>
    <button type="submit" class="btn btn-primary btn-lg btn-block">فعال‌سازی و ورود</button>
  </form>
  <p class="auth-switch"><a href="<?= e(url('portal/login')) ?>">بازگشت به ورود</a></p>
</section>
