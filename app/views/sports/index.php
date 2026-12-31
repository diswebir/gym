<?php
/** فهرست رشته‌های ورزشی */
$editId = int_param('edit', 0);
$editRow = null;
if ($editId > 0) {
    $editRow = null;
    foreach ($sports as $s) {
        if ((int) $s['id'] === $editId) {
            $editRow = $s;
        }
    }
    if (!$editRow) {
        $editRow = db_one('SELECT * FROM sports WHERE id = ?', array($editId));
    }
}
?>

<div class="page-head">
    <div>
        <h2>رشته‌های ورزشی</h2>
        <div class="sub">رشته‌هایی که در باشگاه آموزش داده می‌شوند</div>
    </div>
</div>

<div class="grid" style="grid-template-columns: 380px 1fr; align-items:start">
    <div class="card no-print">
        <div class="card-head">
            <h3><?php echo $editRow ? '✏️ ویرایش رشته' : '➕ ثبت رشته جدید'; ?></h3>
            <?php if ($editRow): ?><a class="small" href="<?php echo e(url('sports')); ?>">لغو ویرایش</a><?php endif; ?>
        </div>
        <div class="card-body">
            <?php if (!is_admin()): ?>
                <p class="muted mb-0">فقط مدیر باشگاه می‌تواند رشته‌های ورزشی را مدیریت کند.</p>
            <?php else: ?>
            <form method="post" action="<?php echo e(url('sports_save')); ?>">
                <?php echo csrf_field(); ?>
                <?php if ($editRow): ?><input type="hidden" name="id" value="<?php echo (int) $editRow['id']; ?>"><?php endif; ?>
                <div class="form-row">
                    <label>نام رشته <span class="req">*</span></label>
                    <input type="text" name="name" value="<?php echo e($editRow ? $editRow['name'] : ''); ?>" required maxlength="100" placeholder="مثلاً بدنسازی">
                </div>
                <div class="form-row">
                    <label>توضیحات</label>
                    <textarea name="description" placeholder="توضیح کوتاه درباره این رشته"><?php echo e($editRow ? $editRow['description'] : ''); ?></textarea>
                </div>
                <div class="form-row">
                    <label>وضعیت</label>
                    <select name="is_active">
                        <option value="1" <?php echo (!$editRow || (int) $editRow['is_active'] === 1) ? 'selected' : ''; ?>>فعال</option>
                        <option value="0" <?php echo ($editRow && (int) $editRow['is_active'] === 0) ? 'selected' : ''; ?>>غیرفعال</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-block"><?php echo $editRow ? 'ذخیره تغییرات' : 'ثبت رشته'; ?></button>
            </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>فهرست رشته‌ها (<?php echo fmt_int($pg['total']); ?>)</h3>
            <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar">
                <input type="hidden" name="r" value="sports">
                <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="جستجو...">
                <select name="status">
                    <option value="">همه وضعیت‌ها</option>
                    <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>فعال</option>
                    <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>غیرفعال</option>
                </select>
                <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            </form>
        </div>
        <div class="card-body p0">
            <?php if (!$sports): ?>
                <div class="empty-state">
                    <div class="big">🥇</div>
                    <h4>هنوز رشته‌ای ثبت نشده است</h4>
                    <p class="muted">از فرم سمت راست، اولین رشته ورزشی باشگاه را ثبت کنید.</p>
                </div>
            <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                    <tr>
                        <th>نام رشته</th>
                        <th>توضیحات</th>
                        <th>ورزشکاران</th>
                        <th>کلاس‌ها</th>
                        <th>وضعیت</th>
                        <th>عملیات</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($sports as $s): ?>
                        <tr>
                            <td class="bold"><?php echo e($s['name']); ?></td>
                            <td class="muted small"><?php echo e(limit_str($s['description'], 80)); ?></td>
                            <td><?php echo fmt_int($s['athletes_count']); ?></td>
                            <td><?php echo fmt_int($s['classes_count']); ?></td>
                            <td>
                                <span class="badge <?php echo (int) $s['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                                    <?php echo (int) $s['is_active'] === 1 ? 'فعال' : 'غیرفعال'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions-cell">
                                    <?php if (is_admin()): ?>
                                    <a class="btn btn-outline btn-sm" href="<?php echo e(url('sports', array('edit' => $s['id']))); ?>">ویرایش</a>
                                    <form method="post" action="<?php echo e(url('sports_toggle')); ?>" style="display:inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
                                        <button class="btn btn-outline btn-sm" type="submit"><?php echo (int) $s['is_active'] === 1 ? 'غیرفعال' : 'فعال'; ?></button>
                                    </form>
                                    <form method="post" action="<?php echo e(url('sports_delete')); ?>" style="display:inline" onsubmit="return confirm('این رشته حذف شود؟')">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">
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
@media (max-width: 900px) {
    .grid { grid-template-columns: 1fr !important; }
}
</style>
