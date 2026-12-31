<?php
/**
 * تست‌های لایه پایگاه داده و نصب
 */
require_once APP_ROOT . '/app/installer.php';

// ---------- پیش‌نیازهای نصب ----------
$checks = install_requirements();
test(is_array($checks) && count($checks) >= 6, 'install_requirements(): فهرست بررسی‌ها برگردانده می‌شود');
$allHaveKeys = true;
foreach ($checks as $c) {
    if (!isset($c['label']) || !isset($c['ok']) || !isset($c['detail'])) {
        $allHaveKeys = false;
    }
}
test($allHaveKeys, 'install_requirements(): همه بررسی‌ها ساختار label/ok/detail دارند');
test(requirements_ok($checks), 'requirements_ok(): پیش‌نیازهای محیط تست برقرار است');
test(requirements_ok(array(array('ok' => true, 'optional' => false))) === true, 'requirements_ok(): مورد موفق');
test(requirements_ok(array(array('ok' => false, 'optional' => true))) === true, 'requirements_ok(): مورد اختیاری ناموفق مانع نصب نیست');
test(requirements_ok(array(array('ok' => false, 'optional' => false))) === false, 'requirements_ok(): مورد ضروری ناموفق مانع نصب است');

// ---------- نصب پایگاه داده تست ----------
$adminId = reset_test_database(false);
test($adminId > 0, 'reset_test_database(): کاربر مدیر ساخته شد');
test(is_file(CONFIG_PATH), 'نصب: فایل پیکربندی ساخته می‌شود');
test(is_file(STORAGE_PATH . '/gym.sqlite'), 'نصب: فایل SQLite ساخته می‌شود');
$config = require CONFIG_PATH;
test_equal('sqlite', $config['driver'], 'نصب: نوع پایگاه داده در فایل پیکربندی ذخیره می‌شود');
test(strpos(file_get_contents(CONFIG_PATH), "'driver'   => 'sqlite'") !== false, 'نصب: محتوای فایل پیکربندی معتبر است');

// ---------- جداول ----------
$tables = array('users', 'settings', 'sports', 'coaches', 'athletes', 'athlete_sports', 'classes', 'class_enrollments', 'progress_records', 'attendance', 'payments');
foreach ($tables as $t) {
    $count = (int) db_val("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?", array($t), -1);
    test_equal(1, $count, "نصب: جدول {$t} ساخته شد");
}

// ---------- CRUD ----------
$sid = db_insert('sports', array('name' => 'بدنسازی', 'description' => 'تمرینات قدرتی', 'is_active' => 1, 'created_at' => date('Y-m-d H:i:s')));
test($sid > 0 && is_int($sid), 'db_insert(): شناسه جدید برگردانده می‌شود');
$row = db_one('SELECT * FROM sports WHERE id = ?', array($sid));
test_equal('بدنسازی', $row['name'], 'db_one(): رکورد درج‌شده خوانده می‌شود');
test_equal('بدنسازی', db_val('SELECT name FROM sports WHERE id = ?', array($sid)), 'db_val(): مقدار تکی');
db_update('sports', array('name' => 'بدنسازی پیشرفته'), 'id = ?', array($sid));
test_equal('بدنسازی پیشرفته', db_val('SELECT name FROM sports WHERE id = ?', array($sid)), 'db_update(): رکورد ویرایش شد');
$all = db_all('SELECT * FROM sports');
test_equal(1, count($all), 'db_all(): همه رکوردها');
db_delete('sports', 'id = ?', array($sid));
test_equal(0, (int) db_val('SELECT COUNT(*) FROM sports', array(), 0), 'db_delete(): رکورد حذف شد');

// ---------- تنظیمات ----------
set_setting('club_name', 'باشگاه نمونه');
test_equal('باشگاه نمونه', setting('club_name'), 'set_setting/setting: ذخیره و خواندن تنظیم');
set_setting('club_name', 'باشگاه جدید');
test_equal('باشگاه جدید', setting('club_name'), 'set_setting: به‌روزرسانی تنظیم موجود');
test_equal('پیش‌فرض', setting('کلید-ناموجود', 'پیش‌فرض'), 'setting(): مقدار پیش‌فرض');
test_equal('تومان', setting('currency'), 'setting(): واحد پول ذخیره‌شده');

// ---------- داده نمونه ----------
reset_test_database(true);
test_equal(6, (int) db_val('SELECT COUNT(*) FROM sports'), 'داده نمونه: ۶ رشته ورزشی');
test_equal(3, (int) db_val('SELECT COUNT(*) FROM coaches'), 'داده نمونه: ۳ مربی');
test_equal(6, (int) db_val('SELECT COUNT(*) FROM athletes'), 'داده نمونه: ۶ ورزشکار');
test_equal(6, (int) db_val('SELECT COUNT(*) FROM classes'), 'داده نمونه: ۶ کلاس');
test((int) db_val('SELECT COUNT(*) FROM class_enrollments') > 0, 'داده نمونه: ثبت‌نام کلاس‌ها');
test((int) db_val('SELECT COUNT(*) FROM progress_records') > 0, 'داده نمونه: رکوردهای پیشرفت');
test((int) db_val('SELECT COUNT(*) FROM attendance') > 0, 'داده نمونه: حضور و غیاب');
test((int) db_val('SELECT COUNT(*) FROM payments') > 0, 'داده نمونه: پرداخت‌ها');
test_equal(0, (int) db_val('SELECT COUNT(*) FROM athlete_sports GROUP BY athlete_id, sport_id HAVING COUNT(*) > 1', array(), 0), 'داده نمونه: بدون تکرار در ورزشکار-رشته');
test_equal(1, (int) db_val('SELECT COUNT(*) FROM settings WHERE setting_key = ?', array('club_name'), 0), 'داده نمونه: تنظیمات ثبت شد');

// ---------- ویوها و مسیرها ----------
test(db_val('SELECT name FROM sqlite_master WHERE type = ? AND name = ?', array('view', 'v_athletes'), null) === null, 'ساختار پایگاه داده: ویو اضافه وجود ندارد');
test(is_file(APP_ROOT . '/app/schema_mysql.sql'), 'اسکیمای MySQL موجود است');
test(is_file(APP_ROOT . '/app/schema_sqlite.sql'), 'اسکیمای SQLite موجود است');
$mysqlSchema = file_get_contents(APP_ROOT . '/app/schema_mysql.sql');
test(strpos($mysqlSchema, 'CREATE TABLE') !== false && strpos($mysqlSchema, 'utf8mb4') !== false, 'اسکیمای MySQL: تعریف جداول و کدگذاری utf8mb4');

// ---------- sql_full_name ----------
test(strpos(sql_full_name('co'), 'co.first_name') !== false, 'sql_full_name(): نام ستون‌ها در عبارت SQL');

// ---------- پیام خطای دوستانه ----------
test(strpos(friendly_db_error(new Exception('Access denied for user')), 'نام کاربری یا رمز عبور') !== false, 'friendly_db_error(): ترجمه خطای دسترسی');
test(strpos(friendly_db_error(new Exception('Unknown database foo')), 'وجود ندارد') !== false, 'friendly_db_error(): ترجمه خطای نبود دیتابیس');
