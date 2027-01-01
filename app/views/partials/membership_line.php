<?php
/** One membership as a list row body. @var array $m (with state, remaining, expiring) */
$stateLabel = ['active' => 'فعال', 'upcoming' => 'از ' . jdate_fa($m['start_date']), 'expired' => 'منقضی', 'used_up' => 'جلسه‌ها تمام شد', 'cancelled' => 'لغو شده'][$m['state']] ?? '';
$tone = $m['state'] === 'active' ? ($m['expiring'] ? 'warn' : 'active') : ($m['state'] === 'upcoming' ? 'off' : 'void');
$pct = null;
if ($m['kind'] === 'sessions' && (int)$m['sessions_total'] > 0) {
    $pct = (int)$m['remaining'] * 100 / (int)$m['sessions_total'];
} else {
    $span = max(1, (strtotime($m['end_date']) - strtotime($m['start_date'])) / 86400 + 1);
    $pct = max(0, min(100, (strtotime($m['end_date']) - strtotime(today_sql())) / 86400 * 100 / $span));
}
?>
<span class="grow membership">
  <strong><?= e($m['title']) ?></strong>
  <small class="muted block num"><?= e(jdate_fa($m['start_date'])) ?> تا <?= e(jdate_fa($m['end_date'])) ?>
    <?php if ($m['kind'] === 'sessions'): ?> · <?= efa((int)$m['remaining']) ?> از <?= efa((int)$m['sessions_total']) ?> جلسه مانده<?php elseif ($m['state'] === 'active'): ?> · <?= efa(Membership::daysLeft($m)) ?> روز مانده<?php endif; ?></small>
  <?php if (in_array($m['state'], ['active', 'upcoming'], true)): ?><?= pbar((float)$pct, $m['expiring'] ? 'warn' : 'ok', $m['kind'] === 'sessions' ? 'جلسه‌های مانده' : 'روزهای مانده') ?><?php endif; ?>
</span>
<span class="badge badge-<?= e($tone) ?>"><?= e($stateLabel) ?></span>
