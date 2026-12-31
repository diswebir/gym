<?php
/**
 * پرونده ورزشکار
 */
require_login();

$id = int_get('id');
$athlete = db_one('SELECT * FROM athletes WHERE id = ?', [$id]);
if (!$athlete) {
    flash_error('ورزشکار مورد نظر پیدا نشد.');
    redirect(url('athletes'));
}
if (!can_access_athlete($id) && !is_staff() && !is_admin()) {
    deny('این ورزشکار در کلاس‌های شما ثبت‌نام نکرده است.');
}

$tab = (string) get('tab', 'overview');
if (!in_array($tab, ['overview', 'enrollments', 'progress', 'attendance', 'payments'], true)) {
    $tab = 'overview';
}
if ($tab === 'payments' && !has_cap('finance')) {
    $tab = 'overview';
}

/* ------------------------------ عملیات ------------------------------ */
if (is_post()) {
    csrf_check();
    $action = (string) post('action');

    if ($action === 'enroll') {
        require_cap('edit');
        $classId = int_post('class_id');
        $class = db_one('SELECT * FROM classes WHERE id = ?', [$classId]);
        if (!$class) {
            flash_error('کلاس انتخاب‌شده معتبر نیست.');
            redirect(url('athlete_view', ['id' => $id, 'tab' => 'enrollments']));
        }
        $exists = db_val('SELECT id FROM enrollments WHERE athlete_id = ? AND class_id = ?', [$id, $classId]);
        if ($exists) {
            flash_error('این ورزشکار قبلاً در این کلاس ثبت‌نام شده است.');
            redirect(url('athlete_view', ['id' => $id, 'tab' => 'enrollments']));
        }
        $startDate = parse_date_input(post('start_date'));
        if ($startDate === false || $startDate === null) {
            $startDate = date('Y-m-d');
        }
        $endDate = parse_date_input(post('end_date'));
        if ($endDate === false || $endDate === null) {
            $endDate = date('Y-m-d', strtotime($startDate . ' +1 month'));
        }
        $fee = num_or_null(post('fee'));
        $discount = num_or_null(post('discount'));
        db_insert('enrollments', [
            'athlete_id' => $id,
            'class_id' => $classId,
            'status' => 'active',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'fee' => $fee !== null ? $fee : (float) $class['fee'],
            'discount' => $discount !== null ? $discount : 0,
            'paid' => 0,
            'notes' => trim((string) post('notes')) ?: null,
            'created_at' => now_iso(),
        ]);
        // افزودن رشته کلاس به رشته‌های ورزشکار در صورت نبود
        $sportId = (int) $class['sport_id'];
        if ($sportId > 0 && !db_val('SELECT id FROM athlete_sports WHERE athlete_id = ? AND sport_id = ?', [$id, $sportId])) {
            db_insert('athlete_sports', ['athlete_id' => $id, 'sport_id' => $sportId, 'level' => 'مبتدی', 'started_at' => date('Y-m-d')]);
        }
        flash_success('ثبت‌نام در کلاس «' . $class['name'] . '» انجام شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'enrollments']));
    }

    if ($action === 'cancel_enrollment') {
        require_cap('edit');
        $enrollmentId = int_post('enrollment_id');
        db_update('enrollments', ['status' => 'cancelled'], 'id = ? AND athlete_id = ?', [$enrollmentId, $id]);
        flash_success('ثبت‌نام لغو شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'enrollments']));
    }

    if ($action === 'delete_enrollment') {
        require_cap('delete');
        db_delete('enrollments', 'id = ? AND athlete_id = ?', [int_post('enrollment_id'), $id]);
        flash_success('ثبت‌نام حذف شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'enrollments']));
    }

    if ($action === 'add_progress') {
        require_cap('progress');
        $pdate = parse_date_input(post('pdate'));
        if ($pdate === false || $pdate === null) {
            flash_error('تاریخ ثبت پیشرفت نامعتبر است.');
            redirect(url('athlete_view', ['id' => $id, 'tab' => 'progress']));
        }
        db_insert('progress', [
            'athlete_id' => $id,
            'sport_id' => int_post('sport_id') ?: null,
            'class_id' => int_post('class_id') ?: null,
            'coach_id' => coach_scope() ?: (int_post('coach_id') ?: null),
            'pdate' => $pdate,
            'weight' => num_or_null(post('weight')),
            'body_fat' => num_or_null(post('body_fat')),
            'height' => num_or_null(post('height')),
            'endurance' => post('endurance') !== '' ? max(0, min(100, int_post('endurance'))) : null,
            'strength' => post('strength') !== '' ? max(0, min(100, int_post('strength'))) : null,
            'flexibility' => post('flexibility') !== '' ? max(0, min(100, int_post('flexibility'))) : null,
            'score' => post('score') !== '' ? max(0, min(100, int_post('score'))) : null,
            'notes' => trim((string) post('notes')) ?: null,
            'created_at' => now_iso(),
        ]);
        if (num_or_null(post('weight')) !== null) {
            db_update('athletes', ['weight' => num_or_null(post('weight'))], 'id = ?', [$id]);
        }
        flash_success('رکورد پیشرفت ثبت شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'progress']));
    }

    if ($action === 'delete_progress') {
        require_cap('delete');
        db_delete('progress', 'id = ? AND athlete_id = ?', [int_post('progress_id'), $id]);
        flash_success('رکورد پیشرفت حذف شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'progress']));
    }

    if ($action === 'add_payment') {
        require_cap('finance');
        $amount = num_or_null(post('amount'));
        if ($amount === null || $amount <= 0) {
            flash_error('مبلغ پرداخت باید بزرگ‌تر از صفر باشد.');
            redirect(url('athlete_view', ['id' => $id, 'tab' => 'payments']));
        }
        $paidAt = parse_date_input(post('paid_at'));
        if ($paidAt === false || $paidAt === null) {
            $paidAt = date('Y-m-d');
        }
        $enrollmentId = int_post('enrollment_id') ?: null;
        db_insert('payments', [
            'athlete_id' => $id,
            'enrollment_id' => $enrollmentId,
            'amount' => $amount,
            'method' => in_array(post('method'), array_keys(payment_methods()), true) ? post('method') : 'cash',
            'ptype' => array_key_exists((string) post('ptype'), payment_types()) ? post('ptype') : 'monthly',
            'paid_at' => $paidAt,
            'note' => trim((string) post('note')) ?: null,
            'created_at' => now_iso(),
        ]);
        if ($enrollmentId) {
            db_exec('UPDATE enrollments SET paid = paid + ? WHERE id = ? AND athlete_id = ?', [$amount, $enrollmentId, $id]);
        }
        flash_success('پرداخت ثبت شد.');
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'payments']));
    }

    if ($action === 'delete_payment') {
        require_cap('finance');
        $payment = db_one('SELECT * FROM payments WHERE id = ? AND athlete_id = ?', [int_post('payment_id'), $id]);
        if ($payment) {
            db_delete('payments', 'id = ?', [$payment['id']]);
            if ($payment['enrollment_id']) {
                db_exec('UPDATE enrollments SET paid = CASE WHEN paid - ? > 0 THEN paid - ? ELSE 0 END WHERE id = ?', [$payment['amount'], $payment['amount'], $payment['enrollment_id']]);
            }
            flash_success('پرداخت حذف شد.');
        }
        redirect(url('athlete_view', ['id' => $id, 'tab' => 'payments']));
    }
}

/* ------------------------------ داده‌ها ------------------------------ */
$sports = db_all('SELECT s.*, x.level, x.started_at FROM athlete_sports x INNER JOIN sports s ON s.id = x.sport_id WHERE x.athlete_id = ? ORDER BY s.name', [$id]);

$enrollments = db_all(
    'SELECT e.*, c.name AS class_name, c.days, c.start_time, c.end_time, c.capacity, c.sport_id,
            s.name AS sport_name, co.first_name AS coach_first, co.last_name AS coach_last
     FROM enrollments e
     INNER JOIN classes c ON c.id = e.class_id
     LEFT JOIN sports s ON s.id = c.sport_id
     LEFT JOIN coaches co ON co.id = c.coach_id
     WHERE e.athlete_id = ? ORDER BY (e.status = ?) DESC, e.id DESC',
    [$id, 'active']
);

$availableClasses = db_all('SELECT c.*, s.name AS sport_name FROM classes c LEFT JOIN sports s ON s.id = c.sport_id WHERE c.active = 1 ORDER BY c.name');
$enrolledClassIds = array_map(static function ($e) {
    return (int) $e['class_id'];
}, $enrollments);

$progressRows = db_all(
    'SELECT p.*, s.name AS sport_name, c.name AS class_name, co.first_name AS coach_first, co.last_name AS coach_last
     FROM progress p
     LEFT JOIN sports s ON s.id = p.sport_id
     LEFT JOIN classes c ON c.id = p.class_id
     LEFT JOIN coaches co ON co.id = p.coach_id
     WHERE p.athlete_id = ? ORDER BY p.pdate ASC, p.id ASC',
    [$id]
);

$attendanceRows = db_all(
    'SELECT a.*, c.name AS class_name FROM attendance a INNER JOIN classes c ON c.id = a.class_id
     WHERE a.athlete_id = ? ORDER BY a.session_date DESC, a.id DESC LIMIT 40',
    [$id]
);
$attStats = db_one(
    "SELECT COUNT(*) AS total,
            SUM(CASE WHEN status IN ('present','late') THEN 1 ELSE 0 END) AS present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent
     FROM attendance WHERE athlete_id = ?",
    [$id]
);
$attRate = $attStats && (int) $attStats['total'] > 0 ? ((float) $attStats['present'] / (float) $attStats['total']) * 100 : 0;

$paymentsRows = db_all(
    'SELECT p.*, c.name AS class_name FROM payments p LEFT JOIN enrollments e ON e.id = p.enrollment_id LEFT JOIN classes c ON c.id = e.class_id
     WHERE p.athlete_id = ? ORDER BY p.paid_at DESC, p.id DESC',
    [$id]
);
$totalPaid = 0.0;
foreach ($paymentsRows as $p) {
    $totalPaid += (float) $p['amount'];
}
$totalFee = 0.0;
$totalDiscount = 0.0;
$totalSettled = 0.0;
foreach ($enrollments as $e) {
    if ($e['status'] === 'cancelled') {
        continue;
    }
    $totalFee += (float) $e['fee'];
    $totalDiscount += (float) $e['discount'];
    $totalSettled += (float) $e['paid'];
}
$debt = max(0, $totalFee - $totalDiscount - $totalSettled);

$lastProgress = $progressRows ? end($progressRows) : null;
$firstProgress = $progressRows ? $progressRows[0] : null;

$scoreSeries = [];
$weightSeries = [];
foreach ($progressRows as $p) {
    $label = jdate($p['pdate'], false, false);
    if ($p['score'] !== null) {
        $scoreSeries[] = ['label' => $label, 'value' => (int) $p['score']];
    }
    if ($p['weight'] !== null) {
        $weightSeries[] = ['label' => $label, 'value' => (float) $p['weight']];
    }
}

$pageTitle = 'پرونده ' . full_name($athlete);
$pageSubtitle = 'اطلاعات کامل، سوابق کلاس‌ها و روند پیشرفت';
$pageActions = (has_cap('edit') ? '<a class="btn btn-outline btn-sm" href="' . e(url('athlete_edit', ['id' => $id])) . '">' . icon('edit') . ' ویرایش</a>' : '')
    . '<button class="btn btn-outline btn-sm" type="button" data-print>' . icon('printer') . ' چاپ</button>';
?>

<div class="profile-hero mb-2">
    <?= avatar($athlete, 'xl') ?>
    <div class="profile-main">
        <h2><?= e(full_name($athlete)) ?></h2>
        <div class="profile-meta">
            <?= athlete_status_badge($athlete['status']) ?>
            <?php if ($athlete['gender'] === 'female'): ?>
                <?= badge('خانم', 'violet') ?>
            <?php endif; ?>
            <?php if ($athlete['birth_date']): ?>
                <?= badge(age_from_birth($athlete['birth_date']) . ' · ' . jdate_long($athlete['birth_date']), 'muted') ?>
            <?php endif; ?>
            <?php foreach ($sports as $sp): ?>
                <span class="chip"><span class="dot" style="background:<?= e($sp['color']) ?>"></span><?= e($sp['name']) ?> · <?= e($sp['level'] ?: '—') ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="profile-actions">
        <a class="btn btn-soft btn-sm" href="<?= e(url('progress', ['athlete_id' => $id])) ?>"><?= icon('progress') ?> ثبت پیشرفت</a>
        <?php if (has_cap('edit')): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'enrollments'])) ?>"><?= icon('plus') ?> ثبت‌نام کلاس</a>
        <?php endif; ?>
    </div>
