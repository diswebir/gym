<?php
$age = age_from($a['birth_date']);
$attTotal = (int)($attStats['total'] ?? 0);
$attPresent = (int)($attStats['present'] ?? 0);
$attPct = $attTotal ? (int)round($attPresent * 100 / $attTotal) : null;
$activeEnr = array_filter($enrollments, static fn($x) => $x['status'] === 'active');
$o = static fn(string $k, $d = '') => $old[$k] ?? $d;
$crumbs = [[t('nav.athletes'), url('athletes')]];
$bal = $finance['balance'] ?? 0;
?>
<section class="profile-head">
  <?php if ($a['photo']): ?>
    <img class="avatar avatar-xl" src="<?= e(url('athletes/photo', ['id' => $a['id']])) ?>" alt="عکس <?= e($a['first_name']) ?>" width="96" height="96">
  <?php else: ?>
    <span class="avatar avatar-xl" aria-hidden="true"><?= e(initials($a['first_name'])) ?></span>
  <?php endif; ?>
  <div class="profile-id">
    <p class="profile-badges">
      <span class="badge <?= (int)$a['is_active'] ? 'badge-active' : 'badge-off' ?>"><?= e(t((int)$a['is_active'] ? 'status.active' : 'status.inactive')) ?></span>
      <?php if ($a['gender']): ?><span class="badge"><?= e(t('gender.' . $a['gender'])) ?></span><?php endif; ?>
      <?php if ($age !== null): ?><span class="badge num"><?= efa($age) ?> ساله</span><?php endif; ?>
      <?php if ($canFinance): ?>
        <a href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'finance'])) ?>" class="balance-pill <?= $bal > 0 ? 'is-debt' : ($bal < 0 ? 'is-credit' : 'is-clear') ?>">
          <?= icon('wallet', 'icon') ?><span class="num"><?= $bal > 0 ? 'بدهکار ' . e(money($bal)) : ($bal < 0 ? 'بستانکار ' . e(money(-$bal)) : 'تسویه') ?></span>
        </a>
      <?php endif; ?>
    </p>
    <dl class="facts">
      <?php if ($a['national_code']): ?><div><dt>کد ملی</dt><dd class="num" dir="ltr"><?= efa($a['national_code']) ?></dd></div><?php endif; ?>
      <?php if ($a['mobile']): ?><div><dt>موبایل</dt><dd class="num" dir="ltr"><a href="tel:<?= e($a['mobile']) ?>"><?= efa($a['mobile']) ?></a></dd></div><?php endif; ?>
      <?php if ($a['birth_date']): ?><div><dt>تولد</dt><dd class="num"><?= e(jdate_long($a['birth_date'])) ?></dd></div><?php endif; ?>
      <?php if ($a['emergency_name'] || $a['emergency_phone']): ?><div><dt>تماس اضطراری</dt><dd><?= e($a['emergency_name']) ?> <span class="num" dir="ltr"><?= efa($a['emergency_phone']) ?></span></dd></div><?php endif; ?>
      <div><dt>عضویت از</dt><dd class="num"><?= e(jdate_long($a['created_at'])) ?></dd></div>
    </dl>
  </div>
  <div class="profile-actions">
    <?php if ($admin): ?>
    <a class="btn btn-primary" href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'finance'])) ?>#pay"><?= icon('wallet') ?><span>ثبت پرداخت</span></a>
    <?php else: ?>
    <a class="btn btn-primary" href="#progress-form"><?= icon('chart') ?><span>ثبت ارزیابی</span></a>
    <?php endif; ?>
    <details class="menu" data-menu>
      <summary class="btn" aria-haspopup="true"><?= icon('more') ?><span>عملیات</span></summary>
      <ul class="menu-list">
        <?php if ($admin): ?>
        <li><a href="<?= e(url('athletes/form', ['id' => $a['id']])) ?>"><?= icon('edit') ?><span>ویرایش مشخصات</span></a></li>
        <li><a href="<?= e(url('enrollments', ['athlete' => $a['id']])) ?>"><?= icon('enrollments') ?><span>ثبت‌نام در کلاس</span></a></li>
        <li><a href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'plans'])) ?>#sell"><?= icon('ticket') ?><span>فروش اشتراک / بسته</span></a></li>
        <li><a href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>#progress-form"><?= icon('chart') ?><span>ثبت ارزیابی</span></a></li>
        <?php endif; ?>
        <li><a href="<?= e(url('athletes/card', ['id' => $a['id']])) ?>"><?= icon('card') ?><span>کارت ورزشکار (QR)</span></a></li>
        <li><a href="<?= e(url('kiosk', ['q' => $a['national_code'] ?: $a['mobile'] ?: ''])) ?>"><?= icon('scan') ?><span>ثبت ورود در کیوسک</span></a></li>
        <?php if ($admin): ?>
        <li><a href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>#portal"><?= icon('key') ?><span>پنل ورزشکار</span></a></li>
        <?php endif; ?>
      </ul>
    </details>
  </div>
