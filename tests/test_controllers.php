<?php
/**
 * تست‌های یکپارچه کنترلرها و منطق کسب‌وکار
 * (بدون اجرای واقعی مرورگر؛ کنترلرها با داده‌های POST شبیه‌سازی‌شده فراخوانی می‌شوند)
 */

// ------------------------------------------------------------
// ابزار: خواندن خروجی صفحه از کنترلر با مدیریت ریدایرکت
// ------------------------------------------------------------

/**
 * اجرای یک کنترلر و برگرداندن متن خروجی (HTML)
 * redirect() در PHP به هدر Location و exit نیاز دارد؛ برای تست،
 * تابع redirect در helpers.php با نسخه‌ای جایگزین نمی‌شود، بنابراین
 * به‌جای فراخوانی مستقیم کنترلرهای دارای redirect، منطق‌شان را
 * با توابع دیتابیس بررسی می‌کنیم و برای کنترلرهای نمایشی (بدون
 * ریدایرکت) خروجی را می‌گیریم.
 */
function capture_output($callback)
{
    ob_start();
    try {
        call_user_func($callback);
    } catch (Exception $e) {
        $out = ob_get_clean();
        return $out . "\n[EXCEPTION] " . $e->getMessage();
    }
    return ob_get_clean();
}

function post_ctx(array $post, array $get = array())
{
    $_POST = $post;
    $_GET = $get;
    $_REQUEST = array_merge($get, $post);
    $_SERVER['REQUEST_METHOD'] = 'POST';
}

function get_ctx(array $get = array())
{
    $_POST = array();
    $_GET = $get;
    $_REQUEST = $get;
    $_SERVER['REQUEST_METHOD'] = 'GET';
}

$adminId = reset_test_database(true);
login_as($adminId);
get_ctx(array('r' => 'dashboard'));

// ============================================================
// 1) داشبورد
// ============================================================
require_once APP_ROOT . '/app/controllers/dashboard.php';
$html = capture_output(function () {
    handle_dashboard();
});
test(strpos($html, 'داشبورد') !== false, 'داشبورد: عنوان صفحه رندر می‌شود');
test(strpos($html, 'ورزشکار فعال') !== false, 'داشبورد: کارت آماری ورزشکاران فعال');
test(strpos($html, 'برنامه هفتگی') !== false, 'داشبورد: بخش برنامه هفتگی کلاس‌ها');
test(strpos($html, 'Fatal error') === false && strpos($html, 'Warning:') === false, 'داشبورد: بدون خطای PHP');
test(strpos($html, 'داده‌های نمونه') !== false, 'داشبورد: بنر معرفی داده‌های نمونه');

// ============================================================
// 2) کنترلرها: رندر فهرست‌ها
// ============================================================
$pageTests = array(
    'athletes' => array('handle_athletes', array('r' => 'athletes'), 'ورزشکاران'),
    'classes' => array('handle_classes', array('r' => 'classes'), 'کلاس‌ها'),
    'sports' => array('handle_sports', array('r' => 'sports'), 'رشته‌های ورزشی'),
    'coaches' => array('handle_coaches', array('r' => 'coaches'), 'مربیان'),
    'attendance' => array('handle_attendance', array('r' => 'attendance'), 'حضور و غیاب'),
    'payments' => array('handle_payments', array('r' => 'payments'), 'پرداخت‌ها'),
);
foreach ($pageTests as $name => $cfg) {
    require_once APP_ROOT . '/app/controllers/' . $name . '.php';
    get_ctx($cfg[1]);
    $out = capture_output($cfg[0]);
    test(strpos($out, $cfg[2]) !== false, "کنترلر {$name}: صفحه رندر می‌شود");
    test(strpos($out, 'Fatal error') === false && strpos($out, 'Uncaught') === false, "کنترلر {$name}: بدون خطای مرگبار");
}

// گزارش‌ها (همه تب‌ها)
require_once APP_ROOT . '/app/controllers/reports.php';
$tabs = array('overview' => 'نمای کلی', 'athletes' => 'ورزشکاران', 'classes' => 'کلاس‌ها', 'attendance' => 'حضور و غیاب', 'financial' => 'مالی');
foreach ($tabs as $tab => $label) {
    get_ctx(array('r' => 'reports', 'tab' => $tab));
    $out = capture_output(function () {
        handle_reports();
    });
    test(strpos($out, 'گزارش') !== false, "گزارش‌ها: تب {$tab} رندر می‌شود");
    test(strpos($out, 'Fatal error') === false, "گزارش‌ها: تب {$tab} بدون خطا");
}