</div>

<div class="mini-stats mb-2">
    <div class="mini-stat">
        <strong><?= fa_num(count($enrollments)) ?></strong>
        <span>کلاس ثبت‌شده</span>
    </div>
    <div class="mini-stat">
        <strong><?= fa_num($attRate, 0) ?>٪</strong>
        <span>نرخ حضور</span>
    </div>
    <div class="mini-stat">
        <strong><?= fa_num((int) ($attStats['total'] ?? 0)) ?></strong>
        <span>جلسه ثبت‌شده</span>
    </div>
    <div class="mini-stat">
        <strong><?= $lastProgress && $lastProgress['score'] !== null ? fa_num($lastProgress['score']) : '—' ?></strong>
        <span>آخرین امتیاز</span>
    </div>
    <div class="mini-stat">
        <strong><?= money($totalPaid, false) ?></strong>
        <span>مجموع پرداخت</span>
    </div>
    <div class="mini-stat">
        <strong style="color:<?= $debt > 0 ? 'var(--danger)' : 'var(--emerald-dark)' ?>"><?= money($debt, false) ?></strong>
        <span>بدهی</span>
    </div>
</div>

<div class="card">
    <div class="tabs">
        <a class="<?= $tab === 'overview' ? 'active' : '' ?>" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'overview'])) ?>"><?= icon('user') ?> اطلاعات</a>
        <a class="<?= $tab === 'enrollments' ? 'active' : '' ?>" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'enrollments'])) ?>"><?= icon('enroll') ?> کلاس‌ها (<?= fa_num(count($enrollments)) ?>)</a>
        <a class="<?= $tab === 'progress' ? 'active' : '' ?>" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'progress'])) ?>"><?= icon('progress') ?> پیشرفت (<?= fa_num(count($progressRows)) ?>)</a>
        <a class="<?= $tab === 'attendance' ? 'active' : '' ?>" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'attendance'])) ?>"><?= icon('attendance') ?> حضور</a>
        <?php if (has_cap('finance')): ?>
            <a class="<?= $tab === 'payments' ? 'active' : '' ?>" href="<?= e(url('athlete_view', ['id' => $id, 'tab' => 'payments'])) ?>"><?= icon('payments') ?> مالی</a>
        <?php endif; ?>
    </div>

    <?php if ($tab === 'overview'): ?>
        <div class="grid grid-sidebar">
            <div class="card-body">
                <div class="form-section-title"><?= icon('user') ?> مشخصات فردی</div>
                <dl class="dl">
                    <div class="dl-item"><dt>نام و نام خانوادگی</dt><dd><?= e(full_name($athlete)) ?></dd></div>
                    <div class="dl-item"><dt>کد ملی</dt><dd class="mono"><?= e(fa_digits($athlete['national_id'] ?: '—')) ?></dd></div>
                    <div class="dl-item"><dt>تلفن همراه</dt><dd class="mono"><?= e(fa_digits($athlete['phone'] ?: '—')) ?></dd></div>
                    <div class="dl-item"><dt>تاریخ عضویت</dt><dd><?= e(jdate_long($athlete['join_date'] ?: $athlete['created_at'])) ?></dd></div>
                    <div class="dl-item"><dt>ولی / تماس اضطراری</dt><dd><?= e($athlete['guardian_name'] ?: '—') ?></dd></div>
                    <div class="dl-item"><dt>تلفن اضطراری</dt><dd class="mono"><?= e(fa_digits($athlete['guardian_phone'] ?: '—')) ?></dd></div>
                    <div class="dl-item"><dt>قد / وزن</dt><dd><?= $athlete['height'] ? fa_num($athlete['height'], 0) . ' سانتی‌متر' : '—' ?> / <?= $athlete['weight'] ? fa_num($athlete['weight'], 1) . ' کیلوگرم' : '—' ?></dd></div>
                    <div class="dl-item"><dt>گروه خونی</dt><dd><?= e($athlete['blood_type'] ?: '—') ?></dd></div>
                    <div class="dl-item" style="grid-column:1/-1"><dt>آدرس</dt><dd style="font-weight:500"><?= e($athlete['address'] ?: '—') ?></dd></div>
                </dl>

                <?php if ($athlete['medical_notes']): ?>
                    <div class="note note-warning mt-2">
                        <?= icon('alert') ?>
                        <div><strong>سابقه پزشکی:</strong><br><?= nl2br(e($athlete['medical_notes'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($athlete['notes']): ?>
                    <div class="note mt-2">
                        <?= icon('info') ?>
                        <div><strong>یادداشت:</strong><br><?= nl2br(e($athlete['notes'])) ?></div>
                    </div>
                <?php endif; ?>

                <div class="divider"></div>
                <div class="form-section-title"><?= icon('sports') ?> رشته‌های ورزشی</div>
                <?php if (!$sports): ?>
                    <p class="muted small">این ورزشکار هنوز در رشته‌ای ثبت نشده است.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table table-compact">
                            <thead><tr><th>رشته</th><th>سطح</th><th>شروع</th></tr></thead>
                            <tbody>
                            <?php foreach ($sports as $sp): ?>
                                <tr>
                                    <td><span class="dot tag-dot" style="background:<?= e($sp['color']) ?>"></span><?= e($sp['name']) ?></td>
                                    <td><?= badge($sp['level'] ?: 'مبتدی', 'info') ?></td>
                                    <td><?= e($sp['started_at'] ? jdate_long($sp['started_at']) : '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <div class="form-section-title"><?= icon('progress') ?> روند پیشرفت</div>
                <?php if (!$progressRows): ?>
                    <div class="empty-state">
                        <?= icon('progress', 'icon-xl') ?>
                        <p>هنوز رکورد پیشرفتی ثبت نشده است.</p>
                        <a class="btn btn-soft btn-sm" href="<?= e(url('progress', ['athlete_id' => $id])) ?>">ثبت اولین رکورد</a>
                    </div>
                <?php else: ?>
                    <?= chart_line($scoreSeries ?: $weightSeries, ['color' => '#7c3aed']) ?>
                    <div class="divider"></div>
                    <dl class="dl">
                        <div class="dl-item"><dt>تعداد رکورد</dt><dd><?= fa_num(count($progressRows)) ?></dd></div>
                        <div class="dl-item"><dt>آخرین ثبت</dt><dd><?= e(jdate_long($lastProgress['pdate'])) ?></dd></div>
                        <div class="dl-item"><dt>تغییر وزن</dt><dd>
                            <?php if ($firstProgress && $lastProgress && $firstProgress['weight'] !== null && $lastProgress['weight'] !== null): ?>
                                <?php $diff = (float) $lastProgress['weight'] - (float) $firstProgress['weight']; ?>
                                <span style="color:<?= $diff > 0 ? '#b45309' : 'var(--emerald-dark)' ?>"><?= ($diff > 0 ? '+' : '') . fa_num($diff, 1) ?> کیلوگرم</span>
                            <?php else: ?>—<?php endif; ?>
                        </dd></div>
                        <div class="dl-item"><dt>آخرین امتیاز آمادگی</dt><dd><?= $lastProgress['score'] !== null ? fa_num($lastProgress['score']) . ' از ۱۰۰' : '—' ?></dd></div>
                    </dl>
                    <?php if ($lastProgress && $lastProgress['score'] !== null): ?>
                        <div class="progress-row mt-2">
                            <div class="between"><span>آمادگی جسمانی</span><strong><?= fa_num($lastProgress['score']) ?>٪</strong></div>
                            <div class="progress-bar"><span style="width:<?= max(0, min(100, (int) $lastProgress['score'])) ?>%"></span></div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($tab === 'enrollments'): ?>
        <div class="card-body">
            <?php if (has_cap('edit')): ?>
                <details class="mb-3">
                    <summary class="btn btn-soft btn-sm" style="display:inline-flex"><?= icon('plus') ?> ثبت‌نام در کلاس جدید</summary>
                    <form method="post" class="form-grid mt-2" style="padding:16px;border:1px solid var(--line);border-radius:14px;background:#fcfdfe">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="enroll">
                        <label class="field">
                            <span class="field-label">کلاس <span class="req">*</span></span>
                            <select name="class_id" required>
                                <option value="">انتخاب کلاس...</option>
                                <?php foreach ($availableClasses as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>"<?= in_array((int) $c['id'], $enrolledClassIds, true) ? ' disabled' : '' ?>>
                                        <?= e($c['name']) ?><?= $c['sport_name'] ? ' — ' . e($c['sport_name']) : '' ?><?= in_array((int) $c['id'], $enrolledClassIds, true) ? ' (قبلاً ثبت‌نام شده)' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="field-label">شهریه (<?= e(setting('currency', 'تومان')) ?>)</span>
                            <input type="text" name="fee" inputmode="numeric" placeholder="مثلاً ۱۲۰۰۰۰۰">
                        </label>
                        <label class="field">
                            <span class="field-label">تاریخ شروع (شمسی)</span>
                            <input type="text" name="start_date" data-jalali value="<?= e(jdate_input(date('Y-m-d'))) ?>" placeholder="۱۴۰۴/۰۹/۱۰">
                        </label>
                        <label class="field">
                            <span class="field-label">تاریخ پایان (شمسی)</span>
                            <input type="text" name="end_date" data-jalali value="<?= e(jdate_input(date('Y-m-d', strtotime('+1 month')))) ?>" placeholder="۱۴۰۵/۰۱/۱۰">
                        </label>
                        <label class="field span-2">
                            <span class="field-label">توضیحات</span>
                            <input type="text" name="notes" placeholder="اختیاری">
                        </label>
                        <div class="field span-2">
                            <button class="btn btn-primary" type="submit"><?= icon('check') ?> ثبت‌نام</button>
                        </div>
                    </form>
                </details>
            <?php endif; ?>

            <?php if (!$enrollments): ?>
                <div class="empty-state">
                    <?= icon('enroll', 'icon-xl') ?>
                    <h3>هنوز در هیچ کلاسی ثبت‌نام نشده است</h3>
                    <p>برای شروع، این ورزشکار را در یکی از کلاس‌های فعال باشگاه ثبت‌نام کنید.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                        <tr>
                            <th>کلاس</th>
                            <th>مربی</th>
                            <th class="hide-sm">بازه ثبت‌نام</th>
                            <th>شهریه</th>
                            <th>پرداخت‌شده</th>
                            <th>مانده</th>
                            <th>وضعیت</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($enrollments as $e): ?>
                            <?php $remain = max(0, (float) $e['fee'] - (float) $e['discount'] - (float) $e['paid']); ?>
                            <tr>
                                <td><strong><?= e($e['class_name']) ?></strong><br><span class="small muted"><?= e($e['sport_name'] ?: '—') ?></span></td>
                                <td><?= e(trim(($e['coach_first'] ?? '') . ' ' . ($e['coach_last'] ?? '')) ?: '—') ?></td>
                                <td class="hide-sm small">
                                    <?= e(jdate($e['start_date'])) ?><br>
                                    تا <?= e(jdate($e['end_date'])) ?>
                                    <?php if ($e['end_date'] && $e['status'] === 'active'): ?>
                                        <?php $days = days_until($e['end_date']); ?>
                                        <?= $days >= 0 && $days <= 10 ? badge(fa_num($days) . ' روز مانده', 'warning') : '' ?>
                                    <?php endif; ?>
                                </td>
                                <td class="num"><?= money($e['fee'], false) ?></td>
                                <td class="num"><?= money($e['paid'], false) ?></td>
                                <td class="num" style="<?= $remain > 0 ? 'color:var(--danger);font-weight:700' : 'color:var(--emerald-dark)' ?>"><?= money($remain, false) ?></td>
                                <td><?= enrollment_status_badge($e['status']) ?></td>
                                <td>
                                    <div class="actions">
                                        <a class="btn-icon" target="_blank" href="<?= e(url('class_view', ['id' => $e['class_id']])) ?>" title="کلاس"><?= icon('classes') ?></a>
                                        <?php if (has_cap('edit') && $e['status'] === 'active'): ?>
                                            <form method="post" data-confirm="ثبت‌نام این ورزشکار لغو شود؟">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="cancel_enrollment">
                                                <input type="hidden" name="enrollment_id" value="<?= (int) $e['id'] ?>">
                                                <button class="btn-icon" title="لغو ثبت‌نام" type="submit"><?= icon('close') ?></button>
                                            </form>
                                        <?php endif; ?>
                                        <?php if (has_cap('delete')): ?>
                                            <form method="post" data-confirm="این ثبت‌نام برای همیشه حذف شود؟">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_enrollment">
                                                <input type="hidden" name="enrollment_id" value="<?= (int) $e['id'] ?>">
                                                <button class="btn-icon danger" title="حذف" type="submit"><?= icon('trash') ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'progress'): ?>
        <div class="card-body">
            <?php if ($progressRows): ?>
                <div class="grid grid-2 mb-3">
                    <div>
                        <div class="form-section-title"><?= icon('target') ?> امتیاز آمادگی</div>
                        <?= chart_line($scoreSeries, ['color' => '#7c3aed']) ?>
                    </div>
                    <div>
                        <div class="form-section-title"><?= icon('scale') ?> وزن (کیلوگرم)</div>
                        <?= chart_line($weightSeries, ['color' => '#0fa968', 'zero_min' => false]) ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (has_cap('progress')): ?>
                <details class="mb-3">
                    <summary class="btn btn-primary btn-sm" style="display:inline-flex"><?= icon('plus') ?> ثبت رکورد پیشرفت جدید</summary>
                    <form method="post" class="form-grid form-grid-3 mt-2" style="padding:16px;border:1px solid var(--line);border-radius:14px;background:#fcfdfe">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add_progress">
                        <label class="field">
                            <span class="field-label">تاریخ (شمسی) <span class="req">*</span></span>
                            <input type="text" name="pdate" data-jalali value="<?= e(jdate_input(date('Y-m-d'))) ?>" required>
                        </label>
                        <label class="field">
                            <span class="field-label">رشته ورزشی</span>
                            <select name="sport_id">
                                <option value="">—</option>
                                <?php foreach ($sports as $sp): ?>
                                    <option value="<?= (int) $sp['id'] ?>"><?= e($sp['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="field-label">کلاس</span>
                            <select name="class_id">
                                <option value="">—</option>
                                <?php foreach ($enrollments as $e): ?>
                                    <option value="<?= (int) $e['class_id'] ?>"><?= e($e['class_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="field">
                            <span class="field-label">وزن (کیلوگرم)</span>
                            <input type="text" name="weight" inputmode="decimal" placeholder="۷۲٫۵">
                        </label>
                        <label class="field">
                            <span class="field-label">چربی بدن (٪)</span>
                            <input type="text" name="body_fat" inputmode="decimal" placeholder="۱۸">
                        </label>
                        <label class="field">
                            <span class="field-label">قد (سانتی‌متر)</span>
                            <input type="text" name="height" inputmode="decimal" placeholder="۱۷۵">
                        </label>
                        <label class="field">
                            <span class="field-label">استقامت (۰ تا ۱۰۰)</span>
                            <input type="number" name="endurance" min="0" max="100">
                        </label>
                        <label class="field">
                            <span class="field-label">قدرت (۰ تا ۱۰۰)</span>
                            <input type="number" name="strength" min="0" max="100">
                        </label>
                        <label class="field">
                            <span class="field-label">انعطاف (۰ تا ۱۰۰)</span>
                            <input type="number" name="flexibility" min="0" max="100">
                        </label>
                        <label class="field">
                            <span class="field-label">امتیاز کلی آمادگی (۰ تا ۱۰۰)</span>
                            <input type="number" name="score" min="0" max="100">
                        </label>
                        <label class="field span-2">
                            <span class="field-label">یادداشت مربی</span>
                            <input type="text" name="notes" placeholder="مثلاً: افزایش استقامت، اصلاح تکنیک...">
                        </label>
                        <div class="field span-3">
                            <button class="btn btn-primary" type="submit"><?= icon('check') ?> ذخیره رکورد</button>
                        </div>
                    </form>
                </details>
            <?php endif; ?>

            <?php if (!$progressRows): ?>
                <div class="empty-state">
                    <?= icon('progress', 'icon-xl') ?>
                    <h3>هنوز رکوردی ثبت نشده است</h3>
                    <p>با ثبت وزن، امتیاز آمادگی و یادداشت مربی، نمودار روند پیشرفت این ورزشکار ساخته می‌شود.</p>
                </div>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach (array_reverse($progressRows) as $p): ?>
                        <div class="timeline-item">
                            <div class="timeline-card">
                                <div class="timeline-head">
                                    <strong><?= e(jdate_long($p['pdate'])) ?></strong>
                                    <div class="flex">
                                        <?php if ($p['score'] !== null): ?>
                                            <?= badge('امتیاز: ' . fa_num($p['score']), 'violet') ?>
                                        <?php endif; ?>
                                        <?php if (has_cap('delete')): ?>
                                            <form method="post" data-confirm="این رکورد حذف شود؟">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_progress">
                                                <input type="hidden" name="progress_id" value="<?= (int) $p['id'] ?>">
                                                <button class="btn-icon danger" type="submit" title="حذف"><?= icon('trash') ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="timeline-meta">
                                    <?php if ($p['weight'] !== null): ?><span><?= icon('scale') ?> وزن: <?= fa_num($p['weight'], 1) ?> کیلوگرم</span><?php endif; ?>
                                    <?php if ($p['body_fat'] !== null): ?><span>چربی: <?= fa_num($p['body_fat'], 1) ?>٪</span><?php endif; ?>
                                    <?php if ($p['height'] !== null): ?><span>قد: <?= fa_num($p['height'], 0) ?></span><?php endif; ?>
                                    <?php if ($p['endurance'] !== null): ?><span>استقامت: <?= fa_num($p['endurance']) ?></span><?php endif; ?>
                                    <?php if ($p['strength'] !== null): ?><span>قدرت: <?= fa_num($p['strength']) ?></span><?php endif; ?>
                                    <?php if ($p['flexibility'] !== null): ?><span>انعطاف: <?= fa_num($p['flexibility']) ?></span><?php endif; ?>
                                    <?php if ($p['sport_name']): ?><span><?= icon('sports') ?> <?= e($p['sport_name']) ?></span><?php endif; ?>
                                    <?php if ($p['class_name']): ?><span><?= icon('classes') ?> <?= e($p['class_name']) ?></span><?php endif; ?>
                                    <?php if ($p['coach_first']): ?><span><?= icon('coach') ?> <?= e(trim($p['coach_first'] . ' ' . $p['coach_last'])) ?></span><?php endif; ?>
                                </div>
                                <?php if ($p['notes']): ?>
                                    <p class="small mt-1"><?= nl2br(e($p['notes'])) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'attendance'): ?>
        <div class="card-body">
            <div class="mini-stats mb-3">
                <div class="mini-stat"><strong><?= fa_num((int) ($attStats['total'] ?? 0)) ?></strong><span>کل جلسات</span></div>
                <div class="mini-stat"><strong><?= fa_num((int) ($attStats['present'] ?? 0)) ?></strong><span>حاضر</span></div>
                <div class="mini-stat"><strong><?= fa_num((int) ($attStats['absent'] ?? 0)) ?></strong><span>غایب</span></div>
                <div class="mini-stat"><strong><?= fa_num($attRate, 0) ?>٪</strong><span>نرخ حضور</span></div>
            </div>
            <?php if (!$attendanceRows): ?>
                <div class="empty-state">
                    <?= icon('attendance', 'icon-xl') ?>
                    <h3>حضوری ثبت نشده است</h3>
                    <p>از صفحه <a href="<?= e(url('attendance')) ?>">حضور و غیاب</a> می‌توانید حضور این ورزشکار را ثبت کنید.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead><tr><th>تاریخ</th><th>کلاس</th><th>وضعیت</th><th class="hide-sm">یادداشت</th></tr></thead>
                        <tbody>
                        <?php foreach ($attendanceRows as $a): ?>
                            <tr>
                                <td><?= e(jdate_long($a['session_date'])) ?></td>
                                <td><?= e($a['class_name']) ?></td>
                                <td><?= attendance_status_badge($a['status']) ?></td>
                                <td class="hide-sm small muted"><?= e($a['note'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'payments' && has_cap('finance')): ?>
        <div class="card-body">
            <div class="mini-stats mb-3">
                <div class="mini-stat"><strong><?= money($totalFee - $totalDiscount, false) ?></strong><span>کل شهریه</span></div>
                <div class="mini-stat"><strong><?= money($totalSettled, false) ?></strong><span>تسویه‌شده</span></div>
                <div class="mini-stat"><strong style="color:var(--danger)"><?= money($debt, false) ?></strong><span>مانده بدهی</span></div>
                <div class="mini-stat"><strong><?= money($totalPaid, false) ?></strong><span>مجموع دریافتی</span></div>
            </div>

            <details class="mb-3">
                <summary class="btn btn-soft btn-sm" style="display:inline-flex"><?= icon('plus') ?> ثبت پرداخت جدید</summary>
                <form method="post" class="form-grid mt-2" style="padding:16px;border:1px solid var(--line);border-radius:14px;background:#fcfdfe">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add_payment">
                    <label class="field">
                        <span class="field-label">مبلغ (<?= e(setting('currency', 'تومان')) ?>) <span class="req">*</span></span>
                        <input type="text" name="amount" inputmode="numeric" required placeholder="۱۲۰۰۰۰۰">
                    </label>
                    <label class="field">
                        <span class="field-label">بابت ثبت‌نام</span>
                        <select name="enrollment_id">
                            <option value="">— عمومی —</option>
                            <?php foreach ($enrollments as $e): ?>
                                <option value="<?= (int) $e['id'] ?>"><?= e($e['class_name']) ?> (مانده: <?= fa_num(max(0, (float) $e['fee'] - (float) $e['discount'] - (float) $e['paid'])) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">نوع پرداخت</span>
                        <select name="ptype">
                            <?php foreach (payment_types() as $key => $label): ?>
                                <option value="<?= e($key) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">روش پرداخت</span>
                        <select name="method">
                            <?php foreach (payment_methods() as $key => $label): ?>
                                <option value="<?= e($key) ?>"><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="field">
                        <span class="field-label">تاریخ پرداخت (شمسی)</span>
                        <input type="text" name="paid_at" data-jalali value="<?= e(jdate_input(date('Y-m-d'))) ?>">
                    </label>
                    <label class="field">
                        <span class="field-label">توضیح</span>
                        <input type="text" name="note" placeholder="اختیاری">
                    </label>
                    <div class="field span-2">
                        <button class="btn btn-primary" type="submit"><?= icon('check') ?> ثبت پرداخت</button>
                    </div>
                </form>
            </details>

            <?php if (!$paymentsRows): ?>
                <div class="empty-state">
                    <?= icon('payments', 'icon-xl') ?>
                    <p>هنوز پرداختی برای این ورزشکار ثبت نشده است.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>تاریخ</th><th>مبلغ</th><th>نوع</th><th>روش</th><th class="hide-sm">بابت</th><th class="hide-sm">توضیح</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($paymentsRows as $p): ?>
                            <tr>
                                <td><?= e(jdate_long($p['paid_at'])) ?></td>
                                <td class="num"><?= money($p['amount']) ?></td>
                                <td><?= e(payment_types()[$p['ptype']] ?? $p['ptype']) ?></td>
                                <td><?= e(payment_methods()[$p['method']] ?? $p['method']) ?></td>
                                <td class="hide-sm small"><?= e($p['class_name'] ?: '—') ?></td>
                                <td class="hide-sm small muted"><?= e($p['note'] ?: '—') ?></td>
                                <td class="actions">
                                    <form method="post" data-confirm="این پرداخت حذف شود؟">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_payment">
                                        <input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
                                        <button class="btn-icon danger" type="submit" title="حذف"><?= icon('trash') ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