</section>
<?php if ($a['notes']): ?><p class="note-box"><strong>یادداشت:</strong> <?= nl2br(e($a['notes'])) ?></p><?php endif; ?>

<?php $curPlans = array_values(array_filter($memberships, static fn($m) => in_array($m['state'], ['active', 'upcoming'], true))); ?>
<?php if ($canFinance || $admin): ?>
<nav class="tabs" aria-label="بخش‌های پرونده">
  <a class="tab" href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>"<?= $tab === 'overview' ? ' aria-current="page"' : '' ?>><?= icon('athletes') ?>نمای کلی</a>
  <?php if ($canFinance): ?>
  <a class="tab" href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'finance'])) ?>"<?= $tab === 'finance' ? ' aria-current="page"' : '' ?>><?= icon('wallet') ?>مالی<?php if ($finance['overdue'] > 0): ?><span class="badge badge-overdue">معوق</span><?php endif; ?></a>
  <?php endif; ?>
  <?php if ($admin): ?>
  <a class="tab" href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'plans'])) ?>"<?= $tab === 'plans' ? ' aria-current="page"' : '' ?>><?= icon('ticket') ?>اشتراک‌ها<?php if ($curPlans): ?><span class="badge badge-active num"><?= efa(count($curPlans)) ?></span><?php endif; ?></a>
  <?php endif; ?>
</nav>
<?php endif; ?>

<?php if ($tab === 'finance'): ?>
<?php require __DIR__ . ($admin ? '/finance.php' : '/finance_readonly.php'); ?>
<?php elseif ($tab === 'plans'): ?>
<?php require __DIR__ . '/plans.php'; ?>
<?php else: ?>
<section class="stat-grid stat-grid-compact" aria-label="خلاصه">
  <div class="stat"><span class="stat-num"><?= $attPct === null ? '—' : efa($attPct) . '٪' ?></span><span class="stat-label">نرخ حضور (<?= efa($attPresent) ?> از <?= efa($attTotal) ?> جلسه)</span></div>
  <div class="stat"><span class="stat-num"><?= efa(count($activeEnr)) ?></span><span class="stat-label">کلاس فعال</span></div>
  <div class="stat"><span class="stat-num"><?= efa(count($assessments)) ?></span><span class="stat-label">ارزیابی ثبت‌شده</span></div>
  <div class="stat"><span class="stat-num"><?= efa(count($sports)) ?></span><span class="stat-label">رشته</span></div>
</section>

