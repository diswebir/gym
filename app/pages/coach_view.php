<?php
/**
 * پروفایل مربی
 */
require_login();

$id = int_get('id');
if (is_coach() && $id !== coach_scope()) {
    deny('شما فقط می‌توانید پروفایل خودتان را ببینید.');
}

$coach = db_one('SELECT c.*, s.name AS sport_name, s.color AS sport_color FROM coaches c LEFT JOIN sports s ON s.id = c.sport_id WHERE c.id = ?', [$id]);
if (!$coach) {
    flash_error('مربی مورد نظر پیدا نشد.');
    redirect(url('coaches'));
}

$classes = db_all(
    'SELECT c.*, s.name AS sport_name, s.color AS sport_color,
            (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = ?) AS enrolled
     FROM classes c LEFT JOIN sports s ON s.id = c.sport_id
     WHERE c.coach_id = ? ORDER BY c.active DESC, c.name',
    ['active', $id]
);

$athletesCount = (int) db_val(
    'SELECT COUNT(DISTINCT e.athlete_id) FROM classes c INNER JOIN enrollments e ON e.class_id = c.id WHERE c.coach_id = ? AND e.status = ?',
    [$id, 'active']
);
$sessionsCount = (int) db_val('SELECT COUNT(DISTINCT session_date) FROM attendance WHERE class_id IN (SELECT id FROM classes WHERE coach_id = ?)', [$id]);
$progressCount = (int) db_val('SELECT COUNT(*) FROM progress WHERE coach_id = ?', [$id]);

$recentProgress = db_all(
    'SELECT p.*, a.first_name, a.last_name, a.photo FROM progress p INNER JOIN athletes a ON a.id = p.athlete_id
     WHERE p.coach_id = ? ORDER BY p.pdate DESC, p.id DESC LIMIT 8',
    [$id]
);

$account = db_one('SELECT * FROM users WHERE coach_id = ?', [$id]);

$pageTitle = 'مربی: ' . full_name($coach);
$pageSubtitle = 'کلاس‌ها و فعالیت‌های مربی';
$pageActions = has_cap('edit')
    ? '<a class="btn btn-outline btn-sm" href="' . e(url('coach_edit', ['id' => $id])) . '">' . icon('edit') . ' ویرایش</a>'
    : '';
?>

<div class="profile-hero mb-2">
    <?= avatar($coach, 'xl') ?>
    <div class="profile-main">
        <h2><?= e(full_name($coach)) ?></h2>
        <div class="profile-meta">
            <?= (int) $coach['active'] === 1 ? badge('مربی فعال', 'success') : badge('غیرفعال', 'muted') ?>
            <?php if ($coach['sport_name']): ?>
                <span class="chip"><span class="dot" style="background:<?= e($coach['sport_color'] ?: '#0fa968') ?>"></span><?= e($coach['sport_name']) ?></span>
            <?php endif; ?>
            <?php if ($coach['phone']): ?><span class="chip"><?= icon('phone') ?> <?= e(fa_digits($coach['phone'])) ?></span><?php endif; ?>
            <?php if ($coach['email']): ?><span class="chip"><?= icon('mail') ?> <?= e($coach['email']) ?></span><?php endif; ?>
            <?php if ($coach['hire_date']): ?><span class="chip"><?= icon('calendar') ?> استخدام: <?= e(jdate_long($coach['hire_date'])) ?></span><?php endif; ?>
        </div>
    </div>
    <?php if (has_cap('edit')): ?>
        <div class="profile-actions">
            <a class="btn btn-soft btn-sm" href="<?= e(url('class_new', ['coach_id' => $id])) ?>"><?= icon('plus') ?> کلاس جدید برای این مربی</a>
        </div>
    <?php endif; ?>
</div>

