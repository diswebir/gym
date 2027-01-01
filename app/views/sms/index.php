<?php
$on = static fn(string $k) => setting('sms_on_' . $k, '0') === '1';
$stBadge = ['sent' => ['badge-paid', 'ارسال شد'], 'failed' => ['badge-overdue', 'ناموفق'], 'logged' => ['badge-unpaid', 'ثبت آزمایشی']];
?>
<?php if ($forced): ?>
<section class="callout callout-warn" role="status"><span class="callout-icon" aria-hidden="true"><?= icon('info') ?></span>
  <div class="grow"><h2>حالت آزمایشی سرور فعال است</h2><p>متغیر محیطی GYM_SMS_FORCE_LOG روی سرور تنظیم شده؛ هیچ پیامکی واقعاً ارسال نمی‌شود و همه در گزارش ثبت می‌شوند.</p></div></section>
<?php elseif ($driver === 'log'): ?>
<section class="callout" role="status"><span class="callout-icon" aria-hidden="true"><?= icon('sms') ?></span>
  <div class="grow"><h2>پیامک‌ها هنوز ارسال نمی‌شوند</h2><p>سرویس روی «فقط ثبت در گزارش» است. برای ارسال واقعی، یکی از سرویس‌های کاوه‌نگار، آی‌پی‌پنل (فراز اس‌ام‌اس) یا ملی‌پیامک را انتخاب و کلید API را وارد کنید.</p></div></section>
<?php endif; ?>

<section class="stat-grid" aria-label="پیامک‌های ۳۰ روز اخیر">
  <a class="stat stat-ok" href="<?= e(url('sms/log', ['status' => 'sent'])) ?>"><span class="stat-label">ارسال‌شده (۳۰ روز)</span><span class="stat-num num"><?= efa((int)($counts['sent'] ?? 0)) ?></span></a>
  <a class="stat<?= (int)($counts['failed'] ?? 0) ? ' stat-alert' : '' ?>" href="<?= e(url('sms/log', ['status' => 'failed'])) ?>"><span class="stat-label">ناموفق</span><span class="stat-num num"><?= efa((int)($counts['failed'] ?? 0)) ?></span></a>
  <a class="stat" href="<?= e(url('sms/log', ['status' => 'logged'])) ?>"><span class="stat-label">ثبت آزمایشی</span><span class="stat-num num"><?= efa((int)($counts['logged'] ?? 0)) ?></span></a>
  <div class="stat"><span class="stat-label">سرویس فعلی</span><span class="stat-num stat-text"><?= e(Sms::DRIVERS[$driver] ?? $driver) ?></span></div>
</section>

