<?php
/** مدیریت پرداخت‌ها */
$methods = array('cash' => 'نقدی', 'card' => 'کارت‌خوان', 'online' => 'پرداخت آنلاین', 'transfer' => 'کارت به کارت', 'cheque' => 'چک');
?>
<div class="page-head">
    <div>
        <h2>پرداخت‌ها</h2>
        <div class="sub">ثبت و پیگیری شهریه و پرداخت‌های ورزشکاران</div>
    </div>
    <div class="actions no-print">
        <a class="btn btn-outline" href="<?php echo e(url('reports', array('tab' => 'financial'))); ?>">📊 گزارش مالی</a>
    </div>
</div>

<div class="card no-print">
    <div class="card-head">
        <h3>➕ ثبت پرداخت جدید</h3>
    </div>
    <div class="card-body">
        <?php if (!$athletes): ?>
            <p class="muted mb-0">هنوز ورزشکاری ثبت نشده است. ابتدا از بخش <a href="<?php echo e(url('athletes')); ?>">ورزشکاران</a> ورزشکار اضافه کنید.</p>
        <?php else: ?>
        <form method="post" action="<?php echo e(url('payment_save')); ?>">
            <?php echo csrf_field(); ?>
            <div class="form-grid-3">
                <div class="form-row">
                    <label>ورزشکار <span class="req">*</span></label>
                    <select name="athlete_id" required>
                        <option value="">— انتخاب ورزشکار —</option>
                        <?php foreach ($athletes as $a): ?>
                            <option value="<?php echo (int) $a['id']; ?>" <?php echo $athleteId === (int) $a['id'] ? 'selected' : ''; ?>>
                                <?php echo e(full_name($a['first_name'], $a['last_name'])); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>مبلغ (<?php echo e(setting('currency', 'تومان')); ?>) <span class="req">*</span></label>
                    <input type="number" name="amount" min="1" step="1000" required placeholder="مثلاً 1500000">
                </div>
                <div class="form-row">
                    <label>تاریخ پرداخت (شمسی)</label>
                    <input type="text" name="paid_at" value="<?php echo e(fa_date_input(today_iso())); ?>" dir="ltr" inputmode="numeric">
                </div>
            </div>
            <div class="form-grid-3">
                <div class="form-row">
                    <label>بابت کلاس (اختیاری)</label>
                    <select name="class_id">
                        <option value="0">— بابت کلاس خاصی نیست —</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo e($c['title']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>روش پرداخت</label>
                    <select name="method">
                        <?php foreach ($methods as $k => $label): ?>
                            <option value="<?php echo $k; ?>"><?php echo e($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-row">
                    <label>توضیحات (اختیاری)</label>
                    <input type="text" name="notes" maxlength="255" placeholder="مثلاً شهریه دوره پاییز">
                </div>
            </div>
            <div class="d-flex justify-between align-center">
                <span class="muted small">جمع پرداخت‌های فیلترشده: <b><?php echo fmt_money($totalAmount); ?></b></span>
                <button class="btn btn-primary" type="submit">ثبت پرداخت</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>فهرست پرداخت‌ها (<?php echo fmt_int($pg['total']); ?>) — مجموع: <?php echo fmt_money($totalAmount); ?></h3>
        <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
            <input type="hidden" name="r" value="payments">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="نام ورزشکار یا توضیحات...">
            <input type="text" name="from" value="<?php echo e($from); ?>" placeholder="از تاریخ 1404/01/01" dir="ltr" style="width:130px">
            <input type="text" name="to" value="<?php echo e($to); ?>" placeholder="تا تاریخ" dir="ltr" style="width:110px">
            <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            <?php if ($search !== '' || $from !== '' || $to !== '' || $athleteId > 0): ?>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(url('payments')); ?>">حذف فیلترها</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p0">
        <?php if (!$payments): ?>
            <div class="empty-state">
                <div class="big">💳</div>
                <h4>پرداختی ثبت نشده است</h4>
                <p class="muted">اولین پرداخت را از فرم بالا ثبت کنید.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>تاریخ</th>
                    <th>ورزشکار</th>
                    <th>مبلغ</th>
                    <th>بابت کلاس</th>
                    <th>روش</th>
                    <th>توضیحات</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($payments as $p): ?>
                    <tr>
                        <td class="nowrap"><?php echo fmt_date($p['paid_at']); ?></td>
                        <td><a class="bold" href="<?php echo e(url('athlete_view', array('id' => $p['athlete_id']))); ?>"><?php echo e(full_name($p['first_name'], $p['last_name'])); ?></a></td>
                        <td class="bold nowrap"><?php echo fmt_money($p['amount']); ?></td>
                        <td><?php echo e($p['class_title'] ?: '—'); ?></td>
                        <td class="small"><?php echo e(payment_method_label($p['method'])); ?></td>
                        <td class="small muted"><?php echo e($p['notes'] ?: '—'); ?></td>
                        <td>
                            <form method="post" action="<?php echo e(url('payment_delete')); ?>" style="display:inline" onsubmit="return confirm('این پرداخت حذف شود؟')">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">
                                <button class="btn btn-danger btn-sm" type="submit">حذف</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php include APP_ROOT . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</div>
