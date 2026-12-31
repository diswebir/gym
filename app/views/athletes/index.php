<?php
/** فهرست ورزشکاران */
?>
<div class="page-head">
    <div>
        <h2>ورزشکاران</h2>
        <div class="sub">مدیریت ثبت‌نام و اطلاعات ورزشکاران باشگاه</div>
    </div>
    <div class="actions no-print">
        <?php if (!is_coach_only()): ?>
            <a class="btn btn-primary" href="<?php echo e(url('athlete_form')); ?>">➕ ثبت ورزشکار جدید</a>
        <?php endif; ?>
        <a class="btn btn-outline" href="<?php echo e(url('classes')); ?>">کلاس‌ها</a>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>فهرست ورزشکاران (<?php echo fmt_int($pg['total']); ?>)</h3>
        <form method="get" action="<?php echo e(base_path() . '/index.php'); ?>" class="search-bar no-print">
            <input type="hidden" name="r" value="athletes">
            <input type="text" name="q" value="<?php echo e($search); ?>" placeholder="نام، تلفن، ایمیل...">
            <select name="sport">
                <option value="0">همه رشته‌ها</option>
                <?php foreach ($sports as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $sportId === (int) $s['id'] ? 'selected' : ''; ?>><?php echo e($s['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status">
                <option value="">همه وضعیت‌ها</option>
                <option value="active" <?php echo $status === 'active' ? 'selected' : ''; ?>>فعال</option>
                <option value="inactive" <?php echo $status === 'inactive' ? 'selected' : ''; ?>>غیرفعال</option>
                <option value="archived" <?php echo $status === 'archived' ? 'selected' : ''; ?>>بایگانی</option>
            </select>
            <select name="level">
                <option value="">همه سطوح</option>
                <option value="beginner" <?php echo $level === 'beginner' ? 'selected' : ''; ?>>مبتدی</option>
                <option value="intermediate" <?php echo $level === 'intermediate' ? 'selected' : ''; ?>>متوسط</option>
                <option value="advanced" <?php echo $level === 'advanced' ? 'selected' : ''; ?>>پیشرفته</option>
                <option value="pro" <?php echo $level === 'pro' ? 'selected' : ''; ?>>حرفه‌ای</option>
            </select>
            <button class="btn btn-outline btn-sm" type="submit">فیلتر</button>
            <?php if ($search !== '' || $sportId > 0 || $status !== '' || $level !== ''): ?>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(url('athletes')); ?>">حذف فیلترها</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p0">
        <?php if (!$athletes): ?>
            <div class="empty-state">
                <div class="big">🏃</div>
                <h4>ورزشکاری یافت نشد</h4>
                <p class="muted">
                    <?php echo ($search !== '' || $sportId > 0 || $status !== '' || $level !== '') ? 'با این فیلترها ورزشکاری پیدا نشد.' : 'هنوز ورزشکاری ثبت نشده است. اولین ورزشکار را ثبت کنید.'; ?>
                </p>
                <?php if (!is_coach_only() && $search === '' && $sportId === 0 && $status === '' && $level === ''): ?>
                    <a class="btn btn-primary" href="<?php echo e(url('athlete_form')); ?>">➕ ثبت ورزشکار جدید</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>ورزشکار</th>
                    <th>تماس</th>
                    <th>سن</th>
                    <th>رشته‌ها</th>
                    <th>سطح</th>
                    <th>کلاس فعال</th>
                    <th>وضعیت</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($athletes as $a): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-center gap-8">
                                <div class="avatar"><?php echo e(initials($a['first_name'], $a['last_name'])); ?></div>
                                <div>
                                    <div class="bold"><a href="<?php echo e(url('athlete_view', array('id' => $a['id']))); ?>"><?php echo e(full_name($a['first_name'], $a['last_name'])); ?></a></div>
                                    <div class="small muted"><?php echo e(gender_label($a['gender'])); ?> · عضویت از <?php echo fmt_date($a['joined_at']); ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="num nowrap">
                            <?php if ($a['phone']): ?><?php echo fa_num($a['phone']); ?>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="nowrap">
                            <?php $age = age_from_birth($a['birth_date']); ?>
                            <?php echo $age !== null ? fmt_int($age) . ' ساله' : '<span class="muted">—</span>'; ?>
                        </td>
                        <td>
                            <?php if (!empty($sportsByAthlete[(int) $a['id']])): ?>
                                <?php foreach ($sportsByAthlete[(int) $a['id']] as $sp): ?>
                                    <span class="badge badge-info" style="margin:1px"><?php echo e($sp['name']); ?></span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span class="muted small">—</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?php echo badge_class($a['level']); ?>"><?php echo e(level_label($a['level'])); ?></span></td>
                        <td><?php echo fmt_int($a['active_classes']); ?></td>
                        <td><span class="badge <?php echo badge_class($a['status']); ?>"><?php echo e(athlete_status_label($a['status'])); ?></span></td>
                        <td>
                            <div class="actions-cell">
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('athlete_view', array('id' => $a['id']))); ?>">پرونده</a>
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('athlete_form', array('id' => $a['id']))); ?>">ویرایش</a>
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('progress_form', array('athlete_id' => $a['id']))); ?>">پیشرفت</a>
                                <?php if (is_admin()): ?>
                                <form method="post" action="<?php echo e(url('athlete_delete')); ?>" style="display:inline" onsubmit="return confirm('پرونده این ورزشکار و همه سوابق او حذف شود؟')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $a['id']; ?>">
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
        <?php include APP_ROOT . '/app/views/partials/pagination.php'; ?>
        <?php endif; ?>
    </div>
</div>