<form method="post" action="<?= e(url('sms/settings')) ?>" class="grid-2 grid-wide-first" novalidate>
  <?= csrf_field() ?>
  <div class="stack">
    <section class="panel" aria-labelledby="prov-h">
      <h2 id="prov-h" class="section-title"><?= icon('settings') ?>سرویس‌دهنده</h2>
      <div class="stack">
        <fieldset class="field">
          <legend>سرویس پیامک</legend>
          <div class="provider-grid">
            <?php foreach (Sms::DRIVERS as $k => $label): ?>
            <label class="provider<?= $savedDriver === $k ? ' is-on' : '' ?>"><input type="radio" name="driver" value="<?= e($k) ?>"<?= checked($savedDriver === $k) ?>><span><strong><?= e($label) ?></strong><small><?= $k === 'log' ? 'برای آزمایش؛ هیچ پیامکی ارسال نمی‌شود' : ($k === 'kavenegar' ? 'api.kavenegar.com — کلید API از پنل' : ($k === 'ippanel' ? 'edge.ippanel.com — توکن دسترسی' : 'console.melipayamak.com — توکن کنسول')) ?></small></span></label>
            <?php endforeach; ?>
          </div>
          <?= field_error($errors, 'driver') ?>
        </fieldset>
        <div class="row-2">
          <div class="field">
            <label for="api_key">کلید API / توکن</label>
            <input id="api_key" name="api_key" type="password" dir="ltr" autocomplete="off" placeholder="<?= $hasKey ? '•••••••• (ذخیره شده؛ برای تغییر وارد کنید)' : 'کلید را از پنل سرویس کپی کنید' ?>"<?= aria_err($errors, 'api_key') ?>>
            <?= field_error($errors, 'api_key') ?>
            <p class="hint">کلید رمزنگاری‌شده (با کلید یکتای همین نصب) ذخیره می‌شود و هرگز دوباره نمایش داده نمی‌شود.</p>
            <?php if ($hasKey): ?><label class="check small"><input type="checkbox" name="clear_key" value="1"> حذف کلید ذخیره‌شده</label><?php endif; ?>
          </div>
          <div class="field">
            <label for="sender">شماره خط ارسال</label>
            <input id="sender" name="sender" type="text" inputmode="numeric" dir="ltr" maxlength="20" value="<?= e(fa($sender)) ?>" placeholder="۳۰۰۰۵۰۵"<?= aria_err($errors, 'sender') ?>>
            <?= field_error($errors, 'sender') ?>
          </div>
        </div>
        <?php if (!$curl): ?><p class="callout callout-warn"><?= icon('alert') ?><span>افزونه cURL روی این هاست فعال نیست؛ ارسال از راه اتصال مستقیم PHP انجام می‌شود که روی برخی هاست‌ها بسته است. در صورت خطا، فعال‌سازی cURL را از پشتیبانی هاست بخواهید.</span></p><?php endif; ?>
        <p class="hint">با یک سرویس واقعی، ورزشکاران می‌توانند رمز پنل را با کد پیامکی خودشان بازیابی کنند. در حالت «فقط ثبت» به آن‌ها گفته می‌شود با باشگاه تماس بگیرند.</p>
      </div>
    </section>

    <section class="panel" aria-labelledby="tpl-h">
      <h2 id="tpl-h" class="section-title"><?= icon('edit') ?>متن پیام‌ها</h2>
      <p class="hint">متغیرها داخل آکولاد جایگزین می‌شوند. خالی گذاشتن، متن پیش‌فرض را برمی‌گرداند.</p>
      <div class="stack">
        <?php foreach (Sms::TEMPLATES as $kind => [$label, $default, $vars]): $val = Sms::template($kind); ?>
        <div class="field">
          <label for="tpl-<?= e($kind) ?>"><?= e($label) ?></label>
          <textarea id="tpl-<?= e($kind) ?>" name="tpl[<?= e($kind) ?>]" rows="2" maxlength="500"<?= aria_err($errors, 'tpl_' . $kind) ?>><?= e($val) ?></textarea>
          <p class="hint tpl-vars" dir="ltr"><?= e($vars) ?></p>
          <?= field_error($errors, 'tpl_' . $kind) ?>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>

  <div class="stack">
    <section class="panel" aria-labelledby="trig-h">
      <h2 id="trig-h" class="section-title"><?= icon('check') ?>چه زمانی پیامک برود؟</h2>
      <div class="stack">
      <div class="stack-sm">
        <label class="check"><input type="checkbox" name="on[enroll]" value="1"<?= checked($on('enroll')) ?>> تأیید ثبت‌نام در کلاس</label>
        <label class="check"><input type="checkbox" name="on[payment]" value="1"<?= checked($on('payment')) ?>> رسید پرداخت</label>
        <label class="check"><input type="checkbox" name="on[cancel]" value="1"<?= checked($on('cancel')) ?>> پیش‌فرض «اطلاع‌رسانی» هنگام تعطیلی جلسه</label>
        <label class="check"><input type="checkbox" name="on[debt_auto]" value="1"<?= checked($on('debt_auto')) ?>> یادآوری خودکار بدهی معوق (روزی یک بار)</label>
        <label class="check"><input type="checkbox" name="on[plan_auto]" value="1"<?= checked($on('plan_auto')) ?>> هشدار پایان اشتراک (یک بار برای هر اشتراک، ۷ روز یا ۲ جلسه مانده)</label>
      </div>
      <div class="field">
        <label for="interval">فاصله یادآوری بدهی به هر نفر (روز)</label>
        <input id="interval" name="interval" type="text" inputmode="numeric" dir="ltr" maxlength="2" value="<?= e(fa((string)$interval)) ?>"<?= aria_err($errors, 'interval') ?>>
        <?= field_error($errors, 'interval') ?>
        <p class="hint">یادآوری خودکار با اولین ورود مدیر در هر روز اجرا می‌شود (بدون نیاز به cron)، حداکثر ۳۰ پیامک در هر اجرا، فقط برای بدهی‌های از سررسید گذشته.</p>
      </div>
      <button type="submit" class="btn btn-primary"><?= icon('check') ?><span>ذخیره تنظیمات پیامک</span></button>
      </div>
    </section>
  </div>
</form>

<div class="grid-2 grid-narrow-first">
  <section class="panel" aria-labelledby="test-h">
    <h2 id="test-h" class="section-title"><?= icon('sms') ?>ارسال آزمایشی</h2>
    <form method="post" action="<?= e(url('sms/test')) ?>" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field"><label for="t-mobile">شماره موبایل</label><input id="t-mobile" name="mobile" type="tel" inputmode="numeric" dir="ltr" maxlength="14" placeholder="۰۹۱۲۱۲۳۴۵۶۷" required></div>
      <button type="submit" class="btn">ارسال پیام آزمایشی</button>
    </form>
  </section>
  <section class="panel panel-flush" aria-labelledby="rec-h">
    <header class="panel-head"><h2 id="rec-h">آخرین پیامک‌ها</h2><a class="link" href="<?= e(url('sms/log')) ?>">گزارش کامل</a></header>
    <?php if (!$recent): ?><div class="empty-inline"><?= icon('sms') ?><span>هنوز پیامکی ثبت نشده است.</span></div><?php else: ?>
    <ul class="list sms-list">
      <?php foreach ($recent as $r): [$bc, $bl] = $stBadge[$r['status']]; ?>
      <li class="list-row"><span class="grow"><strong><?= $r['first_name'] ? e($r['first_name'] . ' ' . $r['last_name']) : '<span class="num" dir="ltr">' . efa($r['mobile']) . '</span>' ?></strong>
        <small class="muted block clamp"><?= e($r['body']) ?></small><?php if ($r['error']): ?><small class="text-danger block"><?= e($r['error']) ?></small><?php endif; ?></span>
        <span class="sms-meta"><span class="badge badge-dot <?= e($bc) ?>"><?= e($bl) ?></span><small class="muted num"><?= e(ago_fa($r['created_at'])) ?></small></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>