<?php if ($curPlans || $checkins): ?>
<div class="grid-2">
  <section class="panel" aria-labelledby="mp-h">
    <header class="panel-head"><h2 id="mp-h">اشتراک‌های جاری</h2><?php if ($admin): ?><a class="link" href="<?= e(url('athletes/show', ['id' => $a['id'], 'tab' => 'plans'])) ?>">همه اشتراک‌ها</a><?php endif; ?></header>
    <?php if (!$curPlans): ?><div class="empty-inline"><?= icon('ticket') ?><span>اشتراک فعالی ندارد.</span></div><?php else: ?>
    <ul class="list"><?php foreach ($curPlans as $m): ?><li class="list-row"><?= partial('membership_line', ['m' => $m]) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
  <section class="panel" aria-labelledby="ck-h">
    <header class="panel-head"><h2 id="ck-h">ورودهای اخیر (کیوسک)</h2></header>
    <?php if (!$checkins): ?><div class="empty-inline"><?= icon('scan') ?><span>هنوز ورودی ثبت نشده است.</span></div><?php else: ?>
    <ul class="list"><?php foreach ($checkins as $k): ?>
      <li class="list-row<?= $k['status'] === 'void' ? ' is-muted' : '' ?>"><span class="grow"><strong class="num"><?= e(jdate_fa(substr($k['checked_at'], 0, 10))) ?> · <?= e(time_fa(substr($k['checked_at'], 11, 8))) ?></strong>
        <small class="muted block"><?= e($k['plan_title'] ?: ($k['class_title'] ?: 'بدون اشتراک')) ?><?= (int)$k['deducted'] ? ' · یک جلسه کسر شد' : '' ?> · <?= $k['method'] === 'qr' ? 'QR' : 'دستی' ?></small></span>
        <?php if ($k['status'] === 'void'): ?><span class="badge badge-void">باطل</span><?php endif; ?></li>
    <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
<?php endif; ?>

<div class="grid-2">
  <section class="panel" aria-labelledby="sports-h">
    <h2 id="sports-h" class="section-title">رشته‌ها و سطح</h2>
    <?php if (!$sports): ?><p class="empty">به هیچ رشته‌ای اختصاص داده نشده است.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($sports as $s): ?>
      <li class="list-row">
        <span class="grow"><strong><?= e($s['name']) ?></strong><?php if ($s['level']): ?> <span class="chip"><?= e($s['level']) ?></span><?php endif; ?>
          <?php if ($s['started_on']): ?><small class="muted block">از <?= e(jdate_long($s['started_on'])) ?></small><?php endif; ?></span>
        <?php if ($admin): ?>
        <form method="post" action="<?= e(url('athletes/unsport', ['id' => $a['id']])) ?>" class="inline" data-confirm="این رشته از پروفایل حذف شود؟">
          <?= csrf_field() ?><input type="hidden" name="sport_id" value="<?= (int)$s['sport_id'] ?>">
          <button class="icon-btn icon-btn-sm" type="submit" aria-label="حذف رشته <?= e($s['name']) ?>"><?= icon('trash') ?></button>
        </form>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if ($admin && $allSports): ?>
    <details class="disclosure">
      <summary>افزودن یا به‌روزرسانی رشته / کمربند</summary>
      <form method="post" action="<?= e(url('athletes/sport', ['id' => $a['id']])) ?>" class="stack" novalidate>
        <?= csrf_field() ?>
        <div class="row-3">
          <div class="field"><label for="as-sport">رشته</label>
            <select id="as-sport" name="sport_id" required><?php foreach ($allSports as $s): ?><option value="<?= (int)$s['id'] ?>"><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
          <div class="field"><label for="as-level">سطح / کمربند</label><input id="as-level" name="level" type="text" maxlength="80" placeholder="مثلاً: کمربند سبز"></div>
          <div class="field"><label for="as-start">شروع</label><?= jdate_input('started_on', '', [], false, 'as-start') ?></div>
        </div>
        <button class="btn btn-sm btn-primary" type="submit"><?= e(t('common.save')) ?></button>
      </form>
    </details>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="enr-h">
    <h2 id="enr-h" class="section-title">کلاس‌ها</h2>
    <?php if (!$enrollments): ?><p class="empty">در کلاسی ثبت‌نام نکرده است.</p><?php else: ?>
    <ul class="list">
      <?php foreach ($enrollments as $en): ?>
      <li class="list-row<?= $en['status'] === 'active' ? '' : ' is-muted' ?>">
        <span class="grow">
          <?php if ($admin || (int)$en['coach_id'] === Auth::coachId()): ?><a href="<?= e(url('classes/show', ['id' => $en['class_id']])) ?>"><?= e($en['title']) ?></a><?php else: ?><?= e($en['title']) ?><?php endif; ?>
          <small class="muted block"><?= e($en['sport_name']) ?> · <?= e(days_label((int)$en['days_mask'], true)) ?> · <span class="num"><?= e(time_fa($en['start_time'])) ?></span></small>
          <small class="muted block num"><?= e(jdate_fa($en['start_date'])) ?> تا <?= $en['end_date'] ? e(jdate_fa($en['end_date'])) : 'نامحدود' ?></small>
        </span>
        <span class="badge badge-<?= e($en['status']) ?>"><?= e(t('enr.' . $en['status'])) ?></span>
        <?php if ($admin): ?><?= partial('enrollment_actions', ['en' => $en + ['first_name' => $a['first_name'], 'last_name' => $a['last_name']], 'back' => 'athlete']) ?><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<?php if ($admin): ?><?= partial('athlete_portal_panel', ['a' => $a, 'portal' => $portal, 'portalInvite' => $portalInvite]) ?><?php endif; ?>

