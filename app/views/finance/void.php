<section class="panel form-narrow page-form" aria-labelledby="void-h">
  <h2 id="void-h" class="section-title"><?= e($row['label']) ?> — <?= e($row['first_name'] . ' ' . $row['last_name']) ?> <span class="chip num"><?= e(money((int)$row['amount'])) ?></span></h2>
  <?php if (!(int)$row['is_open']): ?>
    <p class="flash flash-info">این مورد قبلاً باطل شده است.</p>
  <?php else: ?>
    <p class="hint"><?= $type === 'charge' ? 'با ابطال، پرداخت‌هایی که به این صورتحساب تخصیص یافته بودند به بدهی‌های دیگر یا اعتبار ورزشکار منتقل می‌شوند.' : 'با ابطال، مبلغ این رسید از حساب ورزشکار کسر می‌شود و رسید با مهر «باطل شده» باقی می‌ماند.' ?></p>
    <?= partial('void_reason_form', ['action' => url($type === 'charge' ? 'finance/charge-void' : 'finance/payment-void', ['id' => $row['id']]), 'errors' => $errors,
        'cancelUrl' => url('athletes/show', ['id' => $row['athlete_id'], 'tab' => 'finance'])]) ?>
  <?php endif; ?>
</section>
