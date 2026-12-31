<section class="empty-state error-state">
  <p class="error-code"><?= efa($code) ?></p>
  <h2><?= e($title) ?></h2>
  <?php if ($message !== ''): ?><p class="muted"><?= e($message) ?></p><?php endif; ?>
  <a class="btn" href="<?= e(url('')) ?>">بازگشت به صفحه اصلی</a>
</section>
