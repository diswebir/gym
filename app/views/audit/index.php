<?php
$q = array_filter($f);
$kindOf = static function (string $action): string {
    if (strpos($action, 'void') !== false || strpos($action, 'delete') !== false || strpos($action, 'cancel') !== false || strpos($action, 'restore') !== false || strpos($action, 'locked') !== false) { return 'void'; }
    if (strpos($action, 'payment') === 0) { return 'payment'; }
    if (strpos($action, 'enrollment') === 0) { return 'enroll'; }
    return 'other';
};
?>
<form method="get" action="<?= e(url('')) ?>" class="panel audit-filters" aria-label="فیلتر گزارش">
  <input type="hidden" name="r" value="audit">
  <div class="field"><label for="a-user">کاربر</label><select id="a-user" name="user"><option value="">همه</option><?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"<?= selected($u['id'], $f['user']) ?>><?= e($u['full_name']) ?> (<?= e(t('role.' . $u['role'])) ?>)</option><?php endforeach; ?></select></div>
  <div class="field"><label for="a-ent">بخش</label><select id="a-ent" name="entity"><option value="">همه بخش‌ها</option><?php foreach (AuditController::ENTITIES as $k => $l): ?><option value="<?= e($k) ?>"<?= selected($k, $f['entity']) ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="a-act">عملیات</label><select id="a-act" name="action" dir="ltr"><option value="">همه</option><?php foreach ($actions as $a): ?><option value="<?= e($a) ?>"<?= selected($a, $f['action']) ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
  <div class="field"><label for="a-from">از تاریخ</label><?= jdate_input('from', $f['from'], [], false, 'a-from') ?></div>
  <div class="field"><label for="a-to">تا تاریخ</label><?= jdate_input('to', $f['to'], [], false, 'a-to') ?></div>
  <div class="field"><label for="a-q">متن</label><input id="a-q" name="q" type="search" value="<?= e($f['q']) ?>" placeholder="نام، شماره رسید…"></div>
  <div class="audit-actions">
    <button type="submit" class="btn btn-primary">اعمال فیلتر</button>
    <?php if ($q): ?><a class="btn btn-ghost" href="<?= e(url('audit')) ?>">پاک کردن</a><?php endif; ?>
    <a class="btn btn-ghost" href="<?= e(url('audit/csv', $q)) ?>" download><?= icon('download') ?><span>CSV</span></a>
  </div>
</form>
<p class="muted num result-count"><?= efa(number_format($total, 0, '.', '٬')) ?> رویداد</p>
<?php if (!$rows): ?>
  <div class="empty-state"><span class="empty-icon"><?= icon('audit') ?></span><h2>رویدادی با این فیلترها نیست</h2></div>
<?php else: ?>
<div class="table-wrap">
<table class="table responsive audit-table">
  <thead><tr><th scope="col">زمان</th><th scope="col">کاربر</th><th scope="col">بخش</th><th scope="col">شرح</th><th scope="col">IP</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): $ent = strtok($r['action'], '.'); $k = $kindOf($r['action']); ?>
  <tr>
    <td class="num" data-label="زمان"><span><?= e(jdate_fa($r['created_at'])) ?> <strong><?= e(fa(substr($r['created_at'], 11, 5))) ?></strong><span class="cell-sub"><?= e(ago_fa($r['created_at'])) ?></span></span></td>
    <td data-label="کاربر"><?= $r['full_name'] ? e($r['full_name']) : '<span class="muted">' . (strpos($r['action'], 'portal.') === 0 ? 'ورزشکار' : 'سیستم') . '</span>' ?></td>
    <td class="pin" data-label="بخش"><span class="badge audit-<?= e($k) ?>" title="<?= e($r['action']) ?>"><?= e(AuditController::ENTITIES[$ent] ?? $ent) ?></span></td>
    <td class="primary"><?php if ($r['route'] && $r['ref_id']): ?><a href="<?= e(url($r['route'], ['id' => $r['ref_id']])) ?>"><?= e($r['summary']) ?></a><?php else: ?><?= e($r['summary']) ?><?php endif; ?></td>
    <td class="num" data-label="IP" dir="ltr"><?= e($r['ip'] ?? '—') ?></td>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= partial('pager', ['page' => $page, 'pages' => $pages, 'route' => 'audit', 'params' => $q]) ?>
<?php endif; ?>
