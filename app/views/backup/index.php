<?php
$labels = ['settings' => 'تنظیمات', 'sports' => 'رشته‌ها', 'coaches' => 'مربیان', 'coach_sports' => 'رشته مربیان', 'users' => 'کاربران', 'login_attempts' => 'تلاش‌های ورود (بدون داده)',
    'classes' => 'کلاس‌ها', 'athletes' => 'ورزشکاران', 'athlete_sports' => 'رشته ورزشکاران', 'enrollments' => 'ثبت‌نام‌ها', 'attendance' => 'حضور و غیاب', 'assessments' => 'ارزیابی‌ها',
    'charges' => 'صورتحساب‌ها', 'payments' => 'پرداخت‌ها', 'payment_allocations' => 'تخصیص پرداخت', 'activity_log' => 'گزارش فعالیت', 'athlete_accounts' => 'حساب پنل ورزشکار',
    'sms_log' => 'گزارش پیامک', 'session_cancellations' => 'تعطیلی جلسه‌ها'];
$totalRows = array_sum($tables);
$stale = $lastBackup === '' || strtotime($lastBackup) < time() - 14 * 86400;
$mb = static fn(int $b) => $b >= PHP_INT_MAX ? 'نامحدود' : fa((string)round($b / 1048576, 1)) . ' مگابایت';
?>
<section class="backup-hero<?= $stale ? ' is-stale' : '' ?>" aria-labelledby="bk-h">
  <div>
    <p class="band-eyebrow" id="bk-h">پشتیبان کامل پایگاه داده</p>
    <p class="backup-hero-title"><?= $lastBackup === '' ? 'هنوز پشتیبانی گرفته نشده است' : 'آخرین پشتیبان: ' . e(ago_fa($lastBackup)) ?></p>
    <p class="band-meta num"><?= efa(count($tables)) ?> جدول · <?= efa(number_format($totalRows, 0, '.', '٬')) ?> ردیف · <?= $gzip ? 'فشرده (gzip)' : 'SQL بدون فشرده‌سازی' ?><?= $stale ? ' · پیشنهاد: هر هفته یک پشتیبان بگیرید و بیرون از هاست نگه دارید.' : '' ?></p>
  </div>
  <form method="post" action="<?= e(url('backup/download')) ?>" data-download>
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-accent btn-lg"><?= icon('download') ?><span>دانلود پشتیبان</span></button>
  </form>
</section>

