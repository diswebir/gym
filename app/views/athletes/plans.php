<?php
/** Athlete profile, "plans" tab (admin): memberships + sell form. */
$pe = $planErrors ?? [];
?>
<div class="grid-2 grid-wide-first">
  <section class="panel panel-flush" aria-labelledby="mem-h">
    <header class="panel-head"><h2 id="mem-h">اشتراک‌ها و بسته‌ها</h2><a class="link" href="<?= e(url('plans')) ?>">تعریف اشتراک‌ها</a></header>
    <?php if (!$memberships): ?><div class="empty-inline"><?= icon('ticket') ?><span>هنوز اشتراکی فروخته نشده است.</span></div><?php else: ?>
    <ul class="list membership-list">
      <?php foreach ($memberships as $m): ?>
      <li class="list-row<?= in_array($m['state'], ['active', 'upcoming'], true) ? '' : ' is-muted' ?>">
        <?= partial('membership_line', ['m' => $m]) ?>
        <?php if ($m['state'] !== 'cancelled'): ?>
        <?= dialog_link(icon('x') . '<span class="sr-only">لغو اشتراک ' . e($m['title']) . '</span>', url('athletes/show', ['id' => $a['id'], 'tab' => 'plans', 'cancel' => $m['id']]) . '#cancel-' . (int)$m['id'],
            'tpl-mem-cancel', url('plans/cancel', ['id' => $m['id']]), 'لغو اشتراک «' . $m['title'] . '»', 'مبلغ پرداخت‌شده خودکار برنمی‌گردد؛ استرداد را از بخش مالی ثبت کنید.', 'icon-btn icon-btn-sm', 'لغو اشتراک') ?>
        <?php endif; ?>
      </li>
      <?php if ($m['state'] !== 'cancelled' && get_int('cancel') === (int)$m['id']): ?>
      <li class="list-row" id="cancel-<?= (int)$m['id'] ?>"><?= partial('membership_cancel_form', ['mid' => (int)$m['id']]) ?></li>
      <?php endif; ?>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <section class="panel" id="sell" aria-labelledby="sell-h">
    <h2 id="sell-h" class="section-title"><?= icon('ticket') ?>فروش اشتراک / بسته</h2>
    <?php if (!$plans): ?>
      <p class="empty">اشتراک قابل فروشی تعریف نشده است. <a href="<?= e(url('plans/form')) ?>">تعریف اشتراک</a></p>
    <?php else: ?>
    <form method="post" action="<?= e(url('plans/sell')) ?>" class="stack" novalidate>
      <?= csrf_field() ?><input type="hidden" name="athlete_id" value="<?= (int)$a['id'] ?>">
      <fieldset class="field">
        <legend>اشتراک</legend>
        <div class="plan-pick">
          <?php foreach ($plans as $i => $p): ?>
          <label class="provider<?= $i === 0 ? ' is-on' : '' ?>"><input type="radio" name="plan_id" value="<?= (int)$p['id'] ?>"<?= checked($i === 0) ?>>
            <span><strong><?= e($p['title']) ?></strong><small class="num"><?= e(money((int)$p['price'])) ?> · <?= $p['kind'] === 'sessions' ? efa((int)$p['sessions']) . ' جلسه در ' : '' ?><?= efa((int)$p['duration_days']) ?> روز</small></span></label>
          <?php endforeach; ?>
        </div>
        <?= field_error($pe, 'plan_id') ?>
      </fieldset>
      <div class="row-2">
        <div class="field"><label for="m-start">شروع</label><?= jdate_input('start_j', Jdate::today(), $pe, true, 'm-start') ?><?= field_error($pe, 'start_j') ?></div>
        <div class="field"><label for="m-discount">تخفیف</label><?= money_input('discount', null, $pe, false, 'm-discount') ?><?= field_error($pe, 'discount') ?></div>
      </div>
      <div class="field"><label for="m-note">یادداشت</label><input id="m-note" name="note" type="text" maxlength="200"></div>
      <p class="hint">صورتحساب اشتراک با سررسید روز شروع صادر می‌شود و مثل شهریه کلاس‌ها، پرداخت‌ها به ترتیب سررسید روی آن می‌نشیند.</p>
      <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span>ثبت اشتراک و صدور صورتحساب</span></button>
    </form>
    <?php endif; ?>
  </section>
</div>
<template id="tpl-mem-cancel"><?= partial('membership_cancel_form', ['mid' => 0, 'inDialog' => true]) ?></template>
