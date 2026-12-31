<?php
/** صفحه‌بندی — انتظار متغیر $pg و آرایه اختیاری $pgParams */
if (!isset($pg) || $pg['pages'] <= 1) {
    return;
}
$pgParams = isset($pgParams) && is_array($pgParams) ? $pgParams : array();
$route = isset($_GET['r']) ? $_GET['r'] : '';
// پارامترهای GET فعلی به جز r و page
foreach ($_GET as $k => $v) {
    if ($k === 'r' || $k === 'page' || !is_string($v) || $v === '') {
        continue;
    }
    $pgParams[$k] = $v;
}
$build = function ($pageNo) use ($route, $pgParams) {
    return url($route, array_merge($pgParams, array('page' => $pageNo)));
};
$start = max(1, $pg['page'] - 2);
$end = min($pg['pages'], $pg['page'] + 2);
?>
<div class="pagination no-print">
    <?php if ($pg['page'] > 1): ?>
        <a href="<?php echo e($build($pg['page'] - 1)); ?>">قبلی</a>
    <?php else: ?>
        <span class="disabled">قبلی</span>
    <?php endif; ?>

    <?php if ($start > 1): ?>
        <a href="<?php echo e($build(1)); ?>"><?php echo fa_num(1); ?></a>
        <?php if ($start > 2): ?><span class="disabled">…</span><?php endif; ?>
    <?php endif; ?>

    <?php for ($i = $start; $i <= $end; $i++): ?>
        <?php if ($i === (int) $pg['page']): ?>
            <span class="current"><?php echo fa_num($i); ?></span>
        <?php else: ?>
            <a href="<?php echo e($build($i)); ?>"><?php echo fa_num($i); ?></a>
        <?php endif; ?>
    <?php endfor; ?>

    <?php if ($end < $pg['pages']): ?>
        <?php if ($end < $pg['pages'] - 1): ?><span class="disabled">…</span><?php endif; ?>
        <a href="<?php echo e($build($pg['pages'])); ?>"><?php echo fa_num($pg['pages']); ?></a>
    <?php endif; ?>

    <?php if ($pg['page'] < $pg['pages']): ?>
        <a href="<?php echo e($build($pg['page'] + 1)); ?>">بعدی</a>
    <?php else: ?>
        <span class="disabled">بعدی</span>
    <?php endif; ?>
</div>
