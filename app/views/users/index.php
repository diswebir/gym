<?php
/** فهرست کاربران سامانه */
?>
<div class="page-head">
    <div>
        <h2>کاربران سامانه</h2>
        <div class="sub">مدیریت حساب‌های کاربری و سطوح دسترسی</div>
    </div>
    <div class="actions">
        <a class="btn btn-primary" href="<?php echo e(url('user_form')); ?>">➕ ایجاد کاربر جدید</a>
    </div>
</div>

<div class="alert alert-info">
    <span class="alert-icon">ℹ</span>
    <div>
        <b>سطوح دسترسی:</b>
        <b>مدیر سامانه</b> دسترسی کامل به همه بخش‌ها دارد؛
        <b>مدیر باشگاه</b> می‌تواند ورزشکاران، کلاس‌ها، رشته‌ها، مربیان، حضور و غیاب، پیشرفت، پرداخت‌ها و گزارش‌ها را مدیریت کند؛
        <b>مربی</b> فقط کلاس‌های خود و ورزشکاران آن‌ها را می‌بیند و می‌تواند حضور و غیاب و پیشرفت ثبت کند.
    </div>
</div>

<div class="card">
    <div class="card-head"><h3>فهرست کاربران (<?php echo fmt_int(count($users)); ?>)</h3></div>
    <div class="card-body p0">
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>کاربر</th>
                    <th>نام کاربری</th>
                    <th>نقش</th>
                    <th>مربی مرتبط</th>
                    <th>آخرین ورود</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): $isSelf = ((int) $u['id'] === (int) current_user()['id']); ?>
                    <tr>
                        <td>
                            <div class="d-flex align-center gap-8">
                                <div class="avatar"><?php echo e(initials($u['full_name'])); ?></div>
                                <div>
                                    <div class="bold"><?php echo e($u['full_name']); ?><?php echo $isSelf ? ' <span class="muted small">(شما)</span>' : ''; ?></div>
                                    <div class="small muted num"><?php echo e($u['email'] ?: '—'); ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="num"><?php echo e($u['username']); ?></td>
                        <td>
                            <span class="badge <?php echo $u['role'] === 'admin' ? 'badge-purple' : ($u['role'] === 'manager' ? 'badge-info' : 'badge-success'); ?>">
                                <?php echo e(role_label($u['role'])); ?>
                            </span>
                        </td>
                        <td class="small"><?php echo e($u['coach_name_full'] ? trim($u['coach_name_full']) : '—'); ?></td>
                        <td class="small muted nowrap"><?php echo $u['last_login_at'] ? fmt_date($u['last_login_at'], true) : '—'; ?></td>
                        <td>
                            <span class="badge <?php echo (int) $u['is_active'] === 1 ? 'badge-success' : 'badge-muted'; ?>">
                                <?php echo (int) $u['is_active'] === 1 ? 'فعال' : 'غیرفعال'; ?>
                            </span>
                        </td>
                        <td>
                            <div class="actions-cell">
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('user_form', array('id' => $u['id']))); ?>">ویرایش</a>
                                <?php if (!$isSelf): ?>
                                <form method="post" action="<?php echo e(url('user_toggle')); ?>" style="display:inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                    <button class="btn btn-outline btn-sm" type="submit"><?php echo (int) $u['is_active'] === 1 ? 'غیرفعال' : 'فعال'; ?></button>
                                </form>
                                <form method="post" action="<?php echo e(url('user_delete')); ?>" style="display:inline" onsubmit="return confirm('این کاربر حذف شود؟')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $u['id']; ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">حذف</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
