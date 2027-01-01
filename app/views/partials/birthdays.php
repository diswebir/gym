<?php /** Upcoming birthdays (next 7 days). @var array $birthdays */ ?>
<section class="panel" aria-labelledby="bday-h">
  <header class="panel-head"><h2 id="bday-h"><?= icon('cake') ?>تولدهای هفته <span class="panel-sub">ورزشکاران فعال، بر اساس تاریخ شمسی</span></h2></header>
  <?php if (!$birthdays): ?>
    <div class="empty-inline"><?= icon('cake') ?><span>در هفت روز آینده تولدی نیست.</span></div>
  <?php else: ?>
  <ul class="list">
    <?php foreach ($birthdays as $b): ?>
    <li class="list-row<?= $b['days'] === 0 ? ' is-today' : '' ?>">
      <span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($b['first_name'])) ?></span>
      <span class="grow"><a href="<?= e(url('athletes/show', ['id' => $b['id']])) ?>"><?= e($b['first_name'] . ' ' . $b['last_name']) ?></a>
        <small class="muted block num"><?= efa($b['age']) ?> ساله می‌شود</small></span>
      <span class="bday-when num"><?= $b['days'] === 0 ? 'امروز' : ($b['days'] === 1 ? 'فردا' : e(t('day.' . Jdate::weekdayIndex($b['on'])) . ' ' . fa((string)Jdate::parts($b['on'])[2]) . ' ' . Jdate::MONTHS[Jdate::parts($b['on'])[1]])) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