<div class="mini-stats mb-2">
    <div class="mini-stat"><strong><?= fa_num(count($classes)) ?></strong><span>کلاس</span></div>
    <div class="mini-stat"><strong><?= fa_num($athletesCount) ?></strong><span>ورزشکار</span></div>
    <div class="mini-stat"><strong><?= fa_num($sessionsCount) ?></strong><span>جلسه ثبت‌شده</span></div>
    <div class="mini-stat"><strong><?= fa_num($progressCount) ?></strong><span>رکورد پیشرفت</span></div>
    <?php if ($account): ?>
        <div class="mini-stat"><strong><?= e($account['username']) ?></strong><span>حساب کاربری</span></div>
    <?php endif; ?>
</div>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('classes') ?> کلاس‌های این مربی</h2>
            <div class="spacer"></div>
            <span class="badge badge-muted"><?= fa_num(count($classes)) ?> کلاس</span>
        </div>
        <?php if (!$classes): ?>
            <div class="empty-state">
                <?= icon('classes', 'icon-xl') ?>
                <p>هنوز کلاسی به این مربی اختصاص داده نشده است.</p>
                <?php if (has_cap('edit')): ?>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('class_new', ['coach_id' => $id])) ?>"><?= icon('plus') ?> ساخت کلاس</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>کلاس</th><th>روزها</th><th class="hide-sm">ساعت</th><th>ظرفیت</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($classes as $c): ?>
                        <?php $fillPercent = (int) $c['capacity'] > 0 ? min(100, ((int) $c['enrolled'] / (int) $c['capacity']) * 100) : 0; ?>
                        <tr>
                            <td>
                                <strong><?= e($c['name']) ?></strong>
                                <span class="small muted" style="display:block"><?= e($c['sport_name'] ?: '—') ?><?= (int) $c['active'] === 1 ? '' : ' · غیرفعال' ?></span>
                            </td>
                            <td class="small"><?= e(format_days($c['days'])) ?></td>
                            <td class="hide-sm small"><?= e(time_range($c['start_time'], $c['end_time'])) ?></td>
                            <td style="min-width:120px">
                                <div class="progress-row">
                                    <div class="between"><span><?= fa_num($c['enrolled']) ?>/<?= fa_num($c['capacity']) ?></span><span><?= fa_num($fillPercent) ?>٪</span></div>
                                    <div class="progress-bar"><span style="width:<?= $fillPercent ?>%"></span></div>
                                </div>
                            </td>
                            <td class="actions">
                                <a class="btn-icon" href="<?= e(url('class_view', ['id' => $c['id']])) ?>" title="جزئیات"><?= icon('eye') ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon('progress') ?> آخرین رکوردهای پیشرفت</h2>
        </div>
        <div class="card-body tight">
            <?php if (!$recentProgress): ?>
                <div class="empty-state">
                    <?= icon('progress', 'icon-xl') ?>
                    <p>هنوز رکورد پیشرفتی توسط این مربی ثبت نشده است.</p>
                </div>
            <?php else: ?>
                <div class="session-list">
                    <?php foreach ($recentProgress as $p): ?>
                        <div class="session-item">
                            <?= avatar($p, 'sm') ?>
                            <div class="session-body">
                                <strong><?= e(full_name($p)) ?></strong>
                                <small><?= e(jdate_long($p['pdate'])) ?><?= $p['score'] !== null ? ' · امتیاز ' . fa_num($p['score']) : '' ?><?= $p['weight'] !== null ? ' · ' . fa_num($p['weight'], 1) . ' کیلوگرم' : '' ?></small>
                            </div>
                            <a class="btn-icon" href="<?= e(url('athlete_view', ['id' => $p['athlete_id'], 'tab' => 'progress'])) ?>" title="پرونده"><?= icon('eye') ?></a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($coach['bio']): ?>
            <div class="card-body">
                <div class="form-section-title"><?= icon('file') ?> درباره مربی</div>
                <p class="small"><?= nl2br(e($coach['bio'])) ?></p>
            </div>
        <?php endif; ?>
    </div>
</div>