// پروفایل، تنظیمات، کاربران
require_once APP_ROOT . '/app/controllers/profile.php';
get_ctx(array('r' => 'profile'));
$out = capture_output(function () {
    handle_profile();
});
test(strpos($out, 'پروفایل') !== false, 'پروفایل: صفحه رندر می‌شود');

require_once APP_ROOT . '/app/controllers/settings.php';
get_ctx(array('r' => 'settings'));
$out = capture_output(function () {
    handle_settings();
});
test(strpos($out, 'تنظیمات') !== false && strpos($out, 'اطلاعات فنی') !== false, 'تنظیمات: صفحه رندر می‌شود');

require_once APP_ROOT . '/app/controllers/users.php';
get_ctx(array('r' => 'users'));
$out = capture_output(function () {
    handle_users();
});
test(strpos($out, 'کاربران سامانه') !== false, 'کاربران: صفحه رندر می‌شود');

// فرم‌ها
require_once APP_ROOT . '/app/controllers/athletes.php';
get_ctx(array('r' => 'athlete_form'));
$out = capture_output(function () {
    handle_athlete_form();
});
test(strpos($out, 'ثبت ورزشکار جدید') !== false, 'فرم ورزشکار: رندر می‌شود');

get_ctx(array('r' => 'athlete_form', 'id' => 1));
$out = capture_output(function () {
    handle_athlete_form();
});
test(strpos($out, 'ویرایش ورزشکار') !== false, 'فرم ورزشکار: حالت ویرایش');

get_ctx(array('r' => 'athlete_view', 'id' => 1));
$out = capture_output(function () {
    handle_athlete_view();
});
test(strpos($out, 'پرونده') !== false || strpos($out, 'مشخصات ورزشکار') !== false, 'پرونده ورزشکار: رندر می‌شود');
test(strpos($out, 'روند پیشرفت') !== false, 'پرونده ورزشکار: بخش روند پیشرفت');
test(strpos($out, 'کلاس‌های ثبت‌نام‌شده') !== false, 'پرونده ورزشکار: بخش کلاس‌ها');

require_once APP_ROOT . '/app/controllers/classes.php';
get_ctx(array('r' => 'class_form'));
$out = capture_output(function () {
    handle_class_form();
});
test(strpos($out, 'تعریف کلاس جدید') !== false, 'فرم کلاس: رندر می‌شود');

get_ctx(array('r' => 'class_view', 'id' => 1));
$out = capture_output(function () {
    handle_class_view();
});
test(strpos($out, 'ظرفیت کلاس') !== false, 'مدیریت کلاس: نمایش ظرفیت');
test(strpos($out, 'ورزشکاران کلاس') !== false, 'مدیریت کلاس: بخش فهرست ورزشکاران');

require_once APP_ROOT . '/app/controllers/progress.php';
get_ctx(array('r' => 'progress_form', 'athlete_id' => 1));
$out = capture_output(function () {
    handle_progress_form();
});
test(strpos($out, 'ثبت پیشرفت ورزشکار') !== false, 'فرم پیشرفت: رندر می‌شود');

// ============================================================
// 3) جریان‌های کسب‌وکار (مستقیم روی دیتابیس مثل کاری که کنترلرها می‌کنند)
// ============================================================

// --- ثبت ورزشکار جدید ---
$newAthleteId = db_insert('athletes', array(
    'first_name' => 'تست',
    'last_name' => 'ورزشکار',
    'gender' => 'male',
    'birth_date' => parse_date('1375/04/23'),
    'phone' => '09120001111',
    'level' => 'beginner',
    'status' => 'active',
    'joined_at' => parse_date('1404/10/10'),
    'created_at' => date('Y-m-d H:i:s'),
));
test($newAthleteId > 0, 'ورزشکار جدید ثبت می‌شود');
$ath = db_one('SELECT * FROM athletes WHERE id = ?', array($newAthleteId));
test_equal('1996-07-13', $ath['birth_date'], 'تاریخ تولد شمسی به میلادی ذخیره می‌شود');
test_equal('2025-12-31', $ath['joined_at'], 'تاریخ عضویت شمسی به میلادی ذخیره می‌شود');

// --- ثبت ورزشکار در رشته ---
db_insert('athlete_sports', array('athlete_id' => $newAthleteId, 'sport_id' => 1, 'level' => 'intermediate', 'registered_at' => today_iso()));
test_equal('intermediate', db_val('SELECT level FROM athlete_sports WHERE athlete_id = ? AND sport_id = ?', array($newAthleteId, 1)), 'ورزشکار در رشته با سطح ثبت می‌شود');
test((int) db_val('SELECT COUNT(*) FROM athlete_sports WHERE athlete_id = ?', array($newAthleteId), 0) > 0, 'ثبت ورزشکار در رشته');

