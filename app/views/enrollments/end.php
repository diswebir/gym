<section class="panel form-narrow page-form" aria-labelledby="end-h">
  <h2 id="end-h" class="section-title"><?= e($e['first_name'] . ' ' . $e['last_name']) ?> — <?= e($e['class_title']) ?></h2>
  <?php if ($e['status'] !== 'active'): ?>
    <p class="flash flash-info">این ثبت‌نام فعال نیست (<?= e(t('enr.' . $e['status'])) ?>).</p>
  <?php else: ?>
  <?= partial('enrollment_end_form', ['action' => url('enrollments/end', ['id' => $e['id']]), 'back' => $back, 'voidable' => $voidable,
      'cancelUrl' => $back === 'athlete' ? url('athletes/show', ['id' => $e['athlete_id']]) : ($back === 'class' ? url('classes/show', ['id' => $e['class_id']]) : url('enrollments'))]) ?>
  <?php endif; ?>
</section>
