<?php $crumbs = [['شهریه و پرداخت', url('finance')]]; ?>
<div class="toolbar">
  <form method="get" action="<?= e(url('')) ?>" class="filters" aria-label="فیلتر دریافتی‌ها">
    <input type="hidden" name="r" value="finance/payments">
    <label class="sr-only" for="pf-from">از تاریخ</label><?= jdate_input('from', $fromJ, [], false, 'pf-from') ?>
    <span class="muted small">تا</span>
    <label class="sr-only" for="pf-to">تا تاریخ</label><?= jdate_input('to', $toJ, [], false, 'pf-to') ?>
    <label class="sr-only" for="pf-m">روش</label>
    <select id="pf-m" name="method">
      <option value="">همه روش‌ها</option>
      <?php foreach (Ledger::METHODS as $m): ?><option value="<?= e($m) ?>"<?= selected($m, $method) ?>><?= e(t('pay.' . $m)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit">اعمال</button>
  </form>
  <a class="btn" href="<?= e(url('reports/csv', ['type' => 'payments', 'from' => $fromJ, 'to' => $toJ])) ?>" download><?= icon('download') ?><span>خروجی اکسل (CSV)</span></a>
</div>

<section class="stat-grid" aria-label="جمع دریافتی‌ها">
  <div class="stat stat-ok"><span class="stat-num"><?= e(amount_fa($total)) ?></span><span class="stat-label">جمع دریافتی معتبر (<?= e(currency_label()) ?>)</span></div>
  <?php foreach (Ledger::METHODS as $m): if (empty($byMethod[$m])) { continue; } ?>
  <div class="stat"><span class="stat-num"><?= e(amount_fa($byMethod[$m])) ?></span><span class="stat-label"><?= e(t('pay.' . $m)) ?></span></div>
  <?php endforeach; ?>
</section>

<?php if (!$rows): ?>
<div class="empty-state"><span class="empty-icon"><?= icon('receipt') ?></span><h2>در این بازه پرداختی ثبت نشده است</h2><p>بازه تاریخ را تغییر دهید یا از پرونده مالی ورزشکار پرداخت ثبت کنید.</p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table responsive">
  <caption class="sr-only">فهرست دریافتی‌ها</caption>
  <thead><tr><th scope="col">رسید</th><th scope="col">ورزشکار</th><th scope="col">تاریخ</th><th scope="col">روش</th><th scope="col">پیگیری</th><th scope="col" class="amount">مبلغ</th><th scope="col">ثبت‌کننده</th><th scope="col"><span class="sr-only">عملیات</span></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $p): ?>
  <tr<?= $p['status'] === 'ok' ? '' : ' class="is-void"' ?>>
    <td class="num" data-label="رسید"><?= efa($p['id']) ?><?= $p['status'] === 'ok' ? '' : ' <span class="badge badge-void">باطل</span>' ?></td>
    <td class="primary"><a href="<?= e(url('athletes/show', ['id' => $p['athlete_id'], 'tab' => 'finance'])) ?>"><?= e($p['first_name'] . ' ' . $p['last_name']) ?></a></td>
    <td class="num" data-label="تاریخ"><?= e(jdate_fa($p['paid_on'])) ?></td>
    <td data-label="روش"><?= e(t('pay.' . $p['method'])) ?></td>
    <td class="num" data-label="پیگیری" dir="ltr"><?= $p['reference'] ? efa($p['reference']) : '—' ?></td>
    <td class="amount" data-label="مبلغ"><?= e(amount_fa((int)$p['amount'])) ?></td>
    <td data-label="ثبت"><?= e($p['recorder'] ?? '—') ?></td>
    <td class="actions"><a class="btn btn-sm btn-ghost" href="<?= e(url('finance/receipt', ['id' => $p['id']])) ?>"><?= icon('print') ?><span>رسید</span></a></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr><td colspan="5">جمع (<?= efa(count($rows)) ?> ردیف)</td><td class="amount"><?= e(amount_fa($total)) ?></td><td colspan="2"></td></tr></tfoot>
</table>
</div>
<?php endif; ?>
