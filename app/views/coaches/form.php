<form method="post" action="<?= e(url('coaches/save', ['id' => $coach['id']])) ?>" class="form-grid" novalidate>
  <?= csrf_field() ?>
  <section class="panel stack">
    <h2 class="section-title">مشخصات مربی</h2>
    <div class="field">
      <label for="full_name">نام و نام خانوادگی <span class="req" aria-hidden="true">*</span></label>
      <input id="full_name" name="full_name" type="text" maxlength="150" required value="<?= e($coach['full_name']) ?>"<?= aria_err($errors, 'full_name') ?>>
      <?= field_error($errors, 'full_name') ?>
    </div>
    <div class="row-2">
      <div class="field">
        <label for="mobile">موبایل <span class="req" aria-hidden="true">*</span></label>
        <input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="09xxxxxxxxx" required value="<?= e((string)$coach['mobile']) ?>"<?= aria_err($errors, 'mobile') ?>>
        <?= field_error($errors, 'mobile') ?>
      </div>
      <div class="field">
        <label for="national_code">کد ملی</label>
        <input id="national_code" name="national_code" type="text" inputmode="numeric" dir="ltr" maxlength="10" value="<?= e($coach['national_code']) ?>"<?= aria_err($errors, 'national_code') ?>>
        <?= field_error($errors, 'national_code') ?>
      </div>
    </div>
    <fieldset class="field">
      <legend>رشته‌هایی که آموزش می‌دهد</legend>
      <?php if (!$sports): ?>
        <p class="muted small">ابتدا <a href="<?= e(url('sports/form')) ?>">رشته ورزشی</a> تعریف کنید.</p>
      <?php else: ?>
      <div class="chips-select">
        <?php foreach ($sports as $s): ?>
        <label class="chip-check"><input type="checkbox" name="sport_ids[]" value="<?= (int)$s['id'] ?>"<?= checked(in_array((int)$s['id'], $coach['sport_ids'], true)) ?>><span><?= e($s['name']) ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </fieldset>
    <div class="field">
      <label for="bio">سوابق و توضیحات</label>
      <textarea id="bio" name="bio" rows="3" maxlength="2000"><?= e($coach['bio']) ?></textarea>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)$coach['is_active']) ?>> <span>مربی فعال است</span></label>
  </section>

  <section class="panel stack">
    <h2 class="section-title"><?= icon('payroll') ?>حق‌الزحمه</h2>
    <p class="muted small">برای صورت‌حساب ماهانه در «تحلیل و حق‌الزحمه». جلسه برگزارشده = جلسه‌ای که حضور و غیاب آن ثبت شده است.</p>
    <div class="row-2">
      <div class="field">
        <label for="pay_mode">روش محاسبه</label>
        <select id="pay_mode" name="pay_mode">
          <option value="none"<?= selected($coach['pay_mode'] ?? 'none', 'none') ?>>تعیین نشده</option>
          <option value="session"<?= selected($coach['pay_mode'] ?? 'none', 'session') ?>>مبلغ ثابت به ازای هر جلسه</option>
          <option value="percent"<?= selected($coach['pay_mode'] ?? 'none', 'percent') ?>>درصد از درآمد کلاس‌ها</option>
        </select>
      </div>
      <div class="field">
        <label for="pay_rate">نرخ (مبلغ هر جلسه به <?= e(currency_label()) ?>، یا درصد)</label>
        <input id="pay_rate" name="pay_rate" type="text" inputmode="numeric" dir="ltr" maxlength="13" value="<?= e(fa((string)($coach['pay_rate_display'] ?? ''))) ?>"<?= aria_err($errors, 'pay_rate') ?>>
        <?= field_error($errors, 'pay_rate') ?>
      </div>
    </div>
  </section>

  <section class="panel stack">
    <h2 class="section-title">حساب ورود مربی</h2>
    <p class="muted small">با این حساب، مربی فقط کلاس‌ها و ورزشکاران خودش را می‌بیند و می‌تواند حضور و غیاب و روند پیشرفت ثبت کند. برای نداشتن حساب، نام کاربری را خالی بگذارید.</p>
    <div class="field">
      <label for="username">نام کاربری (انگلیسی)</label>
      <input id="username" name="username" type="text" dir="ltr" maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false" value="<?= e($coach['username']) ?>"<?= aria_err($errors, 'username') ?>>
      <?= field_error($errors, 'username') ?>
    </div>
    <div class="field">
      <label for="password"><?= $coach['has_login'] ? 'رمز عبور جدید (برای تغییر نکردن خالی بگذارید)' : 'رمز عبور' ?></label>
      <input id="password" name="password" type="password" dir="ltr" autocomplete="new-password" minlength="8"<?= aria_err($errors, 'password') ?>>
      <?= field_error($errors, 'password') ?>
    </div>
    <label class="check"><input type="checkbox" name="login_active" value="1"<?= checked((bool)$coach['login_active']) ?>> <span>اجازه ورود دارد</span></label>
  </section>

  <div class="form-actions span-all">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e(url('coaches')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
<?php if ($coach['id']): ?>
<form method="post" action="<?= e(url('coaches/delete', ['id' => $coach['id']])) ?>" class="danger-zone" data-confirm="این مربی و حساب ورودش حذف شود؟">
  <?= csrf_field() ?>
  <p class="muted small">اگر مربی کلاس دارد، به جای حذف او را غیرفعال کنید.</p>
  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?><span>حذف مربی</span></button>
</form>
<?php endif; ?>