// --- ثبت‌نام در کلاس ---
db_insert('class_enrollments', array('class_id' => 1, 'athlete_id' => $newAthleteId, 'status' => 'active', 'enrolled_at' => today_iso()));
test((int) db_val('SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND athlete_id = ?', array(1, $newAthleteId), 0) > 0, 'ثبت‌نام در کلاس');

// --- ظرفیت کلاس ---
$cap = (int) db_val('SELECT capacity FROM classes WHERE id = ?', array(1));
$enrolled = (int) db_val("SELECT COUNT(*) FROM class_enrollments WHERE class_id = ? AND status = 'active'", array(1));
test(is_int($cap) && $cap > 0 && $enrolled > 0, 'خواندن ظرفیت و تعداد ثبت‌نام‌شده کلاس');

// --- تداخل ثبت‌نام تکراری (قید یکتا) ---
$dupErr = false;
try {
    db_insert('class_enrollments', array('class_id' => 1, 'athlete_id' => $newAthleteId, 'status' => 'active', 'enrolled_at' => today_iso()));
} catch (Exception $e) {
    $dupErr = true;
}
test($dupErr, 'قید یکتا: ثبت‌نام تکراری رد می‌شود');

// --- رکورد پیشرفت ---
$pid = db_insert('progress_records', array(
    'athlete_id' => $newAthleteId,
    'class_id' => 1,
    'sport_id' => 1,
    'recorded_at' => parse_date('1404/10/10'),
    'weight' => 79.5,
    'height' => 180,
    'score' => 85,
    'metric_name' => 'دور بازو',
    'metric_value' => '38',
    'notes' => 'پیشرفت خوب',
    'recorded_by' => $adminId,
    'created_at' => date('Y-m-d H:i:s'),
));
test($pid > 0, 'رکورد پیشرفت ثبت می‌شود');
test_equal('2025-12-31', db_val('SELECT recorded_at FROM progress_records WHERE id = ?', array($pid)), 'تاریخ رکورد شمسی به میلادی ذخیره شد');
test_equal(79.5, (float) db_val('SELECT weight FROM progress_records WHERE id = ?', array($pid)), 'وزن رکورد ذخیره شد');

// --- حضور و غیاب ---
db_insert('attendance', array('class_id' => 1, 'athlete_id' => $newAthleteId, 'session_date' => today_iso(), 'status' => 'present', 'recorded_by' => $adminId, 'created_at' => date('Y-m-d H:i:s')));
test_equal(1, (int) db_val('SELECT COUNT(*) FROM attendance WHERE athlete_id = ?', array($newAthleteId), 0), 'حضور و غیاب ثبت می‌شود');
$attDup = false;
try {
    db_insert('attendance', array('class_id' => 1, 'athlete_id' => $newAthleteId, 'session_date' => today_iso(), 'status' => 'absent', 'created_at' => date('Y-m-d H:i:s')));
} catch (Exception $e) {
    $attDup = true;
}
test($attDup, 'قید یکتا: حضور تکراری همان روز رد می‌شود');
db_update('attendance', array('status' => 'excused'), 'class_id = ? AND athlete_id = ? AND session_date = ?', array(1, $newAthleteId, today_iso()));
test_equal('excused', db_val('SELECT status FROM attendance WHERE athlete_id = ? AND session_date = ?', array($newAthleteId, today_iso())), 'ویرایش وضعیت حضور');

// --- پرداخت ---
$payId = db_insert('payments', array('athlete_id' => $newAthleteId, 'class_id' => 1, 'amount' => 500000, 'paid_at' => today_iso(), 'method' => 'cash', 'notes' => 'شهریه', 'created_at' => date('Y-m-d H:i:s')));
test($payId > 0, 'پرداخت ثبت می‌شود');
test_equal(500000.0, (float) db_val('SELECT SUM(amount) FROM payments WHERE athlete_id = ?', array($newAthleteId)), 'مجموع پرداخت ورزشکار');

// --- حذف ورزشکار و سوابق ---
db_delete('class_enrollments', 'athlete_id = ?', array($newAthleteId));
db_delete('athlete_sports', 'athlete_id = ?', array($newAthleteId));
db_delete('progress_records', 'athlete_id = ?', array($newAthleteId));
db_delete('attendance', 'athlete_id = ?', array($newAthleteId));
db_delete('payments', 'athlete_id = ?', array($newAthleteId));
db_delete('athletes', 'id = ?', array($newAthleteId));
test_equal(0, (int) db_val('SELECT COUNT(*) FROM athletes WHERE id = ?', array($newAthleteId), 0), 'حذف ورزشکار');
test_equal(0, (int) db_val('SELECT COUNT(*) FROM class_enrollments WHERE athlete_id = ?', array($newAthleteId), 0), 'حذف سوابق ثبت‌نام ورزشکار');
test_equal(0, (int) db_val('SELECT COUNT(*) FROM progress_records WHERE athlete_id = ?', array($newAthleteId), 0), 'حذف پیشرفت‌های ورزشکار');

