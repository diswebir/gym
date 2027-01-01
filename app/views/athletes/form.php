<form method="post" action="<?= e(url('athletes/save', ['id' => $a['id']])) ?>" enctype="multipart/form-data" class="form-grid" novalidate>
  <?= csrf_field() ?>
  <section class="panel stack">
    <h2 class="section-title">مشخصات فردی</h2>
    <div class="row-2">
      <div class="field">
        <label for="first_name">نام <span class="req" aria-hidden="true">*</span></label>
        <input id="first_name" name="first_name" type="text" maxlength="80" required autocomplete="off" value="<?= e($a['first_name']) ?>"<?= aria_err($errors, 'first_name') ?>>
        <?= field_error($errors, 'first_name') ?>
      </div>
      <div class="field">
        <label for="last_name">نام خانوادگی <span class="req" aria-hidden="true">*</span></label>
        <input id="last_name" name="last_name" type="text" maxlength="80" required autocomplete="off" value="<?= e($a['last_name']) ?>"<?= aria_err($errors, 'last_name') ?>>
        <?= field_error($errors, 'last_name') ?>
      </div>
    </div>
    <div class="row-2">
      <div class="field">
        <label for="national_code">کد ملی</label>
        <input id="national_code" name="national_code" type="text" inputmode="numeric" dir="ltr" maxlength="10" value="<?= e($a['national_code']) ?>"<?= aria_err($errors, 'national_code') ?>>
        <?= field_error($errors, 'national_code') ?>
      </div>
      <div class="field">
        <label for="birth_j">تاریخ تولد (شمسی)</label>
        <?= jdate_input('birth_j', (string)$a['birth_j'], $errors) ?>
        <?= field_error($errors, 'birth_j') ?>
      </div>
    </div>
    <div class="row-2">
      <div class="field">
        <label for="mobile">موبایل <span class="req" aria-hidden="true">*</span></label>
        <input id="mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="09xxxxxxxxx" required value="<?= e((string)$a['mobile']) ?>"<?= aria_err($errors, 'mobile') ?>>
        <p class="hint">خواهر و برادرها می‌توانند شماره یکی از والدین را مشترک داشته باشند.</p>
        <?= field_error($errors, 'mobile') ?>
      </div>
      <fieldset class="field">
        <legend>جنسیت</legend>
        <div class="seg">
          <label><input type="radio" name="gender" value="male"<?= checked($a['gender'] === 'male') ?>><span><?= e(t('gender.male')) ?></span></label>
          <label><input type="radio" name="gender" value="female"<?= checked($a['gender'] === 'female') ?>><span><?= e(t('gender.female')) ?></span></label>
        </div>
        <?= field_error($errors, 'gender') ?>
      </fieldset>
    </div>
    <div class="field">
      <label for="notes">یادداشت (بیماری، آسیب‌دیدگی، توضیحات)</label>
      <textarea id="notes" name="notes" rows="3" maxlength="3000"><?= e($a['notes']) ?></textarea>
    </div>
  </section>

  <section class="panel stack">
    <h2 class="section-title">تماس اضطراری</h2>
    <div class="field">
      <label for="emergency_name">نام و نسبت</label>
      <input id="emergency_name" name="emergency_name" type="text" maxlength="150" placeholder="مثلاً: مریم احمدی (مادر)" value="<?= e($a['emergency_name']) ?>">
    </div>
    <div class="field">
      <label for="emergency_phone">شماره تماس</label>
      <input id="emergency_phone" name="emergency_phone" type="tel" inputmode="numeric" dir="ltr" maxlength="15" value="<?= e($a['emergency_phone']) ?>"<?= aria_err($errors, 'emergency_phone') ?>>
      <?= field_error($errors, 'emergency_phone') ?>
    </div>

    <h2 class="section-title">عکس (اختیاری)</h2>
    <?php if ($a['photo'] && $a['id']): ?>
      <div class="photo-current">
        <img class="avatar avatar-lg" src="<?= e(url('athletes/photo', ['id' => $a['id']])) ?>" alt="عکس فعلی" width="72" height="72">
        <label class="check"><input type="checkbox" name="remove_photo" value="1"> <span>حذف عکس</span></label>
      </div>
    <?php endif; ?>
    <div class="field">
      <label for="photo">انتخاب فایل</label>
      <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"<?= aria_err($errors, 'photo') ?>>
      <p class="hint">JPG، PNG یا WebP، حداکثر ۲ مگابایت.</p>
      <?= field_error($errors, 'photo') ?>
    </div>
    <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)$a['is_active']) ?>> <span>ورزشکار فعال است</span></label>
  </section>

  <div class="form-actions span-all">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e($a['id'] ? url('athletes/show', ['id' => $a['id']]) : url('athletes')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
<?php if ($a['id']): ?>
<form method="post" action="<?= e(url('athletes/delete', ['id' => $a['id']])) ?>" class="danger-zone" data-confirm="همه سوابق این ورزشکار (ثبت‌نام، حضور، ارزیابی) حذف می‌شود. ادامه می‌دهید؟">
  <?= csrf_field() ?>
  <p class="muted small">برای حفظ سوابق، به جای حذف، ورزشکار را غیرفعال کنید.</p>
  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?><span>حذف کامل ورزشکار</span></button>
</form>
<?php endif; ?>
