<?php
/**
 * تنظیمات باشگاه
 */
require_login();
require_cap('settings');

if ((string) get('view') === 'backup') {
    $tables = ['settings', 'users', 'sports', 'coaches', 'classes', 'athletes', 'athlete_sports', 'enrollments', 'attendance', 'progress', 'payments'];
    $backup = [
        'meta' => [
            'app' => 'gym-management',
            'version' => APP_VERSION,
            'created_at' => now_iso(),
            'driver' => DB::driver(),
            'gym' => setting('gym_name', ''),
        ],
        'tables' => [],
    ];
    foreach ($tables as $table) {
        $backup['tables'][$table] = db_all('SELECT * FROM `' . $table . '`');
    }
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="gym-backup-' . date('Ymd-His') . '.json"');
    echo json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

$errors = [];

if (is_post()) {
    csrf_check();
    if (post('action') === 'save') {
        $gymName = trim((string) post('gym_name'));
        if ($gymName === '') {
            $errors[] = 'نام باشگاه الزامی است.';
        }
        $timezone = (string) post('timezone');
        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            $timezone = 'Asia/Tehran';
        }

        $logo = setting('logo', '');
        if (!empty($_FILES['logo']['name'])) {
            try {
                $newLogo = save_upload('logo', 'logo');
                if ($newLogo) {
                    delete_upload($logo);
                    $logo = $newLogo;
                }
            } catch (RuntimeException $e) {
                $errors[] = $e->getMessage();
            }
        }
        if (post('remove_logo') === '1' && $logo) {
            delete_upload($logo);
            $logo = '';
        }

        if (!$errors) {
            setting_set('gym_name', $gymName);
            setting_set('currency', trim((string) post('currency')) ?: 'تومان');
            setting_set('phone', trim((string) post('phone')));
            setting_set('address', trim((string) post('address')));
            setting_set('email', trim((string) post('email')));
            setting_set('website', trim((string) post('website')));
            setting_set('timezone', $timezone);
            setting_set('receipt_note', trim((string) post('receipt_note')));
            setting_set('logo', $logo);
            flash_success('تنظیمات با موفقیت ذخیره شد.');
            redirect(url('settings'));
        }
    }
}

$dbInfo = DB::driver() === 'sqlite'
    ? 'SQLite — ' . (defined('APP_ROOT') ? 'storage/database.sqlite' : '')
    : 'MySQL / MariaDB';
$installerExists = is_dir(APP_ROOT . '/install');
$uploadsWritable = is_writable(APP_ROOT . '/storage/uploads');
$configWritable = is_writable(APP_ROOT . '/config/config.php');
$pageSubtitle = 'اطلاعات باشگاه، واحد پول و پشتیبان‌گیری';
?>

<?php if ($errors): ?>
    <div class="flash flash-error">
        <?= icon('alert') ?>
        <span><?= e(implode(' ', $errors)) ?></span>
    </div>
<?php endif; ?>

<?php if ($installerExists): ?>
    <div class="note note-warning mb-2">
        <?= icon('alert') ?>
        <div>
            <strong>پوشه نصب هنوز روی سرور است.</strong>
            به دلایل امنیتی، پس از پایان نصب پوشه <span class="kbd">install/</span> را از هاست حذف کنید.
        </div>
    </div>
<?php endif; ?>

