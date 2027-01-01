<div class="kiosk" data-kiosk data-tz="<?= e(date_default_timezone_get()) ?>" data-lookup="<?= e(url('kiosk/lookup')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-jsqr="<?= e(asset('js/vendor/jsQR.js')) ?>">
  <section class="kiosk-scan" aria-label="شناسایی ورزشکار">
    <div class="seg kiosk-modes" role="tablist" aria-label="روش شناسایی">
      <button type="button" role="tab" aria-selected="true" aria-controls="k-cam" data-mode="camera"><?= icon('camera') ?><span>اسکن QR کارت</span></button>
      <button type="button" role="tab" aria-selected="false" aria-controls="k-typed" data-mode="typed"><?= icon('keypad') ?><span>کد ملی / موبایل</span></button>
    </div>

    <div id="k-cam" class="kiosk-camera" role="tabpanel" data-panel="camera">
      <div class="kiosk-viewfinder" data-viewfinder>
        <video playsinline muted data-video></video>
        <span class="kiosk-frame" aria-hidden="true"></span>
        <p class="kiosk-cam-msg" data-cam-msg>دوربین خاموش است</p>
      </div>
      <div class="kiosk-cam-actions">
        <button type="button" class="btn btn-accent btn-lg" data-cam-start><?= icon('camera') ?><span>روشن کردن دوربین</span></button>
        <label class="btn btn-lg kiosk-file"><?= icon('upload') ?><span>عکس از QR</span><input type="file" accept="image/*" capture="environment" data-qr-file></label>
      </div>
      <p class="hint">QR کارت ورزشکار را در کادر نگه دارید؛ پس از خواندن، صدای کوتاهی پخش می‌شود.</p>
    </div>

    <form id="k-typed" method="get" action="<?= e(url('')) ?>" class="kiosk-typed" role="tabpanel" data-panel="typed" data-typed-form>
      <input type="hidden" name="r" value="kiosk">
      <label for="kq">کد ملی یا شماره موبایل</label>
      <input id="kq" name="q" type="text" inputmode="numeric" dir="ltr" autocomplete="off" maxlength="14" class="kiosk-input num" value="<?= e(fa($q)) ?>" placeholder="۰۰۱۲۳۴۵۶۷۸">
      <div class="keypad" data-keypad aria-label="صفحه‌کلید عددی">
        <?php foreach (['1', '2', '3', '4', '5', '6', '7', '8', '9'] as $d): ?><button type="button" data-key="<?= $d ?>"><?= efa($d) ?></button><?php endforeach; ?>
        <button type="button" data-key="clear" aria-label="پاک کردن همه">پاک</button>
        <button type="button" data-key="0"><?= efa('0') ?></button>
        <button type="button" data-key="back" aria-label="حذف آخرین رقم">⌫</button>
      </div>
      <button type="submit" class="btn btn-primary btn-lg btn-block"><?= icon('search') ?><span>جستجو</span></button>
    </form>

    <div class="kiosk-today">
      <p><strong class="num" data-today-count><?= efa($today['count']) ?></strong> ورود امروز<?= Auth::isAdmin() ? ' · <a href="' . e(url('kiosk/today')) . '">فهرست</a>' : '' ?></p>
      <ol class="kiosk-last" data-today-list>
        <?php foreach ($today['last'] as $l): ?><li><span><?= e($l['first_name'] . ' ' . $l['last_name']) ?></span><span class="num"><?= e(time_fa(substr($l['checked_at'], 11, 8))) ?></span></li><?php endforeach; ?>
      </ol>
    </div>
  </section>

  <section class="kiosk-result" aria-live="polite" aria-label="نتیجه" data-result>
    <?php if ($error !== ''): ?>
      <div class="kiosk-idle kiosk-miss"><span class="kiosk-idle-icon"><?= icon('alert') ?></span><h2><?= e($error) ?></h2><p>دوباره اسکن کنید یا کد را بررسی کنید.</p></div>
    <?php elseif ($card && isset($card['choices'])): ?>
      <?= partial('kiosk_choices', ['choices' => $card['choices']]) ?>
    <?php elseif ($card): ?>
      <?= partial('kiosk_card', ['c' => $card]) ?>
    <?php else: ?>
      <div class="kiosk-idle"><span class="kiosk-idle-icon"><?= icon('scan') ?></span><h2>آماده ثبت ورود</h2><p>کارت را اسکن کنید یا کد ملی / موبایل را وارد کنید.</p></div>
    <?php endif; ?>
  </section>
</div>
<div class="kiosk-done" data-done hidden role="status" aria-live="assertive">
  <span class="kiosk-done-mark" aria-hidden="true"><?= icon('check') ?></span>
  <p class="kiosk-done-name" data-done-name></p>
  <p class="kiosk-done-msg" data-done-msg></p>
</div>
