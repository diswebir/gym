<section class="login-card" aria-labelledby="login-title">
  <div class="login-head">
    <span class="brand-mark brand-mark-lg" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span>
    <div>
      <h1 id="login-title"><?= e(APP_NAME) ?></h1>
      <p class="muted">برای ادامه وارد حساب کاربری خود شوید.</p>
    </div>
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
      <input id="password" name="password" type="password" dir="ltr" autocomplete="current-password" required>
    </div>
    <button type="submit" class="btn btn-primary btn-block">ورود</button>
  </form>
</section>
