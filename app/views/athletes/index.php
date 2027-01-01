<div class="toolbar">
  <form method="get" action="<?= e(url('')) ?>" class="filters" role="search">
    <input type="hidden" name="r" value="athletes">
    <div class="search-box">
      <?= icon('search') ?>
      <label class="sr-only" for="q">جستجو</label>
      <input id="q" name="q" type="search" placeholder="نام، موبایل یا کد ملی" value="<?= e($q) ?>">
    </div>
    <label class="sr-only" for="f-status">وضعیت</label>
    <select id="f-status" name="status" data-autosubmit>
      <option value="active"<?= selected('active', $status) ?>>فعال</option>
      <option value="inactive"<?= selected('inactive', $status) ?>>غیرفعال</option>
      <option value="all"<?= selected('all', $status) ?>>همه</option>
      <option value="nomobile"<?= selected('nomobile', $status) ?>>بدون موبایل</option>
      <?php if ($admin): ?><option value="debtors"<?= selected('debtors', $status) ?>>بدهکاران</option><?php endif; ?>
    </select>
    <label class="sr-only" for="f-sport">رشته</label>
    <select id="f-sport" name="sport" data-autosubmit>
      <option value="">همه رشته‌ها</option>
      <?php foreach ($sports as $s): ?><option value="<?= (int)$s['id'] ?>"<?= selected($s['id'], $sportId) ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-sm" type="submit"><?= e(t('common.search')) ?></button>
  </form>
  <?php if ($admin): ?><a class="btn btn-primary" href="<?= e(url('athletes/form')) ?>"><?= icon('plus') ?><span>ورزشکار جدید</span></a><?php endif; ?>
</div>

<p class="muted small result-count"><?= efa($total) ?> ورزشکار</p>

<?php if (!$athletes): ?>
<div class="empty-state"><span class="empty-icon"><?= icon($q !== '' ? 'search' : 'athletes') ?></span>
  <h2><?= $q !== '' ? 'نتیجه‌ای برای «' . e($q) . '» پیدا نشد' : ($status === 'debtors' ? 'بدهکاری وجود ندارد' : 'ورزشکاری پیدا نشد') ?></h2>
  <p><?= $q !== '' ? 'نام، شماره موبایل یا کد ملی را بررسی کنید؛ اعداد فارسی و انگلیسی هر دو پذیرفته می‌شوند.' : ($admin ? 'ورزشکاران را ثبت کنید تا بتوانید آن‌ها را در کلاس‌ها ثبت‌نام کنید.' : 'هنوز ورزشکاری در کلاس‌های شما ثبت‌نام نکرده است.') ?></p>
  <?php if ($admin && $q === '' && $status !== 'debtors'): ?><a class="btn btn-primary" href="<?= e(url('athletes/form')) ?>"><?= icon('plus') ?><span>ثبت اولین ورزشکار</span></a><?php endif; ?></div>
<?php else: ?>
<div class="table-wrap">
<table class="table responsive">
  <caption class="sr-only">فهرست ورزشکاران</caption>
  <thead><tr><th scope="col">نام</th><th scope="col">رشته‌ها</th><th scope="col" class="num">کلاس فعال</th><th scope="col">موبایل</th><th scope="col" class="num">سن</th><?php if ($admin): ?><th scope="col" class="amount">مانده حساب</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($athletes as $a): $age = age_from($a['birth_date']); ?>
  <tr<?= (int)$a['is_active'] ? '' : ' class="is-muted"' ?>>
    <td class="primary">
      <a class="cell-person" href="<?= e(url('athletes/show', ['id' => $a['id']])) ?>">
        <?php if ($a['photo']): ?><img class="avatar avatar-sm" src="<?= e(url('athletes/photo', ['id' => $a['id']])) ?>" alt="" loading="lazy" width="32" height="32"><?php else: ?><span class="avatar avatar-sm" aria-hidden="true"><?= e(initials($a['first_name'])) ?></span><?php endif; ?>
        <strong><?= e($a['first_name'] . ' ' . $a['last_name']) ?></strong>
      </a>
      <?php if (!(int)$a['is_active']): ?><span class="badge badge-off"><?= e(t('status.inactive')) ?></span><?php endif; ?>
    </td>
    <td data-label="رشته‌ها"><?= $a['sports'] ? e($a['sports']) : '<span class="muted">—</span>' ?></td>
    <td class="num" data-label="کلاس فعال"><?= efa($a['classes']) ?></td>
    <td class="num" data-label="موبایل"><?= $a['mobile'] ? '<span dir="ltr">' . efa($a['mobile']) . '</span>' : '<span class="badge badge-warn">بدون موبایل</span>' ?></td>
    <td class="num" data-label="سن"><?= $age !== null ? efa($age) : '—' ?></td>
    <?php if ($admin): $b = $balances[(int)$a['id']] ?? 0; ?>
    <td class="amount<?= $b > 0 ? ' text-danger' : '' ?>" data-label="مانده"><?= $b > 0 ? e(amount_fa($b)) : ($b < 0 ? '<span class="text-ok">+' . e(amount_fa(-$b)) . '</span>' : '<span class="muted">تسویه</span>') ?></td>
    <?php endif; ?>
  </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="صفحه‌بندی">
  <?php for ($p = 1; $p <= $pages; $p++): ?>
  <a class="pager-link<?= $p === $page ? ' is-active' : '' ?>"<?= $p === $page ? ' aria-current="page"' : '' ?> href="<?= e(url('athletes', ['q' => $q, 'status' => $status, 'sport' => $sportId ?: null, 'page' => $p])) ?>"><?= efa($p) ?></a>
  <?php endfor; ?>
</nav>
<?php endif; ?>
<?php endif; ?>
