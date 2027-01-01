<?php $stBadge = ['sent' => ['badge-paid', 'ارسال شد'], 'failed' => ['badge-overdue', 'ناموفق'], 'logged' => ['badge-unpaid', 'ثبت آزمایشی']];
$kinds = ['test' => 'آزمایشی'] + array_map(static fn($t) => $t[0], Sms::TEMPLATES); ?>
<div class="toolbar">
  <p class="muted num"><?= efa($total) ?> پیامک</p>
  <form method="get" action="<?= e(url('')) ?>" class="filters">
    <input type="hidden" name="r" value="sms/log">
    <label class="sr-only" for="f-st">وضعیت</label>
    <select id="f-st" name="status" data-autosubmit><option value="">همه وضعیت‌ها</option><?php foreach ($stBadge as $k => [, $l]): ?><option value="<?= e($k) ?>"<?= selected($k, $status) ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <label class="sr-only" for="f-k">نوع</label>
    <select id="f-k" name="kind" data-autosubmit><option value="">همه انواع</option><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $kind) ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <noscript><button class="btn btn-sm" type="submit">اعمال</button></noscript>
  </form>
</div>
<?php if (!$rows): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('sms') ?></span><h2>پیامکی با این فیلتر نیست</h2></div>
<?php else: ?>
<div class="table-wrap">
<table class="table responsive">
  <thead><tr><th scope="col">گیرنده</th><th scope="col">نوع</th><th scope="col">متن</th><th scope="col">سرویس</th><th scope="col">زمان</th><th scope="col">وضعیت</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): [$bc, $bl] = $stBadge[$r['status']]; ?>
  <tr>
    <td class="primary"><?php if ($r['athlete_id']): ?><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><?php endif; ?><span class="cell-sub num" dir="ltr"><?= efa($r['mobile']) ?></span></td>
    <td data-label="نوع"><?= e($kinds[$r['kind']] ?? $r['kind']) ?></td>
    <td data-label="متن" class="sms-body"><span><?= e($r['body']) ?><?php if ($r['error']): ?><span class="cell-sub text-danger"><?= e($r['error']) ?></span><?php endif; ?></span></td>
    <td data-label="سرویس"><?= e(Sms::DRIVERS[$r['driver']] ?? $r['driver']) ?><?= $r['provider_ref'] ? '<span class="cell-sub num" dir="ltr">#' . e($r['provider_ref']) . '</span>' : '' ?></td>
    <td class="num" data-label="زمان"><?= e(jdate_fa($r['created_at'])) ?> <?= e(fa(substr($r['created_at'], 11, 5))) ?><?= $r['sender_name'] ? '<span class="cell-sub">' . e($r['sender_name']) . '</span>' : '' ?></td>
    <td class="pin" data-label="وضعیت"><span class="badge badge-dot <?= e($bc) ?>"><?= e($bl) ?></span></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= partial('pager', ['page' => $page, 'pages' => $pages, 'route' => 'sms/log', 'params' => array_filter(['status' => $status, 'kind' => $kind])]) ?>
<?php endif; ?>
