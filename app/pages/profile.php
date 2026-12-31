<?php
/**
 * حساب کاربری من
 */
require_login();
$user = current_user();
$errors = [];
$success = false;

if (is_post()) {
    csrf_check();
    $action = (string) post('action');

    if ($action === 'profile') {
        $name = trim((string) post('name'));
        if ($name === '') {
            $errors[] = 'نام نمی‌تواند خالی باشد.';
        } else {
            db_update('users', ['name' => $name], 'id = ?', [$user['id']]);
            flash_success('نام شما به‌روزرسانی شد.');
            redirect(url('profile'));
        }
    }

    if ($action === 'password') {
        $current = (string) post('current_password');
        $new = (string) post('new_password');
        $confirm = (string) post('confirm_password');

        $row = db_one('SELECT * FROM users WHERE id = ?', [$user['id']]);
        if (!$row || !password_verify($current, $row['password'])) {
            $errors[] = 'رمز عبور فعلی اشتباه است.';
        } elseif (mb_strlen($new) < 6) {
            $errors[] = 'رمز عبور جدید باید حداقل ۶ کاراکتر باشد.';
        } elseif ($new !== $confirm) {
            $errors[] = 'تکرار رمز عبور جدید مطابقت ندارد.';
        } else {
            db_update('users', ['password' => password_hash($new, PASSWORD_DEFAULT)], 'id = ?', [$user['id']]);
            flash_success('رمز عبور با موفقیت تغییر کرد.');
            redirect(url('profile'));
        }
    }
}

$myStats = [];
if (is_coach() && coach_scope()) {
    $scope = coach_scope();
    $myStats = [
        'کلاس‌های من' => (string) db_count('classes', 'coach_id = ?', [$scope]),
        'ورزشکاران من' => (string) db_val('SELECT COUNT(DISTINCT e.athlete_id) FROM classes c INNER JOIN enrollments e ON e.class_id = c.id WHERE c.coach_id = ? AND e.status = ?', [$scope, 'active']),
        'رکوردهای پیشرفت' => (string) db_count('progress', 'coach_id = ?', [$scope]),
    ];
}

$pageSubtitle = 'اطلاعات حساب و امنیت ورود';
?>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('user') ?> مشخصات حساب</h2>
        </div>
        <div class="card-body">
            <div class="avatar-head mb-3">
                <span class="avatar avatar-lg" style="background:<?= avatar_color($user['username']) ?>"><?= e(initials($user['name'])) ?></span>
                <div>
                    <div class="name"><?= e($user['name']) ?></div>
                    <div class="meta" dir="ltr"><?= e($user['username']) ?> · <?= e(role_label($user['role'])) ?></div>
                    <div class="mt-1"><?= role_badge($user['role']) ?></div>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="flash flash-error">
                    <?= icon('alert') ?>
                    <span><?= e(implode(' ', $errors)) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" class="form-stack">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <label class="field">
                    <span class="field-label">نام نمایشی</span>
                    <input type="text" name="name" value="<?= e($user['name']) ?>" required maxlength="120">
                </label>
                <label class="field">
                    <span class="field-label">نام کاربری (غیرقابل تغییر)</span>
                    <input type="text" value="<?= e($user['username']) ?>" disabled dir="ltr" style="text-align:left;background:#f8fafc">
                </label>
                <div>
                    <button class="btn btn-primary" type="submit"><?= icon('check') ?> ذخیره نام</button>
                </div>
            </form>

            <?php if ($myStats): ?>
                <div class="divider"></div>
                <div class="mini-stats">
                    <?php foreach ($myStats as $label => $value): ?>
                        <div class="mini-stat"><strong><?= fa_num($value) ?></strong><span><?= e($label) ?></span></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2><?= icon('key') ?> تغییر رمز عبور</h2>
        </div>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="card-body">
                <div class="form-stack">
                    <label class="field">
                        <span class="field-label">رمز عبور فعلی <span class="req">*</span></span>
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </label>
                    <label class="field">
                        <span class="field-label">رمز عبور جدید <span class="req">*</span></span>
                        <input type="password" name="new_password" required minlength="6" autocomplete="new-password">
                        <span class="field-hint">حداقل ۶ کاراکتر؛ ترکیبی از حروف و عدد امن‌تر است.</span>
                    </label>
                    <label class="field">
                        <span class="field-label">تکرار رمز عبور جدید <span class="req">*</span></span>
                        <input type="password" name="confirm_password" required autocomplete="new-password">
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('shield') ?> تغییر رمز عبور</button>
            </div>
        </form>
        <div class="card-body">
            <div class="note">
                <?= icon('info') ?>
                <span>آخرین ورود شما: <?= $user['last_login'] ? e(jdate($user['last_login'], true)) : 'این اولین ورود شماست' ?></span>
            </div>
        </div>
    </div>
</div>
