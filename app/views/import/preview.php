<?php $badge = ['ok' => ['badge-active', 'آماده ورود'], 'dup' => ['badge-warn', 'تکراری'], 'error' => ['badge-off', 'خطا']]; ?>
<section class="stat-grid" aria-label="خلاصه فایل">
  <div class="stat stat-ok"><span class="stat-label">آماده ورود</span><span class="stat-num num"><?= efa($sum['ok']) ?></span></div>
  <div class="stat"><span class="stat-label">تکراری (رد می‌شود)</span><span class="stat-num num"><?= efa($sum['dup']) ?></span></div>
  <div class="stat<?= $sum['error'] ? ' stat-alert' : '' ?>"><span class="stat-label">دارای خطا (رد می‌شود)</span><span class="stat-num num"><?= efa($sum['error']) ?></span></div>
</section>
<section class="callout" aria-labelledby="pv-h">
  <span class="callout-icon" aria-hidden="true"><?= icon('athletes') ?></span>
  <div class="grow">
    <h2 id="pv-h"><?= e($file) ?></h2>
    <p>ستون‌های شناخته‌شده: <?= e(implode('، ', array_map(static fn($k) => ImportController::LABELS[$k], array_keys($mapped)))) ?><?= $ignored ? ' · نادیده: ' . e(implode('، ', $ignored)) : '' ?></p>
  </div>
  <form method="post" action="<?= e(url('import/commit')) ?>" class="btn-row">
    <?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>">
    <button type="submit" class="btn btn-primary"<?= $sum['ok'] ? '' : ' disabled' ?>><?= icon('check') ?><span>ثبت <?= efa($sum['ok']) ?> ورزشکار</span></button>
    <a class="btn" href="<?= e(url('backup')) ?>">انصراف</a>
  </form>
</section>
<div class="table-wrap">
<table class="table responsive import-table">
  <thead><tr><th scope="col" class="num">ردیف</th><th scope="col">نام</th><th scope="col">کد ملی</th><th scope="col">موبایل</th><th scope="col">تولد</th><th scope="col">وضعیت</th><th scope="col">توضیح</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$bc, $bl] = $badge[$r['status']]; $d = $r['data']; ?>
  <tr class="row-<?= e($r['status']) ?>">
    <td class="num" data-label="ردیف"><?= efa($r['line']) ?></td>
    <td class="primary"><?= e(trim($d['first_name'] . ' ' . $d['last_name'])) ?: '<span class="muted">—</span>' ?></td>
    <td class="num" data-label="کد ملی" dir="ltr"><?= $d['national_code'] ? efa($d['national_code']) : '—' ?></td>
    <td class="num" data-label="موبایل" dir="ltr"><?= $d['mobile'] ? efa($d['mobile']) : '—' ?></td>
    <td class="num" data-label="تولد"><?= $d['birth_date'] ? e(jdate_fa($d['birth_date'])) : '—' ?></td>
    <td class="pin" data-label="وضعیت"><span class="badge badge-dot <?= e($bc) ?>"><?= e($bl) ?></span></td>
    <td data-label="توضیح"><?= $r['msgs'] ? e(implode(' ', $r['msgs'])) : '<span class="muted">—</span>' ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
