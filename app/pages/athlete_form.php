<?php
/**
 * ثبت و ویرایش ورزشکار
 */
require_login();
require_cap('edit');

$id = int_get('id') ?: int_post('id');
$isEdit = $id > 0;
$athlete = null;
if ($isEdit) {
    $athlete = db_one('SELECT * FROM athletes WHERE id = ?', [$id]);
    if (!$athlete) {
        flash_error('ورزشکار مورد نظر پیدا نشد.');
        redirect(url('athletes'));
    }
    $pageTitle = 'ویرایش ورزشکار: ' . full_name($athlete);
}

$errors = [];
$sportsList = db_all('SELECT * FROM sports WHERE active = 1 ORDER BY name');
$currentSports = [];
if ($isEdit) {
    foreach (db_all('SELECT sport_id, level FROM athlete_sports WHERE athlete_id = ?', [$id]) as $row) {
        $currentSports[(int) $row['sport_id']] = $row['level'];
    }
}

$data = [
    'first_name' => $athlete['first_name'] ?? '',
    'last_name' => $athlete['last_name'] ?? '',
    'national_id' => $athlete['national_id'] ?? '',
    'gender' => $athlete['gender'] ?? 'male',
    'birth_date' => jdate_input($athlete['birth_date'] ?? ''),
    'phone' => $athlete['phone'] ?? '',
    'guardian_name' => $athlete['guardian_name'] ?? '',
    'guardian_phone' => $athlete['guardian_phone'] ?? '',
    'address' => $athlete['address'] ?? '',
    'blood_type' => $athlete['blood_type'] ?? '',
    'height' => $athlete['height'] ?? '',
    'weight' => $athlete['weight'] ?? '',
    'medical_notes' => $athlete['medical_notes'] ?? '',
    'status' => $athlete['status'] ?? 'active',
    'join_date' => jdate_input($athlete['join_date'] ?? date('Y-m-d')),
    'notes' => $athlete['notes'] ?? '',
];

