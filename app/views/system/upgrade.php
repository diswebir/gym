<section class="auth-card upgrade-card" aria-labelledby="up-title">
  <div class="auth-brand-inline">
    <span class="brand-mark" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span>
    <span><?= e(APP_NAME) ?></span>
  </div>
  <h1 id="up-title" class="auth-title">به‌روزرسانی پایگاه داده</h1>
  <p class="muted">فایل‌های نسخه <?= efa(APP_VERSION) ?> روی هاست قرار گرفته‌اند. پیش از ادامه، ساختار پایگاه داده باید به‌روز شود. اطلاعات فعلی شما حفظ می‌شود.</p>
  <dl class="upgrade-versions">
    <div><dt>نسخه فعلی پایگاه داده</dt><dd class="num"><?= efa($current) ?></dd></div>
    <div aria-hidden="true" class="upgrade-arrow"><?= icon('chevron', 'icon') ?></div>
    <div><dt>نسخه جدید</dt><dd class="num"><?= efa($latest) ?></dd></div>
  </dl>
  <ul class="checklist">
    <li>جدول‌های شهریه، پرداخت و گزارش فعالیت ساخته می‌شوند.</li>
    <li>شهریه‌ها فقط از امروز به بعد صادر می‌شوند؛ بدهی‌های قبلی را می‌توانید دستی ثبت کنید.</li>
    <li>عملیات تکرارپذیر است: اگر قطع شد، دوباره اجرا کنید.</li>
  </ul>
  <p class="note-box small">توصیه: پیش از اجرا از پایگاه داده در cPanel ← phpMyAdmin ← Export پشتیبان بگیرید.</p>
  <form method="post" action="<?= e(url('system/migrate')) ?>" class="stack" data-busy>
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary btn-lg btn-block" data-busy-label="در حال به‌روزرسانی…">اجرای به‌روزرسانی</button>
  </form>
  <form method="post" action="<?= e(url('auth/logout')) ?>" class="center">
    <?= csrf_field() ?><button type="submit" class="link-btn small">خروج</button>
  </form>
</section>
