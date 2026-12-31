<?php
/** داشبورد */
$todayName = day_name($today);
?>
<?php if ($isDemo): ?>
    <div class="alert alert-info no-print">
        <span class="alert-icon">ℹ</span>
        <div>
            این سامانه با <b>داده‌های نمونه</b> راه‌اندازی شده است تا با امکانات آن آشنا شوید.
            هر زمان آماده بودید، می‌توانید داده‌های نمونه را از بخش‌های مربوطه حذف و اطلاعات واقعی باشگاه را وارد کنید.
        </div>
    </div>
<?php endif; ?>

<div class="welcome-banner">
    <div>
        <h2>سلام <?php echo e(current_user()['full_name']); ?> 👋</h2>
        <p>امروز <?php echo e($todayName); ?> است — <?php echo fmt_int(count($todayClasses)); ?> کلاس امروز در برنامه دارید.</p>
    </div>
    <div class="d-flex gap-8">
        <a class="btn btn-outline btn-sm" href="<?php echo e(url('athlete_form')); ?>">+ ورزشکار جدید</a>
        <a class="btn btn-outline btn-sm" href="<?php echo e(url('class_form')); ?>">+ کلاس جدید</a>
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:18px">
    <div class="stat-card">
        <div class="stat-icon teal">🏃</div>
        <div class="stat-body">
            <div class="stat-value"><?php echo fmt_int($totalAthletes); ?></div>
            <div class="stat-label">ورزشکار فعال</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon blue">📅</div>
        <div class="stat-body">
            <div class="stat-value"><?php echo fmt_int($totalClasses); ?></div>
            <div class="stat-label">کلاس فعال / برنامه‌ریزی‌شده</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon amber">👨‍🏫</div>
        <div class="stat-body">
            <div class="stat-value"><?php echo fmt_int($totalCoaches); ?></div>
            <div class="stat-label">مربی</div>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon purple">🥇</div>
        <div class="stat-body">
            <div class="stat-value"><?php echo fmt_int($totalSports); ?></div>
            <div class="stat-label">رشته ورزشی</div>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h3>📅 کلاس‌های امروز (<?php echo e($todayName); ?>)</h3>
            <a class="small" href="<?php echo e(url('classes')); ?>">همه کلاس‌ها ←</a>
        </div>
        <div class="card-body">
            <?php if (!$todayClasses): ?>
                <div class="empty-state" style="padding:24px 10px">
                    <div class="big">☕</div>
                    <p class="muted mb-0">امروز کلاسی در برنامه نیست.</p>
                </div>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($todayClasses as $c): ?>
                        <li>
                            <div class="li-main">
                                <div>
                                    <div class="li-title"><a href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>"><?php echo e($c['title']); ?></a></div>
                                    <div class="li-sub">
                                        <?php echo e($c['sport_name']); ?>
                                        <?php if (!empty($c['coach_name_full'])): ?> · مربی: <?php echo e(trim($c['coach_name_full'])); ?><?php endif; ?>
                                        <?php if (!empty($c['room'])): ?> · <?php echo e($c['room']); ?><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <div class="nowrap">
                                <span class="badge badge-info num"><?php echo fmt_time($c['start_time']); ?> - <?php echo fmt_time($c['end_time']); ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>📊 آمار ورزشکاران به تفکیک رشته</h3>
            <a class="small" href="<?php echo e(url('reports')); ?>">گزارش‌ها ←</a>
        </div>
        <div class="card-body">
            <?php if (!$sportStats): ?>
                <p class="muted mb-0">هنوز رشته ورزشی ثبت نشده است.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($sportStats as $s): ?>
                        <li style="display:block">
                            <div class="d-flex justify-between align-center" style="margin-bottom:4px">
                                <span class="li-title"><?php echo e($s['name']); ?></span>
                                <span class="small muted"><?php echo fmt_int($s['athletes_count']); ?> ورزشکار</span>
                            </div>
                            <div class="progress-bar">
                                <div class="fill" style="width: <?php echo (int) round(((int) $s['athletes_count'] / $maxSportCount) * 100); ?>%"></div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-head"><h3>🗓️ برنامه هفتگی کلاس‌ها</h3></div>
    <div class="card-body">
        <div class="week-grid">
            <?php foreach (week_days() as $d => $name): ?>
                <div class="week-day <?php echo $d === $today ? 'today' : ''; ?>">
                    <div class="wd-name"><?php echo e($name); ?><?php echo $d === $today ? ' (امروز)' : ''; ?></div>
                    <?php if (empty($weekGrid[$d])): ?>
                        <span class="muted small">—</span>
                    <?php else: ?>
                        <?php foreach ($weekGrid[$d] as $c): ?>
                            <div class="week-item">
                                <span class="wi-title"><a href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>"><?php echo e($c['title']); ?></a></span>
                                <span class="wi-time"><?php echo fmt_time($c['start_time']); ?> - <?php echo fmt_time($c['end_time']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h3>🧾 ثبت‌نام‌های اخیر</h3>
            <a class="small" href="<?php echo e(url('classes')); ?>">مدیریت کلاس‌ها ←</a>
        </div>
        <div class="card-body">
            <?php if (!$recentEnrollments): ?>
                <p class="muted mb-0">هنوز ثبت‌نامی انجام نشده است.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($recentEnrollments as $r): ?>
                        <li>
                            <div class="li-main">
                                <div class="avatar"><?php echo e(initials($r['first_name'], $r['last_name'])); ?></div>
                                <div>
                                    <div class="li-title"><?php echo e(full_name($r['first_name'], $r['last_name'])); ?></div>
                                    <div class="li-sub"><?php echo e($r['class_title']); ?></div>
                                </div>
                            </div>
                            <span class="badge <?php echo badge_class($r['status']); ?>"><?php echo e(enroll_status_label($r['status'])); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h3>🆕 جدیدترین ورزشکاران</h3>
            <a class="small" href="<?php echo e(url('athletes')); ?>">همه ورزشکاران ←</a>
        </div>
        <div class="card-body">
            <?php if (!$newAthletes): ?>
                <p class="muted mb-0">هنوز ورزشکاری ثبت نشده است.</p>
            <?php else: ?>
                <ul class="list-clean">
                    <?php foreach ($newAthletes as $a): ?>
                        <li>
                            <div class="li-main">
                                <div class="avatar"><?php echo e(initials($a['first_name'], $a['last_name'])); ?></div>
                                <div>
                                    <div class="li-title"><a href="<?php echo e(url('athlete_view', array('id' => $a['id']))); ?>"><?php echo e(full_name($a['first_name'], $a['last_name'])); ?></a></div>
                                    <div class="li-sub"><?php echo e(level_label($a['level'])); ?> · عضویت از <?php echo fmt_date($a['joined_at']); ?></div>
                                </div>
                            </div>
                            <span class="badge <?php echo badge_class($a['status']); ?>"><?php echo e(athlete_status_label($a['status'])); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($almostFull): ?>
<div class="card">
    <div class="card-head"><h3>⚠️ کلاس‌های نزدیک به ظرفیت</h3></div>
    <div class="card-body">
        <ul class="list-clean">
            <?php foreach ($almostFull as $af): $c = $af['class']; ?>
                <li style="display:block">
                    <div class="d-flex justify-between align-center" style="margin-bottom:4px">
                        <a href="<?php echo e(url('class_view', array('id' => $c['id']))); ?>"><?php echo e($c['title']); ?></a>
                        <span class="small muted"><?php echo fmt_int($c['enrolled_count']); ?> از <?php echo fmt_int($c['capacity']); ?> نفر</span>
                    </div>
                    <div class="progress-bar"><div class="fill <?php echo $af['percent'] >= 100 ? 'danger' : 'warn'; ?>" style="width: <?php echo (int) $af['percent']; ?>%"></div></div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<?php endif; ?>
