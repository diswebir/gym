<?php $mask = (int)$class['days_mask']; ?>
<?php if (!$sports): ?>
<div class="flash flash-info" role="status">برای ساخت کلاس ابتدا یک <a href="<?= e(url('sports/form')) ?>">رشته ورزشی</a> تعریف کنید.</div>
<?php endif; ?>
<form method="post" action="<?= e(url('classes/save', ['id' => $class['id']])) ?>" class="panel stack form-medium" novalidate>
  <?= csrf_field() ?>
  <div class="field">
    <label for="title">عنوان کلاس <span class="req" aria-hidden="true">*</span></label>
    <input id="title" name="title" type="text" maxlength="150" required placeholder="مثلاً: کاراته نونهالان - عصر" value="<?= e($class['title']) ?>"<?= aria_err($errors, 'title') ?>>
    <?= field_error($errors, 'title') ?>
  </div>
  <div class="row-2">
    <div class="field">
      <label for="sport_id">رشته <span class="req" aria-hidden="true">*</span></label>
      <select id="sport_id" name="sport_id" required<?= aria_err($errors, 'sport_id') ?>>
        <option value="">انتخاب کنید</option>
        <?php foreach ($sports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $class['sport_id']) ?>><?= e($s['name']) ?></option><?php endforeach; ?>
      </select>
      <?= field_error($errors, 'sport_id') ?>
    </div>
    <div class="field">
      <label for="coach_id">مربی</label>
      <select id="coach_id" name="coach_id"<?= aria_err($errors, 'coach_id') ?>>
        <option value="">بدون مربی</option>
        <?php foreach ($coaches as $co): ?><option value="<?= (int)$co['id'] ?>"<?= selected($co['id'], $class['coach_id']) ?>><?= e($co['full_name']) ?></option><?php endforeach; ?>
      </select>
      <?= field_error($errors, 'coach_id') ?>
    </div>
  </div>
  <fieldset class="field">
    <legend>روزهای برگزاری <span class="req" aria-hidden="true">*</span></legend>
    <div class="chips-select"<?= empty($errors['days']) ? '' : ' aria-describedby="err-days"' ?>>
      <?php for ($i = 0; $i < 7; $i++): ?>
      <label class="chip-check"><input type="checkbox" name="days[]" value="<?= $i ?>"<?= checked((bool)($mask & (1 << $i))) ?>><span><?= e(t('day.' . $i)) ?></span></label>
      <?php endfor; ?>
    </div>
    <?= field_error($errors, 'days') ?>
  </fieldset>
  <div class="row-3">
    <div class="field">
      <label for="start_time">ساعت شروع <span class="req" aria-hidden="true">*</span></label>
      <input id="start_time" name="start_time" type="time" dir="ltr" required value="<?= e($class['start_time']) ?>"<?= aria_err($errors, 'start_time') ?>>
      <?= field_error($errors, 'start_time') ?>
    </div>
    <div class="field">
      <label for="end_time">ساعت پایان <span class="req" aria-hidden="true">*</span></label>
      <input id="end_time" name="end_time" type="time" dir="ltr" required value="<?= e($class['end_time']) ?>"<?= aria_err($errors, 'end_time') ?>>
      <?= field_error($errors, 'end_time') ?>
    </div>
    <div class="field">
      <label for="capacity">ظرفیت (نفر) <span class="req" aria-hidden="true">*</span></label>
      <input id="capacity" name="capacity" type="text" inputmode="numeric" dir="ltr" required value="<?= e($class['capacity']) ?>"<?= aria_err($errors, 'capacity') ?>>
      <?= field_error($errors, 'capacity') ?>
    </div>
  </div>
  <div class="row-2">
    <div class="field">
      <label for="fee">شهریه (اختیاری)</label>
      <?= money_input('fee', is_numeric($class['fee']) ? (int)$class['fee'] : null, $errors) ?>
      <p class="hint">با تعیین شهریه، صورتحساب هر ورزشکار ثبت‌نام‌شده خودکار صادر می‌شود.</p>
      <?= field_error($errors, 'fee') ?>
    </div>
    <div class="field">
      <label for="fee_period">دوره پرداخت</label>
      <select id="fee_period" name="fee_period">
        <?php foreach (['monthly', 'session', 'term', 'once'] as $p): ?><option value="<?= $p ?>"<?= selected($p, $class['fee_period'] ?? 'monthly') ?>><?= e(t('fee.' . $p)) ?></option><?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="field">
    <label for="location">محل برگزاری</label>
    <input id="location" name="location" type="text" maxlength="150" placeholder="مثلاً: سالن شماره ۲" value="<?= e($class['location']) ?>">
  </div>
  <div class="field">
    <label for="notes">یادداشت</label>
    <textarea id="notes" name="notes" rows="2" maxlength="2000"><?= e($class['notes']) ?></textarea>
  </div>
  <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)$class['is_active']) ?>> <span>کلاس فعال است</span></label>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e($class['id'] ? url('classes/show', ['id' => $class['id']]) : url('classes')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
<?php if ($class['id']): ?>
<form method="post" action="<?= e(url('classes/delete', ['id' => $class['id']])) ?>" class="danger-zone form-medium" data-confirm="این کلاس حذف شود؟">
  <?= csrf_field() ?>
  <p class="muted small">کلاسی که سابقه ثبت‌نام دارد حذف نمی‌شود؛ آن را غیرفعال کنید.</p>
  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?><span>حذف کلاس</span></button>
</form>
<?php endif; ?>
