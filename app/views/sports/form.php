<form method="post" action="<?= e(url('sports/save', ['id' => $sport['id']])) ?>" class="panel form-narrow stack" novalidate>
  <?= csrf_field() ?>
  <div class="field">
    <label for="name">نام رشته <span class="req" aria-hidden="true">*</span></label>
    <input id="name" name="name" type="text" maxlength="100" required value="<?= e($sport['name']) ?>"<?= aria_err($errors, 'name') ?>>
    <?= field_error($errors, 'name') ?>
  </div>
  <div class="field">
    <label for="description">توضیحات</label>
    <textarea id="description" name="description" rows="3" maxlength="2000"><?= e($sport['description']) ?></textarea>
  </div>
  <label class="check"><input type="checkbox" name="is_active" value="1"<?= checked((bool)$sport['is_active']) ?>> <span>فعال</span></label>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary"><?= e(t('common.save')) ?></button>
    <a class="btn btn-ghost" href="<?= e(url('sports')) ?>"><?= e(t('common.cancel')) ?></a>
  </div>
</form>
<?php if ($sport['id']): ?>
<form method="post" action="<?= e(url('sports/delete', ['id' => $sport['id']])) ?>" class="danger-zone form-narrow" data-confirm="این رشته حذف شود؟">
  <?= csrf_field() ?>
  <p class="muted small">حذف فقط وقتی ممکن است که هیچ کلاس یا ورزشکاری به این رشته وصل نباشد.</p>
  <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?><span>حذف رشته</span></button>
</form>
<?php endif; ?>
