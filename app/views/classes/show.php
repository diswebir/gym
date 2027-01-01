<?php $full = $activeCount >= (int)$class['capacity']; ?>
<section class="hero-strip">
  <div class="hero-main">
    <p class="eyebrow"><?= e($class['sport_name']) ?></p>
    <p class="hero-meta"><?= icon('coaches') ?> <?= $class['coach_name'] ? e($class['coach_name']) : 'بدون مربی' ?></p>
    <p class="hero-meta"><?= icon('classes') ?> <?= e(days_label((int)$class['days_mask'])) ?></p>
    <p class="hero-meta num"><?= icon('clock') ?> <?= e(time_fa($class['start_time'])) ?> تا <?= e(time_fa($class['end_time'])) ?><?= $class['location'] ? ' · ' . e($class['location']) : '' ?></p>
    <?php if ($class['fee'] !== null): ?><p class="hero-meta">شهریه <span class="num"><?= e(money((int)$class['fee'])) ?></span> (<?= e(t('fee.' . ($class['fee_period'] ?? 'monthly'))) ?>)</p><?php endif; ?>
  </div>
  <div class="hero-side">
    <div class="big-count"><span class="num"><?= efa($activeCount) ?></span><small>از <?= efa($class['capacity']) ?> نفر</small></div>
    <meter min="0" max="<?= (int)$class['capacity'] ?>" low="<?= (int)floor($class['capacity'] * 0.7) ?>" high="<?= (int)ceil($class['capacity'] * 0.9) ?>" optimum="0" value="<?= (int)$activeCount ?>" aria-label="ظرفیت پرشده"></meter>
    <div class="btn-row">
      <a class="btn btn-primary" href="<?= e(url('attendance', ['class' => $class['id']])) ?>"><?= icon('attendance') ?><span>حضور و غیاب</span></a>
      <?php if ($admin): ?><a class="btn" href="<?= e(url('classes/form', ['id' => $class['id']])) ?>"><?= icon('edit') ?><span>ویرایش</span></a><?php endif; ?>
    </div>
  </div>
</section>
<?php if ($feeImpact !== null): ?>
<section class="callout" aria-labelledby="fee-h">
  <span class="callout-icon" aria-hidden="true"><?= icon('wallet') ?></span>
  <div class="grow">
    <h2 id="fee-h">شهریه کلاس به <?= e(money((int)$class['fee'])) ?> تغییر کرد</h2>
    <p><?= $feeImpact ? efa(count($feeImpact)) . ' صورتحساب پرداخت‌نشده (یا ناقص) در دوره جاری و آینده با شهریه قبلی صادر شده است. شهریه جدید روی آن‌ها هم اعمال شود؟ تخفیف هر ثبت‌نام حفظ می‌شود.' : 'صورتحساب باز دوره جاری وجود ندارد؛ شهریه جدید از دوره بعد اعمال می‌شود.' ?></p>
  </div>
  <?php if ($feeImpact): ?>
  <form method="post" action="<?= e(url('classes/apply-fee', ['id' => $class['id']])) ?>" class="btn-row">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-primary">اعمال روی <?= efa(count($feeImpact)) ?> صورتحساب</button>
    <a class="btn" href="<?= e(url('classes/show', ['id' => $class['id']])) ?>">فقط از دوره بعد</a>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php if (!(int)$class['is_active']): ?><div class="flash flash-info" role="status">این کلاس غیرفعال است.</div><?php endif; ?>

