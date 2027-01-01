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
  <div class="form-actions"><button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button></div>
</form>
<section class="panel form-medium" aria-labelledby="ver-h">
  <h2 id="ver-h" class="section-title">نسخه</h2>
  <dl class="facts">
    <div><dt>نسخه برنامه</dt><dd class="num"><?= efa($version['app']) ?></dd></div>
    <div><dt>نسخه پایگاه داده</dt><dd class="num"><?= efa($version['schema']) ?></dd></div>
    <div><dt>PHP</dt><dd class="num" dir="ltr"><?= e(PHP_VERSION) ?></dd></div>
  </dl>
</section>
