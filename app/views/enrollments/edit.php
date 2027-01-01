<?php
$o = static fn(string $k, $d = '') => $old[$k] ?? $d;
$net = static fn(array $c) => max(0, (int)$c['amount'] - (int)$c['discount']);
$backUrl = $back === 'athlete' ? url('athletes/show', ['id' => $e['athlete_id']]) : ($back === 'class' ? url('classes/show', ['id' => $e['class_id']]) : url('enrollments'));
?>
<div class="grid-2 grid-wide-first">
  <section class="panel" aria-labelledby="ed-h">
    <header class="panel-head">
      <h2 id="ed-h"><?= e($e['class_title']) ?> <span class="panel-sub"><?= e($e['sport_name']) ?> · <?= e($e['first_name'] . ' ' . $e['last_name']) ?></span></h2>
      <span class="badge badge-<?= e($e['status']) ?>"><?= e(t('enr.' . $e['status'])) ?></span>
    </header>
    <form method="post" action="<?= e(url('enrollments/update', ['id' => $e['id']])) ?>" class="stack" novalidate>
      <?= csrf_field() ?><input type="hidden" name="back" value="<?= e($back) ?>">
      <div class="row-2">
        <div class="field"><label for="start_j">از تاریخ <span class="req" aria-hidden="true">*</span></label><?= jdate_input('start_j', (string)$o('start_j', Jdate::fromSql($e['start_date'])), $errors, true) ?><?= field_error($errors, 'start_j') ?></div>
        <div class="field"><label for="end_j">تا تاریخ</label><?= jdate_input('end_j', (string)$o('end_j', Jdate::fromSql($e['end_date'])), $errors) ?><?= field_error($errors, 'end_j') ?><p class="hint">خالی یعنی تا زمان پایان دستی ادامه دارد.</p></div>
      </div>
      <div class="field">
        <label for="discount_pct">تخفیف شهریه (درصد)</label>
        <input id="discount_pct" name="discount_pct" type="text" inputmode="numeric" dir="ltr" maxlength="3" value="<?= e(fa((string)$o('discount_pct', (string)$e['discount_pct']))) ?>"<?= aria_err($errors, 'discount_pct') ?>>
        <?= field_error($errors, 'discount_pct') ?>
      </div>
      <label class="check"><input type="checkbox" name="apply_discount" value="1"<?= checked((bool)$o('apply', true)) ?>> تخفیف جدید روی صورتحساب‌های پرداخت‌نشده‌ی دوره جاری و آینده هم اعمال شود</label>
      <div class="note-box small">
        <strong>چه چیزی دوباره محاسبه می‌شود؟</strong>
        <ul class="checklist">
          <li>تغییر تاریخ‌ها: صورتحساب‌هایی که دوره‌شان دیگر در بازه ثبت‌نام نیست باطل و دوره‌های جدید صادر می‌شوند؛ پرداخت‌های قبلی خودکار به صورتحساب‌های معتبر منتقل می‌شوند.</li>
          <li>تغییر تخفیف: فقط صورتحساب‌های دوره جاری و آینده که کامل پرداخت نشده‌اند؛ صورتحساب‌های تسویه‌شده و گذشته دست نمی‌خورند.</li>
        </ul>
      </div>
      <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= icon('check') ?><span>ذخیره تغییرات</span></button>
        <a class="btn" href="<?= e($backUrl) ?>">انصراف</a>
      </div>
    </form>
  </section>

  <section class="panel panel-flush" aria-labelledby="adj-h">
    <header class="panel-head"><h2 id="adj-h">صورتحساب‌های قابل بازمحاسبه <span class="panel-sub">دوره جاری و آینده، پرداخت‌نشده یا ناقص</span></h2></header>
    <?php if (!$adjustable): ?>
      <div class="empty-inline"><?= icon('check') ?><span>صورتحساب باز دوره جاری برای این ثبت‌نام وجود ندارد؛ تغییر تخفیف از صورتحساب بعدی اعمال می‌شود.</span></div>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table responsive">
      <thead><tr><th scope="col">دوره</th><th scope="col" class="amount">مبلغ فعلی</th><th scope="col" class="amount">پرداخت‌شده</th></tr></thead>
      <tbody>
      <?php foreach ($adjustable as $c): ?>
      <tr><td class="primary"><?= e($c['title']) ?></td><td class="amount" data-label="مبلغ فعلی"><?= e(amount_fa($net($c))) ?></td><td class="amount" data-label="پرداخت‌شده"><?= e(amount_fa((int)$c['paid'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>
</div>
