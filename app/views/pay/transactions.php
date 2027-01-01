<?php $tones = ['paid' => 'paid', 'failed' => 'void', 'cancelled' => 'void', 'pending' => 'unpaid', 'verifying' => 'partial', 'new' => 'unpaid']; ?>
<section class="kpi-strip" aria-label="خلاصه پرداخت آنلاین">
  <div class="kpi"><span class="kpi-label">وضعیت درگاه</span><span class="kpi-value kpi-text"><?= $enabled ? e($gateway) : 'غیرفعال' ?></span><span class="kpi-meta"><?= $enabled ? ($sandbox ? 'حالت آزمایشی (سندباکس)' : 'حالت واقعی') : '<a href="' . e(url('settings')) . '#pay">فعال‌سازی در تنظیمات</a>' ?></span></div>
  <div class="kpi"><span class="kpi-label">موفق در این ماه</span><span class="kpi-value num"><?= e(amount_fa((int)$sum['s'])) ?> <small><?= e(currency_label()) ?></small></span><span class="kpi-meta num"><?= efa((int)$sum['n']) ?> تراکنش</span></div>
  <div class="kpi<?= $stuck ? ' kpi-alert' : '' ?>"><span class="kpi-label">بلاتکلیف (بیش از ۳۰ دقیقه)</span><span class="kpi-value num"><?= efa($stuck) ?></span><span class="kpi-meta">با «بررسی دوباره» از درگاه استعلام کنید</span></div>
</section>
<div class="toolbar">
  <nav class="chips-row" aria-label="فیلتر وضعیت">
    <a class="chip<?= $status === '' ? ' is-on' : '' ?>" href="<?= e(url('pay/transactions')) ?>"<?= $status === '' ? ' aria-current="page"' : '' ?>>همه</a>
    <?php foreach (Payment::STATUSES as $k => $l): if ($k === 'new') { continue; } ?>
    <a class="chip<?= $status === $k ? ' is-on' : '' ?>" href="<?= e(url('pay/transactions', ['status' => $k])) ?>"<?= $status === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a>
    <?php endforeach; ?>
  </nav>
</div>
<section class="panel panel-flush" aria-labelledby="tx-h">
  <header class="panel-head"><h2 id="tx-h">تراکنش‌ها <span class="panel-sub num"><?= efa($total) ?> مورد</span></h2></header>
  <?php if (!$rows): ?><div class="empty-inline"><?= icon('transactions') ?><span>تراکنشی ثبت نشده است.</span></div><?php else: ?>
  <div class="table-wrap"><table class="table responsive">
    <thead><tr><th scope="col">#</th><th scope="col">ورزشکار</th><th scope="col" class="amount">مبلغ</th><th scope="col">درگاه</th><th scope="col">زمان</th><th scope="col">پیگیری</th><th scope="col">وضعیت</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
    <tr>
      <td class="num" data-label="#"><?= efa($r['id']) ?></td>
      <td class="primary"><a href="<?= e(url('athletes/show', ['id' => $r['athlete_id'], 'tab' => 'finance'])) ?>"><?= e($r['first_name'] . ' ' . $r['last_name']) ?></a></td>
      <td class="amount" data-label="مبلغ"><?= e(amount_fa((int)$r['amount'])) ?></td>
      <td data-label="درگاه"><?= e(Payment::GATEWAYS[$r['gateway']] ?? $r['gateway']) ?><?= (int)$r['sandbox'] ? ' <span class="chip">آزمایشی</span>' : '' ?></td>
      <td class="num" data-label="زمان"><?= e(jdate_fa(substr($r['created_at'], 0, 10))) ?> <?= e(time_fa(substr($r['created_at'], 11, 8))) ?></td>
      <td class="num" data-label="پیگیری" dir="ltr"><?= $r['ref_id'] ? efa($r['ref_id']) : '—' ?><?= $r['card_pan'] ? '<span class="cell-sub">' . e(fa($r['card_pan'])) . '</span>' : '' ?></td>
      <td data-label="وضعیت"><span class="badge badge-dot badge-<?= e($tones[$r['status']] ?? 'unpaid') ?>"><?= e(Payment::STATUSES[$r['status']] ?? $r['status']) ?></span><?= $r['error'] ? '<span class="cell-sub" title="' . e($r['error']) . '">' . e(mb_substr($r['error'], 0, 60)) . '</span>' : '' ?></td>
      <td class="pin">
        <?php if ($r['payment_id']): ?><a class="btn btn-sm btn-ghost" href="<?= e(url('finance/receipt', ['id' => $r['payment_id']])) ?>"><?= icon('receipt') ?><span>رسید</span></a>
        <?php elseif ($r['authority'] && $r['status'] !== 'paid'): ?>
        <form method="post" action="<?= e(url('pay/recheck')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit" class="btn btn-sm"><?= icon('refresh') ?><span>بررسی دوباره</span></button></form>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php if ($pages > 1): ?>
  <nav class="pager" aria-label="صفحه‌ها">
    <?php for ($i = 1; $i <= $pages; $i++): ?><a class="pager-link" href="<?= e(url('pay/transactions', array_filter(['status' => $status, 'page' => $i]))) ?>"<?= $i === $page ? ' aria-current="page"' : '' ?>><?= efa($i) ?></a><?php endfor; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>
</section>
<p class="hint">درگاه‌های ایرانی اعلان سمت سرور (وب‌هوک) ندارند؛ پرداخت با بازگشت خریدار تأیید می‌شود. اگر خریدار پس از پرداخت صفحه را بست، «بررسی دوباره» وضعیت را از درگاه می‌پرسد و در صورت موفق بودن، پرداخت را ثبت می‌کند.</p>