<section class="panel" id="progress" aria-labelledby="progress-h">
  <header class="panel-head"><h2 id="progress-h">روند پیشرفت</h2></header>
  <?php if (!$series): ?>
    <p class="empty">هنوز ارزیابی عددی ثبت نشده است. با ثبت وزن، امتیاز یا یک شاخص دلخواه (مثلاً «تعداد شنا» یا «دوی ۶۰ متر - ثانیه») نمودار پیشرفت ساخته می‌شود.</p>
  <?php else: ?>
  <div class="chart-grid">
    <?php foreach ($series as $label => $pts):
      $first = $pts[0][1]; $last = $pts[count($pts) - 1][1]; $diff = $last - $first; ?>
    <figure class="chart-card">
      <figcaption>
        <strong><?= e($label) ?></strong>
        <span class="num">آخرین: <?= efa(rtrim(rtrim(number_format($last, 2, '.', ''), '0'), '.')) ?></span>
        <?php if (count($pts) > 1): ?><span class="delta num <?= $diff > 0 ? 'up' : ($diff < 0 ? 'down' : '') ?>"><?= $diff > 0 ? '+' : '' ?><?= efa(rtrim(rtrim(number_format($diff, 2, '.', ''), '0'), '.') ?: '0') ?></span><?php endif; ?>
      </figcaption>
      <?= Chart::line($pts, $label) ?>
    </figure>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <details class="disclosure" id="progress-form"<?= $errors ? ' open' : '' ?>>
    <summary>ثبت ارزیابی جدید</summary>
    <form method="post" action="<?= e(url('progress/save', ['athlete_id' => $a['id']])) ?>" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="row-3">
        <div class="field"><label for="p-date">تاریخ</label><?= jdate_input('date', (string)$o('dateJ', Jdate::today()), $errors, true, 'p-date') ?><?= field_error($errors, 'date') ?></div>
        <div class="field"><label for="p-sport">رشته (اختیاری)</label>
          <select id="p-sport" name="sport_id"><option value="">—</option><?php foreach ($allSports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $o('sportId')) ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label for="p-weight">وزن (کیلوگرم)</label><input id="p-weight" name="weight" type="text" inputmode="decimal" dir="ltr" value="<?= e($o('weight')) ?>"<?= aria_err($errors, 'weight') ?>><?= field_error($errors, 'weight') ?></div>
      </div>
      <div class="row-3">
        <div class="field"><label for="p-mname">نام شاخص</label><input id="p-mname" name="metric_name" type="text" maxlength="80" list="metric-names" placeholder="مثلاً: دراز و نشست در دقیقه" value="<?= e($o('metricName')) ?>"<?= aria_err($errors, 'metric_name') ?>><?= field_error($errors, 'metric_name') ?>
          <datalist id="metric-names"><?php foreach ($metricNames as $mn): ?><option value="<?= e($mn) ?>"><?php endforeach; ?></datalist></div>
        <div class="field"><label for="p-mval">مقدار شاخص</label><input id="p-mval" name="metric_value" type="text" inputmode="decimal" dir="ltr" value="<?= e($o('metricValue')) ?>"<?= aria_err($errors, 'metric_value') ?>><?= field_error($errors, 'metric_value') ?></div>
        <div class="field"><label for="p-score">امتیاز مربی (۰ تا ۱۰۰)</label><input id="p-score" name="score" type="text" inputmode="numeric" dir="ltr" value="<?= e($o('score')) ?>"<?= aria_err($errors, 'score') ?>><?= field_error($errors, 'score') ?></div>
      </div>
      <div class="field"><label for="p-notes">یادداشت مربی</label><textarea id="p-notes" name="notes" rows="2" maxlength="3000"><?= e($o('notes')) ?></textarea></div>
      <button type="submit" class="btn btn-primary">ثبت ارزیابی</button>
    </form>
  </details>
