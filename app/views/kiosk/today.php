<div class="toolbar">
  <nav class="date-nav" aria-label="روز">
    <a class="btn btn-sm" href="<?= e(url('kiosk/today', ['d' => $prev])) ?>"><?= icon('chevron', 'icon flip') ?><span>روز قبل</span></a>
    <strong class="num"><?= e(jdate_long($date)) ?></strong>
    <?php if ($next): ?><a class="btn btn-sm" href="<?= e(url('kiosk/today', ['d' => $next])) ?>"><span>روز بعد</span><?= icon('chevron') ?></a><?php endif; ?>
  </nav>
  <a class="btn btn-primary" href="<?= e(url('kiosk')) ?>"><?= icon('scan') ?><span>باز کردن کیوسک</span></a>
</div>
<section class="panel panel-flush" aria-labelledby="ck-h">
  <header class="panel-head"><h2 id="ck-h">ورودها <span class="panel-sub num"><?= efa(count(array_filter($rows, static fn($r) => $r['status'] === 'ok'))) ?> ورود معتبر</span></h2></header>
  <?php if (!$rows): ?><div class="empty-inline"><?= icon('scan') ?><span>در این روز ورودی ثبت نشده است.</span></div><?php else: ?>
  <div class="table-wrap"><table class="table responsive">
    <thead><tr><th scope="col">ورزشکار</th><th scope="col">ساعت</th><th scope="col">اشتراک / کلاس</th><th scope="col">روش</th><th scope="col">ثبت‌کننده</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
    <tr class="<?= $r['status'] === 'void' ? 'is-muted' : '' ?>">
      <td class="primary"><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id']])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a><?= $r['status'] === 'void' ? ' <span class="badge badge-void">باطل</span>' : '' ?></td>
      <td class="num" data-label="ساعت"><?= e(time_fa(substr($r['checked_at'], 11, 8))) ?></td>
      <td data-label="مورد"><?= e($r['plan_title'] ?: '—') ?><?= (int)$r['deducted'] ? ' <span class="chip">−۱ جلسه</span>' : '' ?><?= $r['class_title'] ? '<span class="cell-sub">' . e($r['class_title']) . '</span>' : '' ?></td>
      <td data-label="روش"><?= $r['method'] === 'qr' ? 'QR' : 'دستی' ?></td>
      <td data-label="ثبت‌کننده"><?= e($r['recorder'] ?? '—') ?></td>
      <td class="pin"><?php if ($r['status'] === 'ok'): ?>
        <form method="post" action="<?= e(url('kiosk/void')) ?>" data-confirm="این ورود باطل شود؟<?= (int)$r['deducted'] ? ' جلسه کسرشده به بسته برمی‌گردد.' : '' ?>" data-confirm-ok="ابطال">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit" class="btn btn-sm btn-ghost">ابطال</button>
        </form><?php endif; ?></td>
    </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
