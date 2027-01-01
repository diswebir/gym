<section class="auth-card" aria-labelledby="login-title">
  <div>
    <h1 id="login-title" class="auth-title">ورود به پنل باشگاه</h1>
    <p class="muted">نام کاربری و رمز عبوری را که مدیر باشگاه برایتان ساخته وارد کنید.</p>
  </div>
  <?php if ($error !== ''): ?>
  <div class="flash flash-error" role="alert"><?= e($error) ?></div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('auth/login')) ?>" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="username">نام کاربری</label>
      <input id="username" name="username" type="text" dir="ltr" autocomplete="username" autocapitalize="none" spellcheck="false" required value="<?= e($username) ?>" autofocus>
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
  <p class="auth-switch">ورزشکار هستید؟ <a href="<?= e(url('portal/login')) ?>">ورود به پنل ورزشکار</a></p>
  <p class="auth-foot">پس از ۵ تلاش ناموفق، ورود به مدت ۱۵ دقیقه بسته می‌شود · نسخه <?= efa(APP_VERSION) ?></p>
</section>