// --- محافظت از حذف رشته دارای کلاس (منطق کنترلر sports_delete) ---
$sportWithClasses = (int) db_val('SELECT sport_id FROM classes LIMIT 1');
test((int) db_val('SELECT COUNT(*) FROM classes WHERE sport_id = ?', array($sportWithClasses), 0) > 0, 'منطق محافظت: رشته دارای کلاس شناسایی می‌شود');

// --- محافظت از حذف مربی دارای کلاس (منطق کنترلر coaches_delete) ---
$coachWithClasses = (int) db_val('SELECT coach_id FROM classes WHERE coach_id IS NOT NULL LIMIT 1');
test((int) db_val('SELECT COUNT(*) FROM classes WHERE coach_id = ?', array($coachWithClasses), 0) > 0, 'منطق محافظت: مربی دارای کلاس شناسایی می‌شود');

// --- جستجوی ورزشکار (PUZZLE LIKE) ---
get_ctx(array('r' => 'athletes', 'q' => 'علی'));
$out = capture_output(function () {
    handle_athletes();
});
test(strpos($out, 'علی') !== false, 'جستجوی ورزشکار: نام یافت می‌شود');
get_ctx(array('r' => 'athletes', 'q' => 'متن‌ناموجود‌xyz'));
$out = capture_output(function () {
    handle_athletes();
});
test(strpos($out, 'ورزشکاری یافت نشد') !== false, 'جستجوی ورزشکار: پیام عدم یافتن');

// --- فیلتر کلاس بر اساس روز ---
get_ctx(array('r' => 'classes', 'day' => '0'));
$out = capture_output(function () {
    handle_classes();
});
test(strpos($out, 'Fatal error') === false, 'فیلتر کلاس بر اساس روز: بدون خطا');

// --- انتخاب کلاس در حضور و غیاب ---
get_ctx(array('r' => 'attendance', 'class_id' => 1));
$out = capture_output(function () {
    handle_attendance();
});
test(strpos($out, 'ثبت حضور و غیاب جلسه') !== false, 'حضور و غیاب: فرم ثبت برای کلاس انتخاب‌شده');
test(strpos($out, 'حاضر') !== false && strpos($out, 'غایب') !== false, 'حضور و غیاب: گزینه‌های وضعیت');

// ============================================================
// 4) دسترسی مربی در کنترلرها
// ============================================================
$coachUser = db_one("SELECT * FROM users WHERE username = 'coachuser1'");
if (!$coachUser) {
    $cid = db_insert('users', array('username' => 'coachuser1', 'password_hash' => password_hash('pass123456', PASSWORD_DEFAULT), 'full_name' => 'مربی یک', 'role' => 'coach', 'coach_id' => 1, 'is_active' => 1, 'created_at' => date('Y-m-d H:i:s')));
} else {
    $cid = (int) $coachUser['id'];
}
login_as($cid);
get_ctx(array('r' => 'athletes'));
$coachHtml = capture_output(function () {
    handle_athletes();
});
test(strpos($coachHtml, 'فهرست ورزشکاران') !== false, 'مربی: فهرست ورزشکاران را می‌بیند');
test(strpos($coachHtml, 'ثبت ورزشکار جدید') === false, 'مربی: دکمه ثبت ورزشکار جدید ندارد');
get_ctx(array('r' => 'classes'));
$coachClasses = capture_output(function () {
    handle_classes();
});
test(strpos($coachClasses, 'کلاس‌ها') !== false, 'مربی: فهرست کلاس‌های خودش');
login_as($adminId);

// ============================================================
// 5) خروجی CSV
// ============================================================
require_once APP_ROOT . '/app/controllers/reports.php';
test(function_exists('reports_csv_download'), 'خروجی CSV: تابع دانلود موجود است');
test(function_exists('report_tab'), 'گزارش‌ها: تابع انتخاب تب موجود است');
get_ctx(array('r' => 'reports', 'tab' => 'تب‌نامعتبر'));
test_equal('overview', report_tab(), 'گزارش‌ها: تب نامعتبر به نمای کلی برمی‌گردد');
get_ctx(array('r' => 'reports', 'tab' => 'financial'));
test_equal('financial', report_tab(), 'گزارش‌ها: تب معتبر حفظ می‌شود');
