<?php
/** فهرست مربیان */
?>
<div class="page-head">
    <div>
        <h2>مربیان</h2>
        <div class="sub">مربیان و اساتید باشگاه</div>
    </div>
</div>

<div class="grid" style="grid-template-columns: 400px 1fr; align-items:start">
    <div class="card no-print">
        <div class="card-head">
            <h3><?php echo $editRow ? '✏️ ویرایش مربی' : '➕ ثبت مربی جدید'; ?></h3>
            <?php if ($editRow): ?><a class="small" href="<?php echo e(url('coaches')); ?>">لغو ویرایش</a><?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (!is_admin()): ?>
                <p class="muted mb-0">فقط مدیر باشگاه می‌تواند مربیان را مدیریت کند.</p>
            <?php else: ?>
            <form method="post" action="<?php echo e(url('coaches_save')); ?>">
                <?php echo csrf_field(); ?>
                <?php if ($editRow): ?><input type="hidden" name="id" value="<?php echo (int) $editRow['id']; ?>"><?php endif; ?>

                <div class="form-grid" style="grid-template-columns:1fr 1fr">
                    <div class="form-row">
                        <label>نام <span class="req">*</span></label>
                        <input type="text" name="first_name" value="<?php echo e($editRow ? $editRow['first_name'] : ''); ?>" required maxlength="80">
                    </div>
                    <div class="form-row">
                        <label>نام خانوادگی <span class="req">*</span></label>
                        <input type="text" name="last_name" value="<?php echo e($editRow ? $editRow['last_name'] : ''); ?>" required maxlength="80">
                    </div>
                </div>

                <div class="form-row">
                    <label>تخصص / رشته تدریس</label>
                    <input type="text" name="specialty" value="<?php echo e($editRow ? $editRow['specialty'] : ''); ?>" placeholder="مثلاً بدنسازی و آمادگی جسمانی">
                </div>

                <div class="form-grid" style="grid-template-columns:1fr 1fr">
                    <div class="form-row">
                        <label>تلفن</label>
                        <input type="tel" name="phone" value="<?php echo e($editRow ? $editRow['phone'] : ''); ?>" dir="ltr">
                    </div>
                    <div class="form-row">
                        <label>ایمیل</label>
                        <input type="email" name="email" value="<?php echo e($editRow ? $editRow['email'] : ''); ?>" dir="ltr">
                    </div>
                </div>

                <div class="form-row">
                    <label>سابقه و توضیحات</label>
                    <textarea name="bio" placeholder="سابقه، مدارک و ..."><?php echo e($editRow ? $editRow['bio'] : ''); ?></textarea>
                </div>

                <?php if ($users): ?>
                <div class="form-row">
                    <label>حساب کاربری متصل (اختیاری)</label>
                    <select name="user_id">
                        <option value="0">— بدون حساب کاربری —</option>
                        <?php foreach ($users as $usr): ?>
                            <option value="<?php echo (int) $usr['id']; ?>" <?php echo ($editRow && (int) $editRow['user_id'] === (int) $usr['id']) ? 'selected' : ''; ?>>
                                <?php echo e($usr['full_name'] . ' (' . $usr['username'] . ' — ' . role_label($usr['role']) . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="field-hint">با اتصال حساب کاربری دارای نقش «مربی»، این مربی می‌تواند وارد سامانه شود و فقط کلاس‌های خود را مدیریت کند.</div>
                </div>
                <?php endif; ?>

                <div class="form-row">
                    <label>وضعیت</label>
                    <select name="is_active">
                        <option value="1" <?php echo (!$editRow || (int) $editRow['is_active'] === 1) ? 'selected' : ''; ?>>فعال</option>
                        <option value="0" <?php echo ($editRow && (int) $editRow['is_active'] === 0) ? 'selected' : ''; ?>>غیرفعال</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary btn-block"><?php echo $editRow ? 'ذخیره تغییرات' : 'ثبت مربی'; ?></button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>فهرست مربیان (<?php echo fmt_int($pg['total']); ?>)</h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar">
                <input type="hidden" name="r" value="coaches">
                <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="جستجو نام، تلفن، تخصص...">
                <button class="btn btn-outline btn-sm" type="submit">جستجو</button>
            </form>
        </div>
        <div class="card-body p0">
            <?php if (!$coaches): ?>
                <div class="empty-state">
                    <div class="big">👨‍🏫</div>
                    <h4>هنوز مربی‌ای ثبت نشده است</h4>
                    <p class="muted">از فرم سمت راست، مربیان باشگاه را ثبت کنید.</p>
                </div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>مربی</th>
                        <th>تخصص</th>
                        <th>تلفن</th>
                        <th>کلاس‌ها</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($coaches as $c): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-center gap-8">
                                    <div class="avatar"><?php echo e(initials($c['first_name'], $c['last_name'])); ?></div>
                                    <div class="bold"><?php echo e(full_name($c['first_name'], $c['last_name'])); ?></div>
                                </div>
                            </td>
                            <td class="small muted"><?php echo e($c['specialty'] ?: '—'); ?></td>
                            <td class="num nowrap"><?php echo e($c['phone'] ? fa_num($c['phone']) : '—'); ?></td>
                            <td><?php echo fmt_int($c['classes_count']); ?></td>
                            <td>
                                <span class="badge <?php echo (int) $c['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                                    <?php echo (int) $c['is_active'] === 1 ? 'فعال' : 'غیرفعال'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <?php if (is_admin()): ?>
                                    <a class="btn btn-outline btn-sm" href="<?php echo e(url('coaches', array('edit' => $c['id']))); ?>">ویرایش</a>
                                    <form method="post" action="<?php echo e(url('coaches_toggle')); ?>" style="display:inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                                        <button class="btn btn-outline btn-sm" type="submit"><?php echo (int) $c['is_active'] === 1 ? 'غیرفعال' : 'فعال'; ?></button>
                                    </form>
                                    <form method="post" action="<?php echo e(url('coaches_delete')); ?>" style="display:inline" onsubmit="return confirm('این مربی حذف شود؟')">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $c['id']; ?>">
                                        <button class="btn btn-danger btn-sm" type="submit">حذف</button>
                                    </form>
                                    <?php else: ?>
                                        <span class="muted small">فقط مشاهده</span>
                                    <?php endif; ?>
                                </div>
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
</div>
<style>
@media (max-width: 900px) { .grid { grid-template-columns: 1fr !important; } }
</style>
