<form method="post" action="<?= e(url('settings/save')) ?>" class="panel form-medium stack" novalidate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>امور مالی</h2>
    <fieldset class="field">
      <legend>واحد نمایش مبالغ</legend>
      <div class="seg">
        <label><input type="radio" name="currency" value="toman"<?= checked($s['currency'] === 'toman') ?>><span>تومان</span></label>
        <label><input type="radio" name="currency" value="rial"<?= checked($s['currency'] === 'rial') ?>><span>ریال</span></label>
      </div>
      <p class="hint">مبالغ در پایگاه داده به تومان ذخیره می‌شوند؛ با انتخاب ریال، همه نمایش‌ها، ورودی‌ها، رسیدها و خروجی‌ها ×۱۰ می‌شوند.</p>
    </fieldset>
    <div class="field">
      <label for="billing_j">شروع صدور خودکار شهریه</label>
      <?= jdate_input('billing_j', $s['billing_j'], $errors, true) ?>
      <p class="hint">برای دوره‌هایی که قبل از این تاریخ شروع شده‌اند صورتحساب خودکار ساخته نمی‌شود (بدهی‌های قدیمی را دستی ثبت کنید).</p>
      <?= field_error($errors, 'billing_j') ?>
    </div>
  </div>
  <div class="form-section">
    <h2>سربرگ رسید</h2>
    <div class="row-2">
      <div class="field"><label for="club_phone">تلفن باشگاه</label><input id="club_phone" name="club_phone" type="tel" dir="ltr" maxlength="15" value="<?= e(fa($s['club_phone'])) ?>"<?= aria_err($errors, 'club_phone') ?>><?= field_error($errors, 'club_phone') ?></div>
      <div class="field"><label for="club_address">نشانی</label><input id="club_address" name="club_address" type="text" maxlength="250" value="<?= e($s['club_address']) ?>"></div>
    </div>
    <div class="field"><label for="receipt_note">متن پایین رسید</label><input id="receipt_note" name="receipt_note" type="text" maxlength="300" placeholder="مثلاً: شهریه پرداخت‌شده قابل استرداد نیست." value="<?= e($s['receipt_note']) ?>"></div>
  </div>
  <div class="form-section">
    <h2>نشانی عمومی سامانه</h2>
    <div class="field">
      <label for="public_base_url">نشانی اینترنتی (برای لینک پیامک، QR کارت و بازگشت از درگاه)</label>
      <input id="public_base_url" name="public_base_url" type="url" dir="ltr" maxlength="200" placeholder="<?= e($detected) ?>" value="<?= e($s['public_base_url']) ?>"<?= aria_err($errors, 'public_base_url') ?>>
      <?= field_error($errors, 'public_base_url') ?>
      <p class="hint">خالی = تشخیص خودکار از همین درخواست: <code dir="ltr"><?= e($detected) ?></code>. اگر سایت پشت دامنه یا مسیر دیگری باز می‌شود (یا https دارد)، نشانی درست را این‌جا ثابت کنید.</p>
    </div>
  </div>
  <div class="form-actions"><button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button></div>
</form>

<form method="post" action="<?= e(url('settings/payment')) ?>" class="panel form-medium stack" id="pay" novalidate>
  <?= csrf_field() ?>
  <div class="form-section">
    <h2>پرداخت آنلاین شهریه</h2>
    <p class="hint">ورزشکاران از پنل خود مانده یا صورتحساب‌هایشان را با درگاه بانکی می‌پردازند؛ مبلغ همیشه در سرور از روی حساب محاسبه می‌شود و پس از تأیید درگاه، رسید خودکار ثبت می‌شود.</p>
    <fieldset class="field">
      <legend>درگاه</legend>
      <div class="provider-grid provider-grid-3">
        <?php foreach (Payment::GATEWAYS as $k => $label): ?>
        <label class="provider<?= $pay['gateway'] === $k ? ' is-on' : '' ?>"><input type="radio" name="gateway" value="<?= e($k) ?>"<?= checked($pay['gateway'] === $k) ?>><span><strong><?= e($label) ?></strong><small><?= $k === 'none' ? 'دکمه پرداخت در پنل نمایش داده نمی‌شود' : ($k === 'zarinpal' ? 'payment.zarinpal.com — REST v4' : 'gateway.zibal.ir') ?></small></span></label>
        <?php endforeach; ?>
      </div>
      <?= field_error($payErrors, 'gateway') ?>
    </fieldset>
    <div class="field">
      <label for="merchant">شناسه پذیرنده (مرچنت)</label>
      <input id="merchant" name="merchant" type="password" dir="ltr" autocomplete="off" maxlength="64" placeholder="<?= $pay['hasMerchant'] ? '•••••••• (ذخیره شده؛ برای تغییر وارد کنید)' : 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx' ?>"<?= aria_err($payErrors, 'merchant') ?>>
      <?= field_error($payErrors, 'merchant') ?>
      <p class="hint">رمزنگاری‌شده ذخیره می‌شود و دوباره نمایش داده نمی‌شود.</p>
      <?php if ($pay['hasMerchant']): ?><label class="check small"><input type="checkbox" name="clear_merchant" value="1"> حذف مرچنت ذخیره‌شده</label><?php endif; ?>
    </div>
    <label class="check"><input type="checkbox" name="sandbox" value="1"<?= checked($pay['sandbox']) ?>> حالت آزمایشی (سندباکس؛ پولی جابه‌جا نمی‌شود)</label>
    <p class="hint">نشانی بازگشت از درگاه: <code dir="ltr"><?= e($pay['callback']) ?></code> — در پنل درگاه، دامنه همین نشانی را ثبت کنید.</p>
  </div>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">ذخیره تنظیمات پرداخت</button>
    <a class="btn btn-ghost" href="<?= e(url('pay/transactions')) ?>"><?= icon('receipt') ?><span>تراکنش‌های آنلاین</span></a>
    <span class="badge <?= $pay['enabled'] ? 'badge-active' : 'badge-off' ?>"><?= $pay['enabled'] ? ($pay['sandbox'] ? 'فعال (آزمایشی)' : 'فعال') : 'غیرفعال' ?></span>
  </div>
</form>
<section class="panel form-medium" aria-labelledby="ver-h">
  <h2 id="ver-h" class="section-title">نسخه</h2>
  <dl class="facts">
    <div><dt>نسخه برنامه</dt><dd class="num"><?= efa($version['app']) ?></dd></div>
    <div><dt>نسخه پایگاه داده</dt><dd class="num"><?= efa($version['schema']) ?></dd></div>
    <div><dt>PHP</dt><dd class="num" dir="ltr"><?= e(PHP_VERSION) ?></dd></div>
  </dl>
</section>
