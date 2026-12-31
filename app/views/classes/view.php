<?php
/** صفحه مدیریت یک کلاس: ثبت‌نام ورزشکاران و اطلاعات کلاس */
$cap = (int) $class['capacity'];
$pct = $cap > 0 ? min(100, (int) round($activeCount / $cap * 100)) : 0;
$full = ($cap > 0 && $activeCount >= $cap);
?>
<div class="page-head">
    <div>
        <h2><?php echo e($class['title']); ?></h2>
        <div class="sub">
            <span class="badge <?php echo badge_class($class['status']); ?>"><?php echo e(class_status_label($class['status'])); ?></span>
            <span class="badge <?php echo badge_class($class['level']); ?>"><?php echo e(level_label($class['level'])); ?></span>
            <span class="muted small">رشته: <?php echo e($class['sport_name'] ?: '—'); ?></span>
        </div>
    </div>
    <div class="actions no-print">
        <a class="btn btn-outline" href="<?php echo e(url('classes')); ?>">→ فهرست کلاس‌ها</a>
        <?php if (is_admin()): ?>
            <a class="btn btn-outline" href="<?php echo e(url('class_form', array('id' => $class['id']))); ?>">✏️ ویرایش کلاس</a>
        <?php endif; ?>
        <a class="btn btn-primary" href="<?php echo e(url('attendance', array('class_id' => $class['id']))); ?>">✅ حضور و غیاب</a>
    </div>
</div>

