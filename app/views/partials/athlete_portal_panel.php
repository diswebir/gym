<?php
/** Admin: athlete portal access. @var array $a @var ?array $portal @var ?array $portalInvite */
$enabled = $portal && (int)$portal['is_enabled'];
$hasPw = $portal && $portal['password_hash'];
$inviteLive = $portal && $portal['invite_hash'] && $portal['invite_expires'] >= now_sql();
$loginIds = array_filter([$a['national_code'] ? fa($a['national_code']) : null, $a['mobile'] ? fa($a['mobile']) : null]);
?>
<section class="panel" id="portal" aria-labelledby="portal-h">
  <header class="panel-head">
    <h2 id="portal-h"><?= icon('key') ?>پنل ورزشکار</h2>
    <span class="badge badge-dot <?= $enabled ? 'badge-active' : 'badge-off' ?>"><?= $enabled ? ($hasPw ? 'فعال' : 'در انتظار فعال‌سازی') : ($portal ? 'غیرفعال' : 'ساخته نشده') ?></span>
  </header>
  <?php if (!$loginIds): ?>
    <div class="empty-inline"><?= icon('info') ?><span>برای ورود به پنل، کد ملی یا موبایل ورزشکار را در پرونده ثبت کنید.</span></div>
  <?php else: ?>
    <p class="hint">ورزشکار با <strong class="num"><?= e(implode(' یا ', $loginIds)) ?></strong> وارد می‌شود و فقط کلاس‌ها، حضور، پیشرفت و شهریه خودش را می‌بیند.<?php if ($portal && $portal['last_login_at']): ?> آخرین ورود: <span class="num"><?= e(ago_fa($portal['last_login_at'])) ?></span>.<?php endif; ?></p>
    <?php if ($portalInvite): ?>
    <div class="invite-box" role="status">
      <span>کد فعال‌سازی (فقط همین یک بار نمایش داده می‌شود):</span>
      <strong class="invite-code" dir="ltr"><?= e($portalInvite['code']) ?></strong>
      <small class="num">معتبر تا <?= e(jdate_fa($portalInvite['expires'])) ?> · ورزشکار آن را در «فعال‌سازی پنل» وارد می‌کند.</small>
    </div>
    <?php elseif ($inviteLive): ?>
      <p class="hint num">یک کد فعال‌سازی تا <?= e(jdate_fa($portal['invite_expires'])) ?> معتبر است (برای دیدن دوباره، کد تازه بسازید).</p>
    <?php endif; ?>
    <div class="btn-row">
      <form method="post" action="<?= e(url('athletes/portal', ['id' => $a['id']])) ?>" class="inline">
        <?= csrf_field() ?><input type="hidden" name="do" value="invite">
        <button type="submit" class="btn btn-sm<?= $hasPw ? '' : ' btn-primary' ?>"><?= icon('key') ?><span><?= $hasPw ? 'کد بازنشانی رمز' : 'ساخت کد فعال‌سازی' ?></span></button>
      </form>
      <?php if ($a['mobile']): ?>
      <form method="post" action="<?= e(url('athletes/portal', ['id' => $a['id']])) ?>" class="inline">
        <?= csrf_field() ?><input type="hidden" name="do" value="invite_sms">
        <button type="submit" class="btn btn-sm"><?= icon('sms') ?><span>ارسال کد با پیامک</span></button>
      </form>
      <?php endif; ?>
      <?php if ($enabled): ?>
      <form method="post" action="<?= e(url('athletes/portal', ['id' => $a['id']])) ?>" class="inline" data-confirm="دسترسی این ورزشکار به پنل قطع شود؟ اطلاعاتش حذف نمی‌شود." data-confirm-ok="غیرفعال کن">
        <?= csrf_field() ?><input type="hidden" name="do" value="disable">
        <button type="submit" class="btn btn-sm btn-ghost"><?= icon('off') ?><span>غیرفعال کردن</span></button>
      </form>
      <?php elseif ($portal): ?>
      <form method="post" action="<?= e(url('athletes/portal', ['id' => $a['id']])) ?>" class="inline">
        <?= csrf_field() ?><input type="hidden" name="do" value="enable">
        <button type="submit" class="btn btn-sm btn-ghost"><?= icon('check') ?><span>فعال کردن دوباره</span></button>
      </form>
      <?php endif; ?>
    </div>
    <details class="disclosure">
      <summary>تعیین رمز توسط مدیر</summary>
      <form method="post" action="<?= e(url('athletes/portal', ['id' => $a['id']])) ?>" class="stack" novalidate>
        <?= csrf_field() ?><input type="hidden" name="do" value="password">
        <div class="row-2">
          <div class="field"><label for="pp1">رمز جدید</label><input id="pp1" name="password" type="password" dir="ltr" autocomplete="new-password" minlength="8" required></div>
          <div class="field"><label for="pp2">تکرار رمز</label><input id="pp2" name="password2" type="password" dir="ltr" autocomplete="new-password" minlength="8" required></div>
        </div>
        <p class="hint">حداقل ۸ کاراکتر، شامل عدد و حرف. پنل هم فعال می‌شود.</p>
        <button type="submit" class="btn btn-sm btn-primary">ذخیره رمز</button>
      </form>
    </details>
  <?php endif; ?>
</section>
