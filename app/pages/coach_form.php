<?php
/**
 * ثبت و ویرایش مربی
 */
require_login();
require_cap('edit');

$id = int_get('id') ?: int_post('id');
$isEdit = $id > 0;
$coach = $isEdit ? db_one('SELECT * FROM coaches WHERE id = ?', [$id]) : null;
if ($isEdit && !$coach) {
    flash_error('مربی مورد نظر پیدا نشد.');
    redirect(url('coaches'));
}

$sportsList = db_all('SELECT * FROM sports WHERE active = 1 ORDER BY name');
$errors = [];
$data = [
    'first_name' => $coach['first_name'] ?? '',
    'last_name' => $coach['last_name'] ?? '',
    'national_id' => $coach['national_id'] ?? '',
    'phone' => $coach['phone'] ?? '',
    'email' => $coach['email'] ?? '',
    'sport_id' => $coach['sport_id'] ?? 0,
    'hire_date' => jdate_input($coach['hire_date'] ?? date('Y-m-d')),
    'bio' => $coach['bio'] ?? '',
    'active' => $coach['active'] ?? 1,
];

if (is_post()) {
    csrf_check();
    $data = [
        'first_name' => trim((string) post('first_name')),
        'last_name' => trim((string) post('last_name')),
        'national_id' => trim(en_digits((string) post('national_id'))),
        'phone' => trim(en_digits((string) post('phone'))),
        'email' => trim((string) post('email')),
        'sport_id' => int_post('sport_id'),
        'hire_date' => trim((string) post('hire_date')),
        'bio' => trim((string) post('bio')),
        'active' => post('active') === '1' ? 1 : 0,
    ];

    if ($data['first_name'] === '' || $data['last_name'] === '') {
        $errors[] = 'نام و نام خانوادگی مربی الزامی است.';
    }
    if ($data['phone'] !== '' && !preg_match('/^[0-9]{8,15}$/', $data['phone'])) {
        $errors[] = 'شماره تماس نامعتبر است.';
    }
    if ($data['email'] !== '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'ایمیل وارد شده معتبر نیست.';
    }
    $hireDate = parse_date_input($data['hire_date']);
    if ($hireDate === false) {
        $errors[] = 'تاریخ استخدام نامعتبر است.';
        $hireDate = null;
    }

    $photo = $coach['photo'] ?? null;
    if (!empty($_FILES['photo']['name'])) {
        try {
            $newPhoto = save_upload('photo', 'coach');
            if ($newPhoto) {
                delete_upload($photo);
                $photo = $newPhoto;
            }
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }
    if (post('remove_photo') === '1' && $photo) {
        delete_upload($photo);
        $photo = null;
    }

    if (!$errors) {
        $payload = [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'national_id' => $data['national_id'] !== '' ? $data['national_id'] : null,
            'phone' => $data['phone'] !== '' ? $data['phone'] : null,
            'email' => $data['email'] !== '' ? $data['email'] : null,
            'sport_id' => $data['sport_id'] > 0 ? $data['sport_id'] : null,
            'hire_date' => $hireDate,
            'bio' => $data['bio'] !== '' ? $data['bio'] : null,
            'photo' => $photo,
            'active' => $data['active'],
        ];
        if ($isEdit) {
            db_update('coaches', $payload, 'id = ?', [$id]);
            flash_success('اطلاعات مربی به‌روزرسانی شد.');
            redirect(url('coach_view', ['id' => $id]));
        }
        $payload['created_at'] = now_iso();
        $newId = db_insert('coaches', $payload);
        flash_success('مربی جدید ثبت شد.');
        redirect(url('coach_view', ['id' => $newId]));
    }
    $pageTitle = $isEdit ? 'ویرایش مربی' : 'افزودن مربی';
}

$pageSubtitle = $isEdit ? 'اطلاعات مربی را اصلاح کنید.' : 'مشخصات مربی جدید را وارد کنید.';
?>

<?php if ($errors): ?>
    <div class="flash flash-error">
        <?= icon('alert') ?>
        <div>
            <strong>خطاهای زیر را برطرف کنید:</strong>
            <ul style="margin-top:4px;list-style:disc;padding-inline-start:18px">
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($id ?? 0) ?>">
    <div class="form-section">
        <div class="form-section-title"><?= icon('coach') ?> مشخصات مربی</div>
        <div class="form-grid">
            <label class="field">
                <span class="field-label">نام <span class="req">*</span></span>
                <input type="text" name="first_name" value="<?= e($data['first_name']) ?>" required maxlength="80" autofocus>
            </label>
            <label class="field">
                <span class="field-label">نام خانوادگی <span class="req">*</span></span>
                <input type="text" name="last_name" value="<?= e($data['last_name']) ?>" required maxlength="80">
            </label>
            <label class="field">
                <span class="field-label">کد ملی</span>
                <input type="text" name="national_id" value="<?= e($data['national_id']) ?>" inputmode="numeric" maxlength="20">
            </label>
            <label class="field">
                <span class="field-label">رشته تخصصی</span>
                <select name="sport_id">
                    <option value="">— انتخاب رشته —</option>
                    <?php foreach ($sportsList as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= selected($data['sport_id'], $s['id']) ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span class="field-label">تلفن همراه</span>
                <span class="input-wrap">
                    <?= icon('phone') ?>
                    <input type="tel" name="phone" value="<?= e($data['phone']) ?>" inputmode="numeric">
                </span>
            </label>
            <label class="field">
                <span class="field-label">ایمیل</span>
                <span class="input-wrap">
                    <?= icon('mail') ?>
                    <input type="email" name="email" value="<?= e($data['email']) ?>" dir="ltr" style="text-align:left">
                </span>
            </label>
            <label class="field">
                <span class="field-label">تاریخ استخدام (شمسی)</span>
                <span class="input-wrap">
                    <?= icon('calendar') ?>
                    <input type="text" name="hire_date" value="<?= e($data['hire_date']) ?>" data-jalali placeholder="۱۴۰۴/۰۱/۰۱">
                </span>
            </label>
            <label class="field">
                <span class="field-label">وضعیت همکاری</span>
                <select name="active">
                    <option value="1"<?= selected((int) $data['active'], 1) ?>>فعال</option>
                    <option value="0"<?= selected((int) $data['active'], 0) ?>>غیرفعال</option>
                </select>
            </label>
            <label class="field span-2">
                <span class="field-label">بیوگرافی و سوابق</span>
                <textarea name="bio" rows="3" placeholder="مدارک مربیگری، سابقه ورزشی، تخصص‌ها..."><?= e($data['bio']) ?></textarea>
            </label>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('image') ?> تصویر مربی</div>
        <div class="file-input">
            <span class="file-preview" id="coachPhoto">
                <?php if (!empty($coach['photo'])): ?>
                    <img src="storage/uploads/<?= e($coach['photo']) ?>" alt="">
                <?php else: ?>
                    <?= icon('image') ?>
                <?php endif; ?>
            </span>
            <div>
                <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="#coachPhoto">
                <div class="field-hint">حداکثر ۳ مگابایت — JPG، PNG یا WEBP</div>
                <?php if (!empty($coach['photo'])): ?>
                    <label class="check mt-1">
                        <input type="checkbox" name="remove_photo" value="1">
                        حذف تصویر فعلی
                    </label>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn btn-outline" href="<?= e($isEdit ? url('coach_view', ['id' => $id]) : url('coaches')) ?>">انصراف</a>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isEdit ? 'ذخیره تغییرات' : 'ثبت مربی' ?></button>
    </div>
</form>