if (is_post()) {
    csrf_check();
    $data = [
        'first_name' => trim((string) post('first_name')),
        'last_name' => trim((string) post('last_name')),
        'national_id' => trim(en_digits((string) post('national_id'))),
        'gender' => post('gender') === 'female' ? 'female' : 'male',
        'birth_date' => trim((string) post('birth_date')),
        'phone' => trim(en_digits((string) post('phone'))),
        'guardian_name' => trim((string) post('guardian_name')),
        'guardian_phone' => trim(en_digits((string) post('guardian_phone'))),
        'address' => trim((string) post('address')),
        'blood_type' => trim((string) post('blood_type')),
        'height' => trim(en_digits((string) post('height'))),
        'weight' => trim(en_digits((string) post('weight'))),
        'medical_notes' => trim((string) post('medical_notes')),
        'status' => in_array(post('status'), ['active', 'inactive', 'trial', 'suspended'], true) ? post('status') : 'active',
        'join_date' => trim((string) post('join_date')),
        'notes' => trim((string) post('notes')),
    ];

    if ($data['first_name'] === '' || $data['last_name'] === '') {
        $errors[] = 'نام و نام خانوادگی الزامی است.';
    }
    if (mb_strlen($data['first_name'], 'UTF-8') > 80 || mb_strlen($data['last_name'], 'UTF-8') > 80) {
        $errors[] = 'نام یا نام خانوادگی بیش از حد طولانی است.';
    }
    if ($data['phone'] !== '' && !preg_match('/^[0-9]{8,15}$/', $data['phone'])) {
        $errors[] = 'شماره تماس باید فقط شامل عدد و بین ۸ تا ۱۵ رقم باشد.';
    }

    $birthDate = parse_date_input($data['birth_date']);
    if ($birthDate === false) {
        $errors[] = 'تاریخ تولد نامعتبر است. قالب صحیح: ۱۳۹۰/۰۵/۱۲';
    } elseif ($birthDate !== null && $birthDate > date('Y-m-d')) {
        $errors[] = 'تاریخ تولد نمی‌تواند در آینده باشد.';
    }

    $joinDate = parse_date_input($data['join_date']);
    if ($joinDate === false) {
        $errors[] = 'تاریخ عضویت نامعتبر است.';
    }
    if ($joinDate === null) {
        $joinDate = date('Y-m-d');
    }

    $height = num_or_null($data['height']);
    $weight = num_or_null($data['weight']);
    if ($height !== null && ($height < 50 || $height > 250)) {
        $errors[] = 'قد باید بین ۵۰ تا ۲۵۰ سانتی‌متر باشد.';
    }
    if ($weight !== null && ($weight < 15 || $weight > 250)) {
        $errors[] = 'وزن باید بین ۱۵ تا ۲۵۰ کیلوگرم باشد.';
    }

    if ($data['national_id'] !== '') {
        $duplicate = db_val('SELECT id FROM athletes WHERE national_id = ? AND id <> ?', [$data['national_id'], $id]);
        if ($duplicate) {
            $errors[] = 'ورزشکار دیگری با این کد ملی ثبت شده است.';
        }
    }

    // تصویر
    $photo = $athlete['photo'] ?? null;
    if (!empty($_FILES['photo']['name'])) {
        try {
            $newPhoto = save_upload('photo', 'athlete');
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

    $selectedSports = [];
    foreach ((array) post('sports', []) as $sportId) {
        $sportId = (int) $sportId;
        if ($sportId > 0) {
            $levels = (array) post('sport_level', []);
            $selectedSports[$sportId] = (string) ($levels[$sportId] ?? 'مبتدی');
        }
    }

    if (!$errors) {
        $payload = [
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'national_id' => $data['national_id'] !== '' ? $data['national_id'] : null,
            'gender' => $data['gender'],
            'birth_date' => $birthDate,
            'phone' => $data['phone'] !== '' ? $data['phone'] : null,
            'guardian_name' => $data['guardian_name'] !== '' ? $data['guardian_name'] : null,
            'guardian_phone' => $data['guardian_phone'] !== '' ? $data['guardian_phone'] : null,
            'address' => $data['address'] !== '' ? $data['address'] : null,
            'blood_type' => $data['blood_type'] !== '' ? $data['blood_type'] : null,
            'height' => $height,
            'weight' => $weight,
            'medical_notes' => $data['medical_notes'] !== '' ? $data['medical_notes'] : null,
            'photo' => $photo,
            'status' => $data['status'],
            'join_date' => $joinDate,
            'notes' => $data['notes'] !== '' ? $data['notes'] : null,
        ];

        if ($isEdit) {
            db_update('athletes', $payload, 'id = ?', [$id]);
            $athleteId = $id;
            flash_success('اطلاعات ورزشکار با موفقیت به‌روزرسانی شد.');
        } else {
            $payload['created_at'] = now_iso();
            $athleteId = db_insert('athletes', $payload);
            flash_success('ورزشکار جدید ثبت شد. اکنون می‌توانید او را در کلاس‌ها ثبت‌نام کنید.');
        }

        // همگام‌سازی رشته‌های ورزشی
        $existing = [];
        foreach (db_all('SELECT * FROM athlete_sports WHERE athlete_id = ?', [$athleteId]) as $row) {
            $existing[(int) $row['sport_id']] = $row;
        }
        foreach ($selectedSports as $sportId => $level) {
            if (isset($existing[$sportId])) {
                if ($existing[$sportId]['level'] !== $level) {
                    db_update('athlete_sports', ['level' => $level], 'id = ?', [$existing[$sportId]['id']]);
                }
            } else {
                db_insert('athlete_sports', [
                    'athlete_id' => $athleteId,
                    'sport_id' => $sportId,
                    'level' => $level,
                    'started_at' => date('Y-m-d'),
                ]);
            }
        }
        foreach ($existing as $sportId => $row) {
            if (!isset($selectedSports[$sportId])) {
                db_delete('athlete_sports', 'id = ?', [$row['id']]);
            }
        }

        redirect(url('athlete_view', ['id' => $athleteId]));
    }
}

// مقدار انتخابی رشته‌ها پس از ارسال فرم نامعتبر
if (is_post()) {
    $currentSports = [];
    foreach ((array) post('sports', []) as $sportId) {
        $levels = (array) post('sport_level', []);
        $currentSports[(int) $sportId] = (string) ($levels[(int) $sportId] ?? 'مبتدی');
    }
    $pageTitle = 'ویرایش ورزشکار';
}

$pageSubtitle = $isEdit ? 'اطلاعات پرونده ورزشکار را ویرایش کنید.' : 'پرونده جدید برای یک ورزشکار ایجاد کنید.';
?>

<?php if ($errors): ?>
    <div class="flash flash-error">
        <?= icon('alert') ?>
        <div>
            <strong>لطفاً خطاهای زیر را برطرف کنید:</strong>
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
    <input type="hidden" name="id" value="<?= (int) $id ?>">

    <div class="form-section">
        <div class="form-section-title"><?= icon('athlete') ?> اطلاعات فردی</div>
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
                <input type="text" name="national_id" value="<?= e($data['national_id']) ?>" maxlength="20" inputmode="numeric" placeholder="۱۰ رقم">
            </label>
            <label class="field">
                <span class="field-label">جنسیت</span>
                <select name="gender">
                    <option value="male"<?= selected($data['gender'], 'male') ?>>آقا</option>
                    <option value="female"<?= selected($data['gender'], 'female') ?>>خانم</option>
                </select>
            </label>
            <label class="field">
                <span class="field-label">تاریخ تولد (شمسی)</span>
                <span class="input-wrap">
                    <?= icon('calendar') ?>
                    <input type="text" name="birth_date" value="<?= e($data['birth_date']) ?>" data-jalali placeholder="۱۳۹۰/۰۵/۱۲" inputmode="numeric">
                </span>
                <span class="field-hint">مثال: ۱۳۸۵/۰۴/۲۱ — خالی بگذارید اگر نامشخص است.</span>
            </label>
            <label class="field">
                <span class="field-label">شماره تماس</span>
                <span class="input-wrap">
                    <?= icon('phone') ?>
                    <input type="tel" name="phone" value="<?= e($data['phone']) ?>" placeholder="۰۹۱۲۳۴۵۶۷۸۹" inputmode="numeric">
                </span>
            </label>
            <label class="field">
                <span class="field-label">وضعیت عضویت</span>
                <select name="status">
                    <option value="active"<?= selected($data['status'], 'active') ?>>فعال</option>
                    <option value="trial"<?= selected($data['status'], 'trial') ?>>آزمایشی</option>
                    <option value="inactive"<?= selected($data['status'], 'inactive') ?>>غیرفعال</option>
                    <option value="suspended"<?= selected($data['status'], 'suspended') ?>>تعلیق</option>
                </select>
            </label>
            <label class="field">
                <span class="field-label">تاریخ عضویت (شمسی)</span>
                <span class="input-wrap">
                    <?= icon('calendar') ?>
                    <input type="text" name="join_date" value="<?= e($data['join_date']) ?>" data-jalali placeholder="۱۴۰۴/۰۹/۱۰" inputmode="numeric">
                </span>
            </label>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('user') ?> ولی / تماس اضطراری</div>
        <div class="form-grid">
            <label class="field">
                <span class="field-label">نام ولی یا شخص رابط</span>
                <input type="text" name="guardian_name" value="<?= e($data['guardian_name']) ?>" maxlength="120">
            </label>
            <label class="field">
                <span class="field-label">تلفن ولی / تماس اضطراری</span>
                <span class="input-wrap">
                    <?= icon('phone') ?>
                    <input type="tel" name="guardian_phone" value="<?= e($data['guardian_phone']) ?>" inputmode="numeric">
                </span>
            </label>
            <label class="field span-2">
                <span class="field-label">آدرس</span>
                <textarea name="address" rows="2" placeholder="آدرس محل سکونت"><?= e($data['address']) ?></textarea>
            </label>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('heart') ?> اطلاعات جسمانی و پزشکی</div>
        <div class="form-grid form-grid-3">
            <label class="field">
                <span class="field-label">قد (سانتی‌متر)</span>
                <input type="text" name="height" value="<?= e($data['height']) ?>" inputmode="decimal" placeholder="۱۷۵">
            </label>
            <label class="field">
                <span class="field-label">وزن (کیلوگرم)</span>
                <input type="text" name="weight" value="<?= e($data['weight']) ?>" inputmode="decimal" placeholder="۷۲">
            </label>
            <label class="field">
                <span class="field-label">گروه خونی</span>
                <select name="blood_type">
                    <option value="">نامشخص</option>
                    <?php foreach (blood_types() as $bt): ?>
                        <option value="<?= e($bt) ?>"<?= selected($data['blood_type'], $bt) ?>><?= e($bt) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field span-3">
                <span class="field-label">سابقه پزشکی / محدودیت‌ها</span>
                <textarea name="medical_notes" rows="2" placeholder="آسیب‌دیدگی قبلی، بیماری خاص، حساسیت دارویی..."><?= e($data['medical_notes']) ?></textarea>
            </label>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('sports') ?> رشته‌های ورزشی</div>
        <?php if (!$sportsList): ?>
            <div class="note note-warning">
                <?= icon('alert') ?>
                <span>هنوز رشته ورزشی ثبت نشده است. ابتدا از بخش <a href="<?= e(url('sports')) ?>">رشته‌های ورزشی</a> رشته‌ها را اضافه کنید.</span>
            </div>
        <?php else: ?>
            <div class="stack">
                <?php foreach ($sportsList as $s): ?>
                    <?php $checked = array_key_exists((int) $s['id'], $currentSports); ?>
                    <div class="flex flex-wrap">
                        <label class="check<?= $checked ? ' checked' : '' ?>">
                            <input type="checkbox" name="sports[]" value="<?= (int) $s['id'] ?>"<?= checked($checked) ?>>
                            <span class="dot" style="width:9px;height:9px;border-radius:50%;background:<?= e($s['color']) ?>"></span>
                            <?= e($s['name']) ?>
                        </label>
                        <div class="field" style="width:170px">
                            <select name="sport_level[<?= (int) $s['id'] ?>]" aria-label="سطح در <?= e($s['name']) ?>">
                                <?php foreach (athlete_levels() as $levelKey => $levelLabel): ?>
                                    <option value="<?= e($levelKey) ?>"<?= selected($currentSports[(int) $s['id']] ?? 'مبتدی', $levelKey) ?>><?= e($levelLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('image') ?> تصویر و یادداشت</div>
        <div class="form-grid">
            <div class="field">
                <span class="field-label">تصویر ورزشکار</span>
                <div class="file-input">
                    <span class="file-preview" id="photoPreview">
                        <?php if (!empty($athlete['photo'])): ?>
                            <img src="storage/uploads/<?= e($athlete['photo']) ?>" alt="">
                        <?php else: ?>
                            <?= icon('image') ?>
                        <?php endif; ?>
                    </span>
                    <div>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="#photoPreview">
                        <div class="field-hint">حداکثر ۳ مگابایت — JPG، PNG یا WEBP</div>
                        <?php if (!empty($athlete['photo'])): ?>
                            <label class="check mt-1">
                                <input type="checkbox" name="remove_photo" value="1">
                                حذف تصویر فعلی
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <label class="field">
                <span class="field-label">یادداشت داخلی</span>
                <textarea name="notes" rows="4" placeholder="توضیحات اضافه درباره این ورزشکار..."><?= e($data['notes']) ?></textarea>
            </label>
        </div>
    </div>

    <div class="form-actions">
        <?php if ($isEdit): ?>
            <a class="btn btn-outline" href="<?= e(url('athlete_view', ['id' => $id])) ?>">انصراف</a>
        <?php else: ?>
            <a class="btn btn-outline" href="<?= e(url('athletes')) ?>">انصراف</a>
        <?php endif; ?>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isEdit ? 'ذخیره تغییرات' : 'ثبت ورزشکار' ?></button>
    </div>
</form>
