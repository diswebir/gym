<?php
/**
 * ثبت و ویرایش کلاس
 */
require_login();
require_cap('edit');

$id = int_get('id') ?: int_post('id');
$isEdit = $id > 0;
$class = $isEdit ? db_one('SELECT * FROM classes WHERE id = ?', [$id]) : null;
if ($isEdit && !$class) {
    flash_error('کلاس مورد نظر پیدا نشد.');
    redirect(url('classes'));
}

$sportsList = db_all('SELECT * FROM sports WHERE active = 1 ORDER BY name');
$coachesList = db_all('SELECT * FROM coaches WHERE active = 1 ORDER BY last_name');

$data = [
    'name' => $class['name'] ?? '',
    'sport_id' => $class['sport_id'] ?? (int_get('sport') ?: ''),
    'coach_id' => $class['coach_id'] ?? (int_get('coach_id') ?: ''),
    'room' => $class['room'] ?? '',
    'days' => days_array($class['days'] ?? []),
    'start_time' => $class['start_time'] ?? '18:00',
    'end_time' => $class['end_time'] ?? '19:30',
    'capacity' => $class['capacity'] ?? 20,
    'fee' => $class['fee'] ?? '',
    'level' => $class['level'] ?? 'همه سطوح',
    'start_date' => jdate_input($class['start_date'] ?? ''),
    'end_date' => jdate_input($class['end_date'] ?? ''),
    'active' => $class['active'] ?? 1,
    'notes' => $class['notes'] ?? '',
];
$errors = [];
$pageTitle = $isEdit ? 'ویرایش کلاس: ' . $class['name'] : 'کلاس جدید';

if (is_post()) {
    csrf_check();
    $data = [
        'name' => trim((string) post('name')),
        'sport_id' => int_post('sport_id'),
        'coach_id' => int_post('coach_id'),
        'room' => trim((string) post('room')),
        'days' => array_values(array_filter(array_map('intval', (array) post('days', [])))),
        'start_time' => trim((string) post('start_time')),
        'end_time' => trim((string) post('end_time')),
        'capacity' => int_post('capacity'),
        'fee' => trim(en_digits((string) post('fee'))),
        'level' => (string) post('level'),
        'start_date' => trim((string) post('start_date')),
        'end_date' => trim((string) post('end_date')),
        'active' => post('active') === '1' ? 1 : 0,
        'notes' => trim((string) post('notes')),
    ];

    if ($data['name'] === '') {
        $errors[] = 'نام کلاس را وارد کنید.';
    }
    if ($data['capacity'] < 1 || $data['capacity'] > 500) {
        $errors[] = 'ظرفیت کلاس باید بین ۱ تا ۵۰۰ نفر باشد.';
    }
    foreach (['start_time', 'end_time'] as $timeField) {
        if (!preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $data[$timeField])) {
            $errors[] = 'ساعت شروع و پایان باید به شکل ۱۸:۳۰ وارد شود.';
            break;
        }
    }
    if ($data['start_time'] && $data['end_time'] && $data['end_time'] <= $data['start_time']) {
        $errors[] = 'ساعت پایان باید بعد از ساعت شروع باشد.';
    }
    if (!$data['days']) {
        $errors[] = 'حداقل یک روز برگزاری را انتخاب کنید.';
    }
    $startDate = parse_date_input($data['start_date']);
    $endDate = parse_date_input($data['end_date']);
    if ($startDate === false) {
        $errors[] = 'تاریخ شروع کلاس نامعتبر است.';
    }
    if ($endDate === false) {
        $errors[] = 'تاریخ پایان کلاس نامعتبر است.';
    }
    if ($startDate && $endDate && $endDate < $startDate) {
        $errors[] = 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.';
    }

    if (!$errors) {
        $payload = [
            'name' => $data['name'],
            'sport_id' => $data['sport_id'] > 0 ? $data['sport_id'] : null,
            'coach_id' => $data['coach_id'] > 0 ? $data['coach_id'] : null,
            'room' => $data['room'] !== '' ? $data['room'] : null,
            'days' => implode(',', $data['days']),
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'capacity' => $data['capacity'],
            'fee' => num_or_null($data['fee']) !== null ? num_or_null($data['fee']) : 0,
            'level' => $data['level'] !== '' ? $data['level'] : null,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'active' => $data['active'],
            'notes' => $data['notes'] !== '' ? $data['notes'] : null,
        ];
        if ($isEdit) {
            db_update('classes', $payload, 'id = ?', [$id]);
            flash_success('اطلاعات کلاس به‌روزرسانی شد.');
            redirect(url('class_view', ['id' => $id]));
        }
        $payload['created_at'] = now_iso();
        $newId = db_insert('classes', $payload);
        flash_success('کلاس جدید ایجاد شد. اکنون می‌توانید ورزشکاران را در آن ثبت‌نام کنید.');
        redirect(url('class_view', ['id' => $newId]));
    }
}

