<?php $selAthlete = $old['athlete_id'] ?? $preAthlete; $selClass = $old['class_id'] ?? $preClass; ?>
<div class="grid-2 grid-narrow-first">
  <section class="panel" aria-labelledby="new-enr-h">
    <h2 id="new-enr-h" class="section-title">ثبت‌نام جدید</h2>
    <?php if (!$athletes || !$classes): ?>
      <p class="empty">برای ثبت‌نام، حداقل یک <a href="<?= e(url('athletes/form')) ?>">ورزشکار فعال</a> و یک <a href="<?= e(url('classes/form')) ?>">کلاس فعال</a> لازم است.</p>
    <?php else: ?>
    <form method="post" action="<?= e(url('enrollments/save')) ?>" class="stack" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="athlete_id">ورزشکار <span class="req" aria-hidden="true">*</span></label>
        <select id="athlete_id" name="athlete_id" required<?= aria_err($errors, 'athlete_id') ?>>
          <option value="">انتخاب کنید</option>
          <?php foreach ($athletes as $a): ?><option value="<?= (int)$a['id'] ?>"<?= selected($a['id'], $selAthlete) ?>><?= e($a['last_name'] . '، ' . $a['first_name']) ?><?= $a['national_code'] ? ' — ' . efa($a['national_code']) : '' ?></option><?php endforeach; ?>
        </select>
        <?= field_error($errors, 'athlete_id') ?>
      </div>
      <div class="field">
        <label for="class_id">کلاس <span class="req" aria-hidden="true">*</span></label>
        <select id="class_id" name="class_id" required<?= aria_err($errors, 'class_id') ?>>
          <option value="">انتخاب کنید</option>
          <?php foreach ($classes as $c): $isFull = (int)$c['enrolled'] >= (int)$c['capacity']; ?>
          <option value="<?= (int)$c['id'] ?>"<?= selected($c['id'], $selClass) ?><?= $isFull ? ' disabled' : '' ?>><?= e($c['title'] . ' (' . $c['sport_name'] . ')') ?> — <?= efa($c['enrolled']) ?>/<?= efa($c['capacity']) ?><?= $isFull ? ' · تکمیل' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'class_id') ?>
      </div>
      <div class="row-2">
        <div class="field"><label for="start_j">از تاریخ</label><?= jdate_input('start_j', (string)($old['start_j'] ?? Jdate::today()), $errors, true) ?><?= field_error($errors, 'start_j') ?></div>
        <div class="field"><label for="end_j">تا تاریخ (اختیاری)</label><?= jdate_input('end_j', (string)($old['end_j'] ?? ''), $errors) ?><?= field_error($errors, 'end_j') ?></div>
      </div>
      <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span>ثبت‌نام</span></button>
    </form>
    <?php endif; ?>
  </section>

  <section class="panel" aria-labelledby="enr-list-h">
    <header class="panel-head">
      <h2 id="enr-list-h">ثبت‌نام‌ها</h2>
      <form method="get" action="<?= e(url('')) ?>" class="filters">
        <input type="hidden" name="r" value="enrollments">
        <?php if ($classId): ?><input type="hidden" name="class" value="<?= (int)$classId ?>"><?php endif; ?>
        <label class="sr-only" for="f-st">وضعیت</label>
        <select id="f-st" name="status" data-autosubmit>
          <?php foreach (['active', 'ended', 'cancelled', 'all'] as $st): ?><option value="<?= $st ?>"<?= selected($st, $status) ?>><?= e($st === 'all' ? 'همه' : t('enr.' . $st)) ?></option><?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
      </form>
    </header>
    <?php if (!$rows): ?><p class="empty">موردی نیست.</p><?php else: ?>
    <div class="table-wrap">
    <table class="table">
      <thead><tr><th scope="col">ورزشکار</th><th scope="col">کلاس</th><th scope="col">از</th><th scope="col">تا</th><th scope="col">وضعیت</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a></td>
        <td><a href="<?= e(url('classes/show', ['id' => $r['class_id']])) ?>"><?= e($r['class_title']) ?></a> <small class="muted"><?= e($r['sport_name']) ?></small></td>
        <td class="num"><?= e(jdate_fa($r['start_date'])) ?></td>
        <td class="num"><?= e(jdate_fa($r['end_date'])) ?></td>
        <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(t('enr.' . $r['status'])) ?></span></td>
        <td class="actions">
          <?php if ($r['status'] === 'active'): ?>
          <form method="post" action="<?= e(url('enrollments/end', ['id' => $r['id']])) ?>" class="inline" data-confirm="ثبت‌نام پایان یابد؟">
            <?= csrf_field() ?><input type="hidden" name="status" value="ended">
            <button class="btn btn-sm btn-ghost" type="submit">پایان</button>
          </form>
          <form method="post" action="<?= e(url('enrollments/end', ['id' => $r['id']])) ?>" class="inline" data-confirm="ثبت‌نام لغو شود؟">
            <?= csrf_field() ?><input type="hidden" name="status" value="cancelled">
            <button class="btn btn-sm btn-ghost" type="submit">لغو</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </section>
</div>