<div class="grid grid-sidebar">
    <div class="card">
        <div class="card-head">
            <h2><?= icon('settings') ?> تنظیمات عمومی</h2>
        </div>
        <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <div class="card-body">
                <div class="form-grid">
                    <label class="field">
                        <span class="field-label">نام باشگاه <span class="req">*</span></span>
                        <input type="text" name="gym_name" value="<?= e(setting('gym_name', '')) ?>" required maxlength="120">
                    </label>
                    <label class="field">
                        <span class="field-label">واحد پول</span>
                        <input type="text" name="currency" value="<?= e(setting('currency', 'تومان')) ?>" maxlength="20">
                    </label>
                    <label class="field">
                        <span class="field-label">تلفن باشگاه</span>
                        <span class="input-wrap">
                            <?= icon('phone') ?>
                            <input type="text" name="phone" value="<?= e(setting('phone', '')) ?>">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">ایمیل</span>
                        <span class="input-wrap">
                            <?= icon('mail') ?>
                            <input type="email" name="email" value="<?= e(setting('email', '')) ?>" dir="ltr" style="text-align:left">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">وب‌سایت</span>
                        <span class="input-wrap">
                            <?= icon('external') ?>
                            <input type="text" name="website" value="<?= e(setting('website', '')) ?>" dir="ltr" style="text-align:left" placeholder="https://">
                        </span>
                    </label>
                    <label class="field">
                        <span class="field-label">منطقه زمانی</span>
                        <select name="timezone">
                            <?php foreach (['Asia/Tehran' => 'تهران (Asia/Tehran)', 'Asia/Kabul' => 'کابل (Asia/Kabul)', 'Asia/Baghdad' => 'بغداد (Asia/Baghdad)', 'Asia/Dubai' => 'دبی (Asia/Dubai)', 'UTC' => 'UTC'] as $tz => $label): ?>
                                <option value="<?= e($tz) ?>"<?= selected(setting('timezone', 'Asia/Tehran'), $tz) ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field span-2">
                        <span class="field-label">آدرس باشگاه</span>
                        <textarea name="address" rows="2"><?= e(setting('address', '')) ?></textarea>
                    </label>
                    <label class="field span-2">
                        <span class="field-label">یادداشت روی رسید / فاکتور</span>
                        <input type="text" name="receipt_note" value="<?= e(setting('receipt_note', '')) ?>" placeholder="مثلاً: از همکاری شما سپاسگزاریم">
                    </label>
                    <div class="field span-2">
                        <span class="field-label">لوگوی باشگاه</span>
                        <div class="file-input">
                            <span class="file-preview" id="logoPreview">
                                <?php if (setting('logo', '') && is_file(APP_ROOT . '/storage/uploads/' . setting('logo', ''))): ?>
                                    <img src="storage/uploads/<?= e(setting('logo', '')) ?>" alt="">
                                <?php else: ?>
                                    <?= icon('image') ?>
                                <?php endif; ?>
                            </span>
                            <div>
                                <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" data-preview="#logoPreview">
                                <div class="field-hint">ترجیحاً مربع، حداکثر ۳ مگابایت</div>
                                <?php if (setting('logo', '')): ?>
                                    <label class="check mt-1">
                                        <input type="checkbox" name="remove_logo" value="1">
                                        حذف لوگوی فعلی
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <button class="btn btn-primary" type="submit"><?= icon('check') ?> ذخیره تنظیمات</button>
            </div>
        </form>
    </div>

    <div class="stack">
        <div class="card">
            <div class="card-head">
                <h2><?= icon('backup') ?> پشتیبان‌گیری</h2>
            </div>
            <div class="card-body">
                <p class="small muted">یک فایل JSON شامل همه اطلاعات ورزشکاران، کلاس‌ها، پرداخت‌ها و تنظیمات دریافت کنید. این فایل را در جای امنی نگه دارید.</p>
                <a class="btn btn-soft btn-block mt-2" href="<?= e(url('settings', ['view' => 'backup'])) ?>"><?= icon('download') ?> دریافت نسخه پشتیبان</a>
                <div class="note note-warning mt-2">
                    <?= icon('alert') ?>
                    <span>فایل پشتیبان شامل رمزهای عبور رمزنگاری‌شده کاربران است؛ آن را در اختیار دیگران قرار ندهید.</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2><?= icon('database') ?> وضعیت سامانه</h2>
            </div>
            <div class="card-body">
                <dl class="dl">
                    <div class="dl-item"><dt>نسخه سامانه</dt><dd><?= e(fa_digits(APP_VERSION)) ?></dd></div>
                    <div class="dl-item"><dt>نسخه PHP</dt><dd class="mono"><?= e(fa_digits(PHP_VERSION)) ?></dd></div>
                    <div class="dl-item"><dt>پایگاه داده</dt><dd><?= e($dbInfo) ?></dd></div>
                    <div class="dl-item"><dt>منطقه زمانی</dt><dd class="mono"><?= e(setting('timezone', 'Asia/Tehran')) ?></dd></div>
                    <div class="dl-item"><dt>پوشه آپلود</dt><dd><?= $uploadsWritable ? badge('قابل نوشتن', 'success') : badge('قابل نوشتن نیست', 'danger') ?></dd></div>
                    <div class="dl-item"><dt>فایل پیکربندی</dt><dd><?= $configWritable ? badge('قابل نوشتن', 'success') : badge('فقط خواندنی', 'muted') ?></dd></div>
                    <div class="dl-item"><dt>پوشه نصب</dt><dd><?= $installerExists ? badge('موجود — حذف کنید', 'warning') : badge('حذف شده', 'success') ?></dd></div>
                    <div class="dl-item"><dt>حداکثر آپلود</dt><dd class="mono"><?= e(ini_get('upload_max_filesize')) ?></dd></div>
                </dl>
                <div class="note mt-2">
                    <?= icon('info') ?>
                    <span>برای بازگردانی نسخه پشتیبان، با پشتیبانی هاست یا مدیر سامانه تماس بگیرید.</span>
                </div>
            </div>
        </div>
    </div>
</div>
