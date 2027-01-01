<?php $inDialog = $inDialog ?? false; ?>
<form method="post" action="<?= e(url('plans/cancel', $mid ? ['id' => $mid] : [])) ?>" class="stack dialog-form" novalidate>
  <?= csrf_field() ?>
  <div class="field"><label for="mc-reason-<?= (int)$mid ?>">دلیل لغو <span class="req" aria-hidden="true">*</span></label>
    <input id="mc-reason-<?= (int)$mid ?>" name="reason" type="text" maxlength="200" required placeholder="مثلاً: انصراف ورزشکار"></div>
  <label class="check"><input type="checkbox" name="void_charge" value="1" checked> صورتحساب اشتراک اگر هنوز پرداخت نشده باطل شود</label>
  <div class="form-actions"><button type="submit" class="btn btn-danger">لغو اشتراک</button></div>
</form>
