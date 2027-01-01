<?php /** @var int $page @var int $pages @var string $route @var array $params */
if ($pages <= 1) { return; }
$from = max(1, $page - 4); $to = min($pages, $from + 8); ?>
<nav class="pager" aria-label="صفحه‌بندی">
  <?php if ($from > 1): ?><a class="pager-link" href="<?= e(url($route, $params + ['page' => 1])) ?>"><?= efa(1) ?></a><span class="muted">…</span><?php endif; ?>
  <?php for ($p = $from; $p <= $to; $p++): ?>
  <a class="pager-link<?= $p === $page ? ' is-active' : '' ?>"<?= $p === $page ? ' aria-current="page"' : '' ?> href="<?= e(url($route, $params + ['page' => $p])) ?>"><?= efa($p) ?></a>
  <?php endfor; ?>
  <?php if ($to < $pages): ?><span class="muted">…</span><a class="pager-link" href="<?= e(url($route, $params + ['page' => $pages])) ?>"><?= efa($pages) ?></a><?php endif; ?>
</nav>
