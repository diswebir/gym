<?php /** End/cancel an enrollment, optionally voiding unpaid current/upcoming charges. */ ?>
<form method="post" action="<?= e($action ?? '') ?>" class="stack dialog-form">
  <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back ?? '') ?>">
  <fieldset class="field">
    <legend>نوع پایان</legend>
    <div class="seg">
      <label><input type="radio" name="status" value="ended" checked><span>پایان دوره</span></label>
      <label><input type="radio" name="status" value="cancelled"><span>لغو ثبت‌نام</span></label>
    </div>
  </fieldset>
  <label class="check"><input type="checkbox" name="void_future" value="1" checked> صورتحساب‌های پرداخت‌نشده‌ی دوره جاری و بعد از آن باطل شود</label>
  <p class="hint">صورتحساب‌های پرداخت‌شده (حتی ناقص) و دوره‌های گذشته دست نمی‌خورند. صندلی کلاس آزاد می‌شود.<?php if (isset($voidable)): ?> <strong class="num"><?= $voidable ? efa(count($voidable)) . ' صورتحساب مشمول ابطال است.' : 'صورتحساب پرداخت‌نشده‌ای مشمول ابطال نیست.' ?></strong><?php endif; ?></p>
  <div class="dialog-actions">
    <?php if (!empty($inDialog)): ?><button type="button" class="btn" data-dialog-close>انصراف</button><?php else: ?><a class="btn" href="<?= e($cancelUrl ?? url('enrollments')) ?>">انصراف</a><?php endif; ?>
    <button type="submit" class="btn btn-danger">تأیید</button>
  </div>
</form>