$pageSubtitle = $isEdit ? 'برنامه و مشخصات کلاس را اصلاح کنید.' : 'یک کلاس جدید با برنامه هفتگی مشخص تعریف کنید.';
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

<form method="post" class="card">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) ($id ?? 0) ?>">
    <div class="form-section">
        <div class="form-section-title"><?= icon('classes') ?> مشخصات کلاس</div>
        <div class="form-grid">
            <label class="field">
                <span class="field-label">نام کلاس <span class="req">*</span></span>
                <input type="text" name="name" value="<?= e($data['name']) ?>" required maxlength="120" placeholder="مثلاً بدنسازی بانوان - سطح متوسط" autofocus>
            </label>
            <label class="field">
                <span class="field-label">رشته ورزشی</span>
                <select name="sport_id">
                    <option value="">— انتخاب رشته —</option>
                    <?php foreach ($sportsList as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= selected($data['sport_id'], $s['id']) ?>><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span class="field-label">مربی</span>
                <select name="coach_id">
                    <option value="">— بدون مربی —</option>
                    <?php foreach ($coachesList as $co): ?>
                        <option value="<?= (int) $co['id'] ?>"<?= selected($data['coach_id'], $co['id']) ?>><?= e(full_name($co)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span class="field-label">سالن / محل برگزاری</span>
                <input type="text" name="room" value="<?= e($data['room']) ?>" maxlength="80" placeholder="سالن شماره ۱">
            </label>
            <label class="field">
                <span class="field-label">سطح کلاس</span>
                <select name="level">
                    <?php foreach (class_levels() as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= selected($data['level'], $key) ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="field">
                <span class="field-label">ظرفیت (نفر) <span class="req">*</span></span>
                <input type="number" name="capacity" value="<?= e($data['capacity']) ?>" min="1" max="500" required>
            </label>
            <label class="field">
                <span class="field-label">شهریه ماهانه (<?= e(setting('currency', 'تومان')) ?>)</span>
                <input type="text" name="fee" value="<?= e($data['fee']) ?>" inputmode="numeric" placeholder="۱۲۰۰۰۰۰">
            </label>
            <div class="field">
                <span class="field-label">وضعیت</span>
                <select name="active">
                    <option value="1"<?= selected((int) $data['active'], 1) ?>>فعال (قابل ثبت‌نام)</option>
                    <option value="0"<?= selected((int) $data['active'], 0) ?>>غیرفعال</option>
                </select>
            </div>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('calendar') ?> برنامه هفتگی</div>
        <div class="field mb-2">
            <span class="field-label">روزهای برگزاری <span class="req">*</span></span>
            <div class="check-grid">
                <?php foreach (persian_weekdays() as $dayNum => $dayName): ?>
                    <label class="check<?= in_array($dayNum, $data['days'], true) ? ' checked' : '' ?>">
                        <input type="checkbox" name="days[]" value="<?= (int) $dayNum ?>"<?= checked(in_array($dayNum, $data['days'], true)) ?>>
                        <?= e($dayName) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="form-grid form-grid-3">
            <label class="field">
                <span class="field-label">ساعت شروع <span class="req">*</span></span>
                <input type="time" name="start_time" value="<?= e(substr((string) $data['start_time'], 0, 5)) ?>" required dir="ltr">
            </label>
            <label class="field">
                <span class="field-label">ساعت پایان <span class="req">*</span></span>
                <input type="time" name="end_time" value="<?= e(substr((string) $data['end_time'], 0, 5)) ?>" required dir="ltr">
            </label>
            <div></div>
            <label class="field">
                <span class="field-label">تاریخ شروع دوره (شمسی)</span>
                <input type="text" name="start_date" value="<?= e($data['start_date']) ?>" data-jalali placeholder="۱۴۰۴/۰۹/۱۰">
            </label>
            <label class="field">
                <span class="field-label">تاریخ پایان دوره (شمسی)</span>
                <input type="text" name="end_date" value="<?= e($data['end_date']) ?>" data-jalali placeholder="۱۴۰۵/۰۳/۱۰">
            </label>
        </div>
    </div>

    <div class="form-section">
        <div class="form-section-title"><?= icon('file') ?> یادداشت</div>
        <label class="field">
            <span class="field-label">توضیحات کلاس</span>
            <textarea name="notes" rows="3" placeholder="لوازم مورد نیاز، نکات مهم، شرایط ثبت‌نام..."><?= e($data['notes']) ?></textarea>
        </label>
    </div>

    <div class="form-actions">
        <a class="btn btn-outline" href="<?= e($isEdit ? url('class_view', ['id' => $id]) : url('classes')) ?>">انصراف</a>
        <button class="btn btn-primary" type="submit"><?= icon('check') ?> <?= $isEdit ? 'ذخیره تغییرات' : 'ایجاد کلاس' ?></button>
    </div>
</form>
