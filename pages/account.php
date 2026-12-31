<?php
/** حساب کاربری و تغییر رمز عبور */
require_perm('view_account');

$user = current_user();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $current = (string) post('current_password');
    $new = (string) post('new_password');
    $confirm = (string) post('confirm_password');
    if (!password_verify($current, $user['password_hash'])) {
        $error = 'رمز عبور فعلی اشتباه است.';
    } elseif (strlen($new) < 8) {
        $error = 'رمز عبور جدید باید حداقل ۸ کاراکتر باشد.';
    } elseif ($new !== $confirm) {
        $error = 'تکرار رمز عبور جدید مطابقت ندارد.';
    } else {
        db_update('users', ['password_hash' => password_hash($new, PASSWORD_DEFAULT)], 'id = :id', [':id' => $user['id']]);
        log_action('password_change', 'users', (int) $user['id'], '');
        flash('رمز عبور با موفقیت تغییر یافت.');
        redirect(url('account'));
    }
}

$linked = null;
if ($user['role'] === 'athlete' && $user['related_id']) {
    $linked = fetch_one('SELECT * FROM {prefix}athletes WHERE id = ?', [$user['related_id']]);
} elseif ($user['role'] === 'coach' && $user['related_id']) {
    $linked = fetch_one('SELECT * FROM {prefix}coaches WHERE id = ?', [$user['related_id']]);
}

layout_header('حساب من', 'account');
page_heading('حساب من', 'مشاهده اطلاعات حساب و تغییر رمز عبور');
?>
<div class="grid-2">
    <div class="card"><div class="card-head"><h2>اطلاعات حساب</h2></div><div class="card-body">
        <div class="info-list">
            <div class="info-item"><small>نام کامل</small><strong><?= e($user['full_name']) ?></strong></div>
            <div class="info-item"><small>نام کاربری</small><strong dir="ltr"><?= e($user['username']) ?></strong></div>
            <div class="info-item"><small>نقش</small><strong><?= status_badge($user['role']) ?></strong></div>
            <div class="info-item"><small>آخرین ورود</small><strong><?= e(persian_date($user['last_login_at'], true)) ?></strong></div>
            <div class="info-item"><small>تاریخ ایجاد حساب</small><strong><?= e(persian_date($user['created_at'])) ?></strong></div>
            <?php if ($linked): ?>
                <div class="info-item"><small>پرونده مرتبط</small><strong>
                    <?php if ($user['role'] === 'athlete'): ?>
                        <a href="<?= e(url('athletes', ['action' => 'view', 'id' => $linked['id']])) ?>"><?= e($linked['full_name']) ?></a>
                    <?php else: echo e($linked['full_name']); endif; ?>
                </strong></div>
            <?php endif; ?>
        </div>
    </div></div>
    <div class="card"><div class="card-head"><h2>تغییر رمز عبور</h2></div><div class="card-body">
        <?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field" style="margin-bottom:12px"><label>رمز عبور فعلی <span class="req">*</span></label><input type="password" name="current_password" required dir="ltr"></div>
            <div class="field" style="margin-bottom:12px"><label>رمز عبور جدید (حداقل ۸ کاراکتر) <span class="req">*</span></label><input type="password" name="new_password" required dir="ltr"></div>
            <div class="field" style="margin-bottom:16px"><label>تکرار رمز عبور جدید <span class="req">*</span></label><input type="password" name="confirm_password" required dir="ltr"></div>
            <button class="btn btn-primary" type="submit">ذخیره رمز عبور جدید</button>
        </form>
    </div></div>
</div>
<?php layout_footer(); ?>