</section>

<section class="panel" aria-labelledby="tl-h">
  <h2 id="tl-h" class="section-title">تاریخچه</h2>
  <?php if (!$timeline): ?><p class="empty">هنوز سابقه‌ای ثبت نشده است.</p><?php else: ?>
  <ol class="tl">
    <?php foreach ($timeline as $item): $r = $item['row']; ?>
    <li class="tl-item tl-<?= e($item['type']) ?><?= $item['type'] === 'attendance' ? ' tl-att-' . e($r['status']) : '' ?>">
      <time class="tl-date num" datetime="<?= e($item['date']) ?>"><?= e(jdate_fa($item['date'])) ?></time>
      <div class="tl-body">
        <?php if ($item['type'] === 'assessment'): ?>
          <p><strong>ارزیابی</strong><?= $r['sport_name'] ? ' · ' . e($r['sport_name']) : '' ?>
            <?php if ($r['weight'] !== null): ?> <span class="chip num">وزن <?= efa($r['weight'] + 0) ?></span><?php endif; ?>
            <?php if ($r['metric_name'] !== null): ?> <span class="chip"><?= e($r['metric_name']) ?>: <span class="num"><?= efa($r['metric_value'] + 0) ?></span></span><?php endif; ?>
            <?php if ($r['score'] !== null): ?> <span class="chip num">امتیاز <?= efa($r['score']) ?></span><?php endif; ?>
          </p>
          <?php if ($r['notes']): ?><p class="muted small"><?= nl2br(e($r['notes'])) ?></p><?php endif; ?>
          <p class="muted small">ثبت: <?= e($r['recorder'] ?? '—') ?></p>
          <?php if ($admin || (int)$r['recorded_by'] === Auth::id()): ?>
          <form method="post" action="<?= e(url('progress/delete', ['id' => $r['id']])) ?>" class="inline" data-confirm="این ارزیابی حذف شود؟">
            <?= csrf_field() ?><button class="link-btn small" type="submit">حذف</button>
          </form>
          <?php endif; ?>
        <?php elseif ($item['type'] === 'attendance'): ?>
          <p><span class="badge badge-att-<?= e($r['status']) ?>"><?= e(t('att.' . $r['status'])) ?></span> در <?= e($r['title']) ?></p>
        <?php else: ?>
          <p><strong>ثبت‌نام</strong> در <?= e($r['title']) ?> <span class="badge badge-<?= e($r['status']) ?>"><?= e(t('enr.' . $r['status'])) ?></span></p>
        <?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($admin): ?><template id="tpl-enr-end"><?= partial('enrollment_end_form', ['inDialog' => true, 'back' => 'athlete']) ?></template><?php endif; ?>