<div class="grid grid-3">
    <div class="card">
        <div class="card-head"><h3>اطلاعات کلاس</h3></div>
        <div class="card-body">
            <div class="meta-list" style="grid-template-columns:1fr">
                <div class="meta-item"><span class="m-label">مربی</span><span class="m-value"><?php echo e(trim($class['coach_name_full']) ?: '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">روزهای برگزاری</span><span class="m-value"><?php echo e(format_days($class['days_of_week'])); ?></span></div>
                <div class="meta-item"><span class="m-label">ساعت</span><span class="m-value num"><?php echo fmt_time($class['start_time']); ?> تا <?php echo fmt_time($class['end_time']); ?></span></div>
                <div class="meta-item"><span class="m-label">سالن</span><span class="m-value"><?php echo e($class['room'] ?: '—'); ?></span></div>
                <div class="meta-item"><span class="m-label">شهریه</span><span class="m-value"><?php echo fmt_money($class['fee']); ?></span></div>
                <div class="meta-item"><span class="m-label">بازه دوره</span><span class="m-value"><?php echo fmt_date($class['start_date']); ?> تا <?php echo fmt_date($class['end_date']); ?></span></div>
                <div class="meta-item"><span class="m-label">جلسات ثبت‌شده حضور و غیاب</span><span class="m-value"><?php echo fmt_int($sessionsCount); ?> جلسه</span></div>
            </div>
            <?php if ($class['description']): ?>
                <div style="margin-top:12px" class="small"><?php echo nl2br(e($class['description'])); ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><h3>ظرفیت کلاس</h3></div>
        <div class="card-body">
            <div class="d-flex justify-between align-center" style="margin-bottom:8px">
                <span class="bold" style="font-size:22px"><?php echo fmt_int($activeCount); ?> <span class="muted small">از <?php echo fmt_int($cap); ?> نفر</span></span>
                <span class="badge <?php echo $full ? 'badge-danger' : ($pct >= 85 ? 'badge-warn' : 'badge-success'); ?>"><?php echo fmt_int($pct); ?>٪ تکمیل</span>
            </div>
            <div class="progress-bar" style="height:10px">
                <div class="fill <?php echo $full ? 'danger' : ($pct >= 85 ? 'warn' : ''); ?>" style="width: <?php echo $pct; ?>%"></div>
            </div>
            <p class="muted small" style="margin-top:10px; margin-bottom:0">
                <?php if ($full): ?>
                    ظرفیت کلاس تکمیل است. برای ثبت‌نام بیشتر، ظرفیت را از بخش ویرایش کلاس افزایش دهید.
                <?php else: ?>
                    ظرفیت باقی‌مانده: <?php echo fmt_int($cap - $activeCount); ?> نفر
                <?php endif; ?>
            </p>
        </div>
    </div>

    <div class="card no-print">
        <div class="card-head"><h3>➕ ثبت‌نام ورزشکار</h3></div>
        <div class="card-body">
            <?php if ($full): ?>
                <div class="alert alert-warn mb-0"><span class="alert-icon">⚠</span><div>ظرفیت کلاس تکمیل است.</div></div>
            <?php elseif (!$available): ?>
                <p class="muted mb-0">همه ورزشکاران فعال در این کلاس ثبت‌نام هستند یا ورزشکار فعالی وجود ندارد.
                    <a href="<?php echo e(url('athlete_form')); ?>">ثبت ورزشکار جدید</a>
                </p>
            <?php else: ?>
                <form method="post" action="<?php echo e(url('class_enroll')); ?>">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="class_id" value="<?php echo (int) $class['id']; ?>">
                    <div class="form-row">
                        <label>انتخاب ورزشکار (می‌توانید چند نفر انتخاب کنید)</label>
                        <select name="athlete_ids[]" multiple size="8" style="min-height:170px" required>
                            <?php foreach ($available as $a): ?>
                                <option value="<?php echo (int) $a['id']; ?>">
                                    <?php echo e(full_name($a['first_name'], $a['last_name'])); ?>
                                    <?php echo $a['phone'] ? ' — ' . fa_num($a['phone']) : ''; ?>
                                    (<?php echo e(level_label($a['level'])); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-hint">با نگه داشتن Ctrl (یا Cmd) چند ورزشکار را انتخاب کنید.</div>
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">ثبت‌نام در کلاس</button>
                </form>
                <p class="muted small" style="margin-top:10px; margin-bottom:0">
                    برای یافتن سریع‌تر، از <a href="<?php echo e(url('athletes')); ?>">فهرست ورزشکاران</a> یا پرونده هر ورزشکار هم می‌توانید ثبت‌نام کنید.
                </p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head">
        <h3>👥 ورزشکاران کلاس (<?php echo fmt_int(count($enrollments)); ?>)</h3>
    </div>
    <div class="card-body p0">
        <?php if (!$enrollments): ?>
            <div class="empty-state">
                <div class="big">👥</div>
                <h4>هنوز ورزشکاری در این کلاس ثبت‌نام نکرده است</h4>
                <p class="muted">از فرم «ثبت‌نام ورزشکار» در بالای صفحه استفاده کنید.</p>
            </div>
        <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>ورزشکار</th>
                    <th>تلفن</th>
                    <th>سطح</th>
                    <th>سن</th>
                    <th>تاریخ ثبت‌نام</th>
                    <th>وضعیت ثبت‌نام</th>
                    <th>عملیات</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($enrollments as $en): $age = age_from_birth($en['birth_date']); ?>
                    <tr>
                        <td>
                            <div class="d-flex align-center gap-8">
                                <div class="avatar"><?php echo e(initials($en['first_name'], $en['last_name'])); ?></div>
                                <a class="bold" href="<?php echo e(url('athlete_view', array('id' => $en['athlete_id']))); ?>"><?php echo e(full_name($en['first_name'], $en['last_name'])); ?></a>
                            </div>
                        </td>
                        <td class="num nowrap"><?php echo e($en['phone'] ? fa_num($en['phone']) : '—'); ?></td>
                        <td><span class="badge <?php echo badge_class($en['athlete_level']); ?>"><?php echo e(level_label($en['athlete_level'])); ?></span></td>
                        <td class="nowrap"><?php echo $age !== null ? fmt_int($age) . ' ساله' : '—'; ?></td>
                        <td class="small muted nowrap"><?php echo fmt_date($en['enrolled_at']); ?></td>
                        <td>
                            <form method="post" action="<?php echo e(url('enrollment_update')); ?>" class="d-flex gap-8 align-center">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="id" value="<?php echo (int) $en['id']; ?>">
                                <select name="status" style="width:auto; padding:4px 8px; font-size:12.5px" onchange="this.form.submit()">
                                    <option value="active" <?php echo $en['status'] === 'active' ? 'selected' : ''; ?>>فعال</option>
                                    <option value="completed" <?php echo $en['status'] === 'completed' ? 'selected' : ''; ?>>تکمیل‌شده</option>
                                    <option value="cancelled" <?php echo $en['status'] === 'cancelled' ? 'selected' : ''; ?>>لغو شده</option>
                                </select>
                            </form>
                        </td>
                        <td>
                            <div class="actions-cell">
                                <a class="btn btn-outline btn-sm" href="<?php echo e(url('athlete_view', array('id' => $en['athlete_id']))); ?>">پرونده</a>
                                <form method="post" action="<?php echo e(url('enrollment_delete')); ?>" style="display:inline" onsubmit="return confirm('این ورزشکار از کلاس حذف شود؟')">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $en['id']; ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">حذف از کلاس</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (is_admin()): ?>
<div class="card no-print">
    <div class="card-head"><h3>حذف کلاس</h3></div>
    <div class="card-body">
        <p class="muted small">با حذف کلاس، ثبت‌نام‌ها، حضور و غیاب و رکوردهای پیشرفت مرتبط با این کلاس حذف می‌شوند. این عمل قابل بازگشت نیست.</p>
        <form method="post" action="<?php echo e(url('class_delete')); ?>" onsubmit="return confirm('آیا از حذف این کلاس مطمئن هستید؟')">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $class['id']; ?>">
            <button class="btn btn-danger" type="submit">حذف کامل کلاس</button>
        </form>
    </div>
</div>
<?php endif; ?>