<div class="grid-2">
  <section class="panel" aria-labelledby="rs-h">
    <h2 id="rs-h" class="section-title"><?= icon('upload') ?>بازیابی از فایل پشتیبان</h2>
    <div class="danger-note"><?= icon('alert') ?><p><strong>همه اطلاعات فعلی با محتوای فایل جایگزین می‌شود.</strong> قبل از بازیابی، یک نسخه ایمنی خودکار از وضعیت فعلی ساخته می‌شود و اگر بازیابی نیمه‌کاره بماند، اطلاعات فعلی خودکار برگردانده می‌شود. پس از بازیابی باید دوباره وارد شوید.</p></div>
    <form method="post" action="<?= e(url('backup/restore')) ?>" enctype="multipart/form-data" class="stack" data-confirm="همه اطلاعات فعلی با فایل پشتیبان جایگزین شود؟ این کار برگشت‌پذیر نیست (جز از روی نسخه ایمنی)." data-confirm-ok="بازیابی کن">
      <?= csrf_field() ?>
      <div class="field"><label for="bk-file">فایل پشتیبان (.sql یا .sql.gz)</label><input id="bk-file" name="file" type="file" accept=".sql,.gz,application/gzip,application/sql" required>
        <p class="hint">فقط فایل‌هایی که همین نرم‌افزار ساخته پذیرفته می‌شود. حداکثر حجم روی این هاست: <?= e($mb($maxUpload)) ?>.</p></div>
      <div class="field"><label for="bk-confirm">برای تأیید، کلمه «<?= e(BackupController::CONFIRM_WORD) ?>» را بنویسید</label><input id="bk-confirm" name="confirm" type="text" autocomplete="off" required></div>
      <label class="check"><input type="checkbox" name="ack" value="1" required> می‌دانم اطلاعات فعلی جایگزین می‌شود.</label>
      <button type="submit" class="btn btn-danger"><?= icon('upload') ?><span>بازیابی</span></button>
    </form>
    <?php if ($safety): ?>
    <details class="disclosure"><summary>نسخه‌های ایمنی خودکار (<?= efa(count($safety)) ?>)</summary>
      <p class="hint">در پوشه storage/backups روی هاست (غیرقابل دسترسی از وب) نگه داشته می‌شوند؛ ۵ نسخه آخر.</p>
      <ul class="list"><?php foreach ($safety as $s): ?><li class="list-row"><span class="grow num" dir="ltr"><?= e($s['name']) ?></span><span class="muted small num"><?= e(fa((string)round($s['size'] / 1024))) ?> KB</span></li><?php endforeach; ?></ul>
    </details>
    <?php endif; ?>
    <?php if ($lastRestore !== ''): ?><p class="hint num">آخرین بازیابی: <?= e(jdate_fa($lastRestore)) ?></p><?php endif; ?>
  </section>

  <div class="stack">
    <section class="panel" aria-labelledby="im-h">
      <h2 id="im-h" class="section-title"><?= icon('athletes') ?>ورود ورزشکاران از فایل CSV</h2>
      <p class="hint">ستون‌های لازم: نام، نام خانوادگی، موبایل (ردیف بدون موبایل معتبر وارد نمی‌شود). اختیاری: کد ملی، تاریخ تولد (شمسی)، جنسیت، تماس اضطراری، یادداشت. قبل از ثبت، پیش‌نمایش و خطاها نشان داده می‌شود و ردیف‌های تکراری (کد ملی یا نام+موبایل) وارد نمی‌شوند.</p>
      <form method="post" action="<?= e(url('import/preview')) ?>" enctype="multipart/form-data" class="stack">
        <?= csrf_field() ?>
        <div class="field"><label for="csv">فایل CSV (UTF-8)</label><input id="csv" name="csv" type="file" accept=".csv,text/csv" required></div>
        <div class="btn-row">
          <button type="submit" class="btn btn-primary"><?= icon('eye') ?><span>پیش‌نمایش</span></button>
          <a class="btn btn-ghost" href="<?= e(url('import/template')) ?>" download><?= icon('download') ?><span>فایل نمونه</span></a>
        </div>
      </form>
    </section>

    <section class="panel" aria-labelledby="ex-h">
      <h2 id="ex-h" class="section-title"><?= icon('download') ?>خروجی CSV</h2>
      <div class="stack">
        <div class="btn-row">
          <a class="btn" href="<?= e(url('export/athletes')) ?>" download><?= icon('athletes') ?><span>همه ورزشکاران</span></a>
          <a class="btn btn-ghost" href="<?= e(url('export/athletes', ['status' => 'active'])) ?>" download>فقط فعال‌ها</a>
        </div>
        <form method="get" action="<?= e(url('')) ?>" class="stack" data-download>
          <input type="hidden" name="r" value="export/attendance">
          <div class="row-3">
            <div class="field"><label for="ex-from">حضور و غیاب از</label><?= jdate_input('from', Jdate::fromSql(Jdate::monthBounds(today_sql())[0]), [], false, 'ex-from') ?></div>
            <div class="field"><label for="ex-to">تا</label><?= jdate_input('to', Jdate::today(), [], false, 'ex-to') ?></div>
            <div class="field"><label for="ex-class">کلاس</label><select id="ex-class" name="class"><option value="">همه</option><?php foreach ($classes as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
          </div>
          <button type="submit" class="btn"><?= icon('attendance') ?><span>خروجی حضور و غیاب</span></button>
        </form>
      </div>
    </section>
  </div>
</div>

<section class="panel panel-flush" aria-labelledby="tb-h">
  <details class="disclosure disclosure-flush"><summary id="tb-h">محتوای پشتیبان (<?= efa(count($tables)) ?> جدول)</summary>
    <div class="table-wrap"><table class="table">
      <thead><tr><th scope="col">جدول</th><th scope="col" class="num">ردیف</th></tr></thead>
      <tbody><?php foreach ($tables as $t => $n): ?><tr><td><?= e($labels[$t] ?? $t) ?> <small class="muted" dir="ltr"><?= e($t) ?></small></td><td class="num"><?= efa(number_format($n, 0, '.', '٬')) ?></td></tr><?php endforeach; ?></tbody>
    </table></div>
  </details>
</section>
