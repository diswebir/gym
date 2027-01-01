<?php $o = static fn(string $k, $d = '') => $old[$k] ?? $d; $old = $old ?? []; ?>
<section class="panel form-narrow" aria-labelledby="rn-h">
  <header class="panel-head">
    <h2 id="rn-h"><?= e($e['class_title']) ?> <span class="panel-sub"><?= e($e['first_name'] . ' ' . $e['last_name']) ?> · دوره قبل: <span class="num"><?= e(jdate_fa($e['start_date'])) ?> تا <?= e(jdate_fa($e['end_date'])) ?></span></span></h2>
  </header>
  <form method="post" action="<?= e(url('enrollments/renew', ['id' => $e['id']])) ?>" class="stack" novalidate>
    <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
    <?php if ($extend): ?>
      <p class="hint">ثبت‌نام فعال است؛ تاریخ پایان آن جلو می‌رود و شهریه دوره‌های جدید در سررسید خودکار صادر می‌شود.</p>
      <div class="field"><label for="end_j">تاریخ پایان جدید <span class="req" aria-hidden="true">*</span></label><?= jdate_input('end_j', (string)$o('end_j', Jdate::fromSql($defEnd)), $errors, true) ?><?= field_error($errors, 'end_j') ?>
        <p class="hint num">پیشنهاد: <?= efa($months) ?> ماه دیگر، هم‌اندازه دوره قبل.</p></div>
    <?php else: ?>
      <p class="hint">ثبت‌نام جدیدی با همان کلاس و تخفیف (<?= efa($e['discount_pct']) ?>٪) ساخته می‌شود؛ ظرفیت کلاس بررسی می‌شود.</p>
      <div class="row-2">
        <div class="field"><label for="start_j">از تاریخ <span class="req" aria-hidden="true">*</span></label><?= jdate_input('start_j', (string)$o('start_j', Jdate::fromSql($defStart)), $errors, true) ?><?= field_error($errors, 'start_j') ?></div>
        <div class="field"><label for="end_j">تا تاریخ <span class="req" aria-hidden="true">*</span></label><?= jdate_input('end_j', (string)$o('end_j', Jdate::fromSql($defEnd)), $errors, true) ?><?= field_error($errors, 'end_j') ?></div>
      </div>
    <?php endif; ?>
    <div class="form-actions">
      <button type="submit" class="btn btn-primary"><?= icon('refresh') ?><span><?= $extend ? 'تمدید' : 'ثبت‌نام مجدد' ?></span></button>
      <a class="btn" href="<?= e(url('athletes/show', ['id' => $e['athlete_id']])) ?>">انصراف</a>
    </div>
  </form>
</section>
