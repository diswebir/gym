<section class="auth-card" aria-labelledby="login-title">
  <div>
    <p class="eyebrow">پنل ورزشکار</p>
    <h1 id="login-title" class="auth-title">ورود ورزشکاران</h1>
    <p class="muted">با کد ملی یا شماره موبایل ثبت‌شده در باشگاه وارد شوید.</p>
  </div>
  <?php if ($error !== ''): ?><div class="flash flash-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="<?= e(url('portal/login')) ?>" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="login">کد ملی یا موبایل</label>
      <input id="login" name="login" type="text" inputmode="numeric" dir="ltr" autocomplete="username" maxlength="14" required value="<?= e(fa($login)) ?>" autofocus placeholder="۰۹۱۲۱۲۳۴۵۶۷">
    </div>
    <div class="field">
      <label for="password">رمز عبور</label>
      <span class="pw-field">
        <input id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required>
        <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="نمایش رمز" aria-pressed="false"><?= icon('eye') ?></button>
      </span>
    </div>
    <button type="submit" class="btn btn-primary btn-lg btn-block">ورود</button>
  </form>
  <p class="auth-switch"><a href="<?= e(url('portal/forgot', ['step' => 'start'])) ?>">رمز را فراموش کرده‌اید؟</a></p>
  <p class="auth-switch">کد فعال‌سازی از باشگاه گرفته‌اید؟ <a href="<?= e(url('portal/activate')) ?>">فعال‌سازی پنل و ساخت رمز</a></p>
  <p class="auth-foot">مربی یا مدیر هستید؟ <a href="<?= e(url('auth/login')) ?>">ورود کارکنان</a></p>
</section>