<div class="grid-2 grid-wide-first">
  <section class="panel" aria-labelledby="roster-h">
    <header class="panel-head"><h2 id="roster-h">ورزشکاران کلاس</h2></header>
    <?php if (!$roster): ?>
      <p class="empty">هنوز کسی در این کلاس ثبت‌نام نکرده است.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table responsive">
      <thead><tr><th scope="col">نام</th><th scope="col">از تاریخ</th><th scope="col">تا تاریخ</th><th scope="col">حضور</th><th scope="col">وضعیت</th><?php if ($admin): ?><th scope="col"><span class="sr-only">عملیات</span></th><?php endif; ?></tr></thead>
      <tbody>
      <?php foreach ($roster as $r): ?>
      <tr<?= $r['status'] === 'active' ? '' : ' class="is-muted"' ?>>
        <td class="primary"><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a></td>
        <td class="num" data-label="از تاریخ"><?= e(jdate_fa($r['start_date'])) ?></td>
        <td class="num" data-label="تا تاریخ"><?= e(jdate_fa($r['end_date'])) ?></td>
        <td class="num" data-label="حضور"><?= efa($r['attended']) ?> جلسه</td>
        <td class="pin" data-label="وضعیت"><span class="badge badge-<?= e($r['status']) ?>"><?= e(t('enr.' . $r['status'])) ?></span></td>
        <?php if ($admin): ?>
        <td class="actions">
          <?= partial('enrollment_actions', ['en' => $r + ['class_title' => $class['title']], 'back' => 'class']) ?>
        </td>
        <?php endif; ?>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>

  <div class="stack">
    <?php if ($admin): ?>
    <section class="panel" aria-labelledby="enroll-h">
      <h2 id="enroll-h" class="section-title">ثبت‌نام در این کلاس</h2>
      <?php if ($full): ?>
        <p class="flash flash-info">ظرفیت کلاس تکمیل است. برای ثبت‌نام جدید ظرفیت را افزایش دهید یا یک ثبت‌نام را پایان دهید.</p>
      <?php elseif (!$candidates): ?>
        <p class="empty">ورزشکار فعالی برای ثبت‌نام نیست. <a href="<?= e(url('athletes/form')) ?>">ورزشکار جدید</a></p>
      <?php else: ?>
      <form method="post" action="<?= e(url('enrollments/save')) ?>" class="stack" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="class_id" value="<?= (int)$class['id'] ?>">
        <input type="hidden" name="back" value="class">
        <div class="field">
          <label for="athlete_id">ورزشکار</label>
          <select id="athlete_id" name="athlete_id" required>
            <option value="">انتخاب کنید</option>
            <?php foreach ($candidates as $a): ?><option value="<?= (int)$a['id'] ?>"><?= e($a['last_name'] . '، ' . $a['first_name']) ?><?= $a['national_code'] ? ' — ' . efa($a['national_code']) : '' ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="row-2">
          <div class="field"><label for="start_j">از تاریخ</label><?= jdate_input('start_j', Jdate::today(), [], true) ?></div>
          <div class="field"><label for="end_j">تا تاریخ (اختیاری)</label><?= jdate_input('end_j', '') ?></div>
        </div>
        <?php if ($class['fee'] !== null): ?>
        <div class="field"><label for="discount_pct">تخفیف شهریه (درصد)</label><input id="discount_pct" name="discount_pct" type="text" inputmode="numeric" dir="ltr" maxlength="3" placeholder="۰"></div>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span>ثبت‌نام</span></button>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="panel" aria-labelledby="sessions-h">
      <h2 id="sessions-h" class="section-title">جلسات اخیر</h2>
      <?php if (!$sessions): ?>
        <p class="empty">هنوز حضور و غیابی ثبت نشده است.</p>
      <?php else: ?>
      <ul class="list">
        <?php foreach ($sessions as $s): ?>
        <li class="list-row">
          <a class="grow num" href="<?= e(url('attendance', ['class' => $class['id'], 'date' => Jdate::fromSql($s['session_date'])])) ?>"><?= e(jdate_long($s['session_date'])) ?></a>
          <span class="num small"><?= efa((int)$s['present']) ?> حاضر از <?= efa($s['total']) ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php if ($admin): ?><template id="tpl-enr-end"><?= partial('enrollment_end_form', ['inDialog' => true, 'back' => 'class']) ?></template><?php endif; ?>
