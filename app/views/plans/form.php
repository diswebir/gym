<?php $price = $plan['price'] === null || $plan['price'] === '' ? null : (int)$plan['price']; ?>
<form method="post" action="<?= e(url('plans/save', ['id' => $plan['id']])) ?>" class="panel form-medium stack" novalidate>
  <?= csrf_field() ?>
  <div class="field">
    <label for="title">نام اشتراک <span class="req" aria-hidden="true">*</span></label>
    <input id="title" name="title" type="text" maxlength="150" required placeholder="مثلاً: باشگاه ماهانه، بسته ۱۲ جلسه‌ای" value="<?= e($plan['title']) ?>"<?= aria_err($errors, 'title') ?>>
    <?= field_error($errors, 'title') ?>
  </div>
  <fieldset class="field">
    <legend>نوع</legend>
    <div class="seg seg-wide" data-plan-kind>
      <label><input type="radio" name="kind" value="time"<?= checked($plan['kind'] === 'time') ?>><span>زمانی (نامحدود در مدت اعتبار)</span></label>
      <label><input type="radio" name="kind" value="sessions"<?= checked($plan['kind'] === 'sessions') ?>><span>بسته جلسه‌ای</span></label>
    </div>
    <p class="hint">در بسته جلسه‌ای، هر ورود در کیوسک یک جلسه کم می‌کند؛ در اشتراک زمانی فقط تاریخ اعتبار بررسی می‌شود.</p>
  </fieldset>
  <div class="row-3">
    <div class="field">
      <label for="duration_days">اعتبار (روز) <span class="req" aria-hidden="true">*</span></label>
      <input id="duration_days" name="duration_days" type="text" inputmode="numeric" dir="ltr" maxlength="3" required value="<?= e(fa((string)$plan['duration_days'])) ?>"<?= aria_err($errors, 'duration_days') ?>>
      <?= field_error($errors, 'duration_days') ?>
    </div>
    <div class="field" data-sessions-field>
      <label for="sessions">تعداد جلسه</label>
      <input id="sessions" name="sessions" type="text" inputmode="numeric" dir="ltr" maxlength="3" value="<?= e(fa((string)($plan['sessions'] ?? ''))) ?>"<?= aria_err($errors, 'sessions') ?>>
      <?= field_error($errors, 'sessions') ?>
    </div>
    <div class="field">
      <label for="price">قیمت <span class="req" aria-hidden="true">*</span></label>
      <?= money_input('price', $price, $errors, true) ?>
      <?= field_error($errors, 'price') ?>
    </div>
  </div>
  <div class="field">
    <label for="sport_id">رشته (اختیاری)</label>
    <select id="sport_id" name="sport_id">
      <option value="">همه رشته‌ها / عمومی</option>
      <?php foreach ($sports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $plan['sport_id']) ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="field">
    <label for="description">توضیحات</label>
    <textarea id="description" name="description" rows="2" maxlength="500"><?= e((string)$plan['description']) ?></textarea>
  </div>
  <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)$plan['is_active']) ?>> <span>قابل فروش</span></label>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e(url('plans')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
