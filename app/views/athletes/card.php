<div class="receipt-actions">
  <button type="button" class="btn btn-primary" data-print><?= icon('print') ?><span>چاپ کارت</span></button>
  <a class="btn" href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>">بازگشت به پرونده</a>
</div>
<div class="card-sheet">
  <article class="id-card" aria-label="کارت ورزشکار">
    <header class="id-card-head">
      <span class="brand-mark" aria-hidden="true"><?= e(initials(APP_NAME)) ?></span>
      <div><strong><?= e(APP_NAME) ?></strong><small>کارت عضویت ورزشکار</small></div>
    </header>
    <div class="id-card-body">
      <?php if ($a['photo']): ?><img class="id-card-photo" src="<?= e(url('athletes/photo', ['id' => $a['id']])) ?>" alt="" width="72" height="90"><?php else: ?><span class="id-card-photo id-card-initial" aria-hidden="true"><?= e(initials($a['first_name'])) ?></span><?php endif; ?>
      <div class="id-card-info">
        <p class="id-card-name"><?= e($a['first_name'] . ' ' . $a['last_name']) ?></p>
        <dl>
          <div><dt>شماره عضویت</dt><dd class="num"><?= efa(str_pad((string)$a['id'], 5, '0', STR_PAD_LEFT)) ?></dd></div>
          <?php if ($a['national_code']): ?><div><dt>کد ملی</dt><dd class="num"><?= efa($a['national_code']) ?></dd></div><?php endif; ?>
          <?php if ($classes): ?><div><dt>کلاس</dt><dd><?= e(implode('، ', array_slice(array_column($classes, 'title'), 0, 2))) ?></dd></div><?php endif; ?>
        </dl>
      </div>
      <div class="id-card-qr"><?= $qr ?><small>حضور سریع</small></div>
    </div>
  </article>
  <p class="hint card-hint">نشانی حضور سریع: <a class="checkin-link" href="<?= e($link) ?>" dir="ltr">باز کردن</a><br>مربی با اسکن کد QR (دوربین گوشی) وارد صفحه «حضور سریع» این ورزشکار می‌شود؛ ورود به پنل کارکنان لازم است. اندازه کارت: ۸۵٫۶ × ۵۴ میلی‌متر.</p>
</div>
