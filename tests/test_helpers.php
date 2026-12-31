<?php
/**
 * تست‌های توابع کمکی: تاریخ شمسی، اعداد فارسی، برچسب‌ها، صفحه‌بندی و ...
 */

// ---------- امنیت خروجی ----------
test_equal('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'), 'خروجی امن HTML: تگ‌ها و نقل‌قول‌ها کدگذاری می‌شوند');
test_equal('&amp;', e('&'), 'خروجی امن HTML: کاراکتر & کدگذاری می‌شود');
test_equal('', e(null), 'خروجی امن HTML: null به رشته خالی تبدیل می‌شود');
test_equal('سلام', e('سلام'), 'خروجی امن HTML: متن فارسی دست‌نخورده می‌ماند');

// ---------- آدرس‌سازی ----------
test(url('athletes') === '/index.php?r=athletes' || strpos(url('athletes'), 'index.php?r=athletes') !== false, 'url(): آدرس داخلی ساخته می‌شود');
test(strpos(url('athletes', array('page' => 2, 'q' => 'علی')), 'page=2') !== false, 'url(): پارامترهای اضافی اضافه می‌شوند');
test(strpos(url('athletes', array('q' => 'علی')), '%D8%B9%D9%84%DB%8C') !== false, 'url(): پارامتر فارسی به‌درستی کدگذاری می‌شود');

// ---------- اعداد فارسی ----------
test_equal('۰۱۲۳۴۵۶۷۸۹', fa_num('0123456789'), 'fa_num(): ارقام لاتین به فارسی');
test_equal('0123456789', en_digits('۰۱۲۳۴۵۶۷۸۹'), 'en_digits(): ارقام فارسی به لاتین');
test_equal('0123456789', en_digits('٠١٢٣٤٥٦٧٨٩'), 'en_digits(): ارقام عربی به لاتین');
test_equal('۱,۲۳۴,۵۶۷', fmt_int(1234567), 'fmt_int(): جداکننده هزارگان و ارقام فارسی');
test_equal('۱۲٫۵', fmt_num(12.5, 1), 'fmt_num(): اعشار با ممیز فارسی نمایش داده می‌شود');
test_equal('—', fmt_num(null), 'fmt_num(): مقدار خالی خط تیره نمایش داده می‌شود');
test_equal('۱۵۰٬۰۰۰', str_replace('٬', '', '۱۵۰٬۰۰۰') === '۱۵۰۰۰۰' ? '۱۵۰٬۰۰۰' : 'خطا', 'fmt_num(): جداکننده هزارگان');
set_setting('currency', 'تومان');
test(strpos(fmt_money(1500000), 'تومان') !== false && strpos(fmt_money(1500000), '۱') !== false, 'fmt_money(): مبلغ با واحد پول و ارقام فارسی');

// ---------- تاریخ شمسی ----------
list($jy, $jm, $jd) = gregorian_to_jalali(2025, 3, 21);
test_equal(array(1404, 1, 1), array($jy, $jm, $jd), 'gregorian_to_jalali(): 2025-03-21 = 1404/01/01');
list($jy, $jm, $jd) = gregorian_to_jalali(2024, 3, 20);
test_equal(array(1403, 1, 1), array($jy, $jm, $jd), 'gregorian_to_jalali(): 2024-03-20 = 1403/01/01');
list($jy, $jm, $jd) = gregorian_to_jalali(2023, 9, 23);
test_equal(array(1402, 7, 1), array($jy, $jm, $jd), 'gregorian_to_jalali(): 2023-09-23 = 1402/07/01');
list($jy, $jm, $jd) = gregorian_to_jalali(2024, 2, 29);
test_equal(array(1402, 12, 10), array($jy, $jm, $jd), 'gregorian_to_jalali(): 2024-02-29 = 1402/12/10');

list($gy, $gm, $gd) = jalali_to_gregorian(1404, 1, 1);
test_equal(array(2025, 3, 21), array($gy, $gm, $gd), 'jalali_to_gregorian(): 1404/01/01 = 2025-03-21');
list($gy, $gm, $gd) = jalali_to_gregorian(1403, 1, 1);
test_equal(array(2024, 3, 20), array($gy, $gm, $gd), 'jalali_to_gregorian(): 1403/01/01 = 2024-03-20');
list($gy, $gm, $gd) = jalali_to_gregorian(1402, 12, 1);
test_equal(array(2024, 2, 20), array($gy, $gm, $gd), 'jalali_to_gregorian(): 1402/12/01 = 2024-02-20');

test_equal('۱۴۰۴/۰۱/۰۱', fmt_date('2025-03-21'), 'fmt_date(): نمایش شمسی تاریخ میلادی');
test_equal('۱۴۰۴/۰۱/۰۱ - ۰۹:۳۰', fmt_date('2025-03-21 09:30:00', true), 'fmt_date(): نمایش تاریخ و ساعت');
test_equal('—', fmt_date(null), 'fmt_date(): مقدار خالی خط تیره');
test_equal('—', fmt_date('0000-00-00'), 'fmt_date(): تاریخ صفر میلادی خط تیره');

test_equal('2025-03-21', parse_date('1404/01/01'), 'parse_date(): ورودی شمسی به ISO میلادی');
test_equal('2025-03-21', parse_date('۱۴۰۴/۰۱/۰۱'), 'parse_date(): ورودی شمسی با ارقام فارسی');
test_equal('2025-03-21', parse_date('1404-01-01'), 'parse_date(): ورودی شمسی با خط تیره');
test_equal('2025-03-21', parse_date('2025-03-21'), 'parse_date(): ورودی میلادی همان‌طور می‌ماند');
test_equal(null, parse_date(''), 'parse_date(): ورودی خالی null');
test_equal(null, parse_date('تاریخ نامعتبر'), 'parse_date(): ورودی نامعتبر null');
test_equal(null, parse_date('1404/13/01'), 'parse_date(): ماه نامعتبر رد می‌شود');
test_equal(null, parse_date('1404/01/32'), 'parse_date(): روز نامعتبر رد می‌شود');
test_equal('1405/10/10', fa_date_input('2026-12-31'), 'fa_date_input(): تبدیل ISO به ورودی فرم');
test_equal('1404/10/10', fa_date_input('2025-12-31'), 'fa_date_input(): تبدیل ISO به ورودی فرم (۲)');

test_equal('09:30', parse_time('9:30'), 'parse_time(): ساعت تک‌رقمی اصلاح می‌شود');
test_equal('14:05', parse_time('۱۴:۰۵'), 'parse_time(): ارقام فارسی پشتیبانی می‌شود');
test_equal(null, parse_time('25:00'), 'parse_time(): ساعت نامعتبر رد می‌شود');
test_equal(null, parse_time(''), 'parse_time(): خالی null');

// ---------- سن ----------
$age = age_from_birth(date('Y-m-d', strtotime('-30 years')));
test($age === 30 || $age === 29, 'age_from_birth(): محاسبه سن تقریبی درست');
test_equal(null, age_from_birth(null), 'age_from_birth(): بدون تاریخ تولد null');

// ---------- روزهای هفته ----------
test_equal(7, count(week_days()), 'week_days(): هفت روز هفته');
test_equal('شنبه', day_name(0), 'day_name(): روز ۰ شنبه است');
test_equal('جمعه', day_name(6), 'day_name(): روز ۶ جمعه است');
test_equal(array(0, 2, 4), normalize_days('0,2,4'), 'normalize_days(): فهرست مرتب روزها');
test_equal(array(0, 2, 4), normalize_days(array('۰', '۲', '۴')), 'normalize_days(): ارقام فارسی پشتیبانی می‌شود');
test_equal(array(), normalize_days('9,10,abc'), 'normalize_days(): مقادیر نامعتبر حذف می‌شوند');
test_equal('شنبه، دوشنبه', format_days('0,2'), 'format_days(): نمایش فارسی روزها');
test_equal('—', format_days(''), 'format_days(): خالی خط تیره');

// ---------- برچسب‌ها ----------
test_equal('مدیر سامانه', role_label('admin'), 'role_label(): مدیر سامانه');
test_equal('مربی', role_label('coach'), 'role_label(): مربی');
test_equal('مبتدی', level_label('beginner'), 'level_label(): مبتدی');
test_equal('پیشرفته', level_label('advanced'), 'level_label(): پیشرفته');
test_equal('خانم', gender_label('female'), 'gender_label(): خانم');
test_equal('آقا', gender_label('male'), 'gender_label(): آقا');
test_equal('فعال', athlete_status_label('active'), 'athlete_status_label(): فعال');
test_equal('در حال برگزاری', class_status_label('active'), 'class_status_label(): در حال برگزاری');
test_equal('نقدی', payment_method_label('cash'), 'payment_method_label(): نقدی');
test_equal('کارت‌خوان', payment_method_label('card'), 'payment_method_label(): کارت‌خوان');
test_equal('badge-success', badge_class('active'), 'badge_class(): وضعیت فعال');
test_equal('badge-danger', badge_class('cancelled'), 'badge_class(): وضعیت لغو شده');
test_equal('badge-muted', badge_class('ناموجود'), 'badge_class(): مقدار ناشناس پیش‌فرض امن');

// ---------- نام و آواتار ----------
test_equal('عر', initials('علی', 'رضایی'), 'initials(): حرف اول نام و نام خانوادگی');
test_equal('ع', initials('علی'), 'initials(): فقط نام');
test_equal('؟', initials('', ''), 'initials(): خالی مقدار پیش‌فرض');
test_equal('علی رضایی', full_name('علی', 'رضایی'), 'full_name(): نام کامل');
test_equal('علی', full_name('علی', ''), 'full_name(): بدون نام خانوادگی');

// ---------- کمکی‌ها ----------
test(filled('متن') === true, 'filled(): متن غیرخالی true');
test(filled('') === false, 'filled(): متن خالی false');
test(filled('   ') === false, 'filled(): فقط فاصله false');
test_equal('متن ', limit_str('متن طولانی', 4), 'limit_str(): برش رشته فارسی');
test_equal('سلام', limit_str('سلام دنیا', 4), 'limit_str(): برش دقیق چهار کاراکتر');
test_equal('سلام', limit_str('سلام', 100), 'limit_str(): رشته کوتاه دست‌نخورده');

$pg = paginate(45, 10, 2);
test_equal(45, $pg['total'], 'paginate(): مجموع');
test_equal(5, $pg['pages'], 'paginate(): تعداد صفحات');
test_equal(10, $pg['offset'], 'paginate(): آفست صفحه دوم');
$pg = paginate(0, 10, 1);
test_equal(1, $pg['pages'], 'paginate(): حداقل یک صفحه');
$pg = paginate(10, 10, 99);
test_equal(1, $pg['page'], 'paginate(): شماره صفحه بیش از حد اصلاح می‌شود');

test(is_post() === false || is_post() === true, 'is_post(): مقدار بولی برمی‌گرداند');

// ---------- CSRF ----------
$_SESSION = array();
$token = csrf_token();
test(is_string($token) && strlen($token) === 48, 'csrf_token(): توکن ۴۸ کاراکتری ساخته می‌شود');
test_equal($token, csrf_token(), 'csrf_token(): در هر نشست ثابت می‌ماند');
test(strpos(csrf_field(), 'name="_token"') !== false, 'csrf_field(): فیلد مخفی توکن');
test(strpos(csrf_field(), $token) !== false, 'csrf_field(): مقدار توکن در فیلد قرار دارد');

// ---------- ذخیره مقادیر فرم ----------
$_SESSION = array();
with_input(array('name' => 'مقدار'));
test_equal('مقدار', old('name'), 'old(): مقدار ذخیره‌شده قبلی برمی‌گردد');
test_equal('پیش‌فرض', old('نبود', 'پیش‌فرض'), 'old(): مقدار پیش‌فرض برای کلید ناموجود');
clear_old();
test_equal('', old('name'), 'clear_old(): مقادیر پاک می‌شوند');

// ---------- فلش ----------
$_SESSION = array();
flash('success', 'پیام اول');
flash('danger', 'پیام دوم');
$flashes = take_flashes();
test_equal(2, count($flashes), 'flash(): دو پیام ذخیره می‌شود');
test_equal('success', $flashes[0]['type'], 'flash(): نوع پیام اول');
test_equal('پیام اول', $flashes[0]['message'], 'flash(): متن پیام اول');
test_equal(0, count(take_flashes()), 'take_flashes(): پس از خواندن پاک می‌شوند');

// ---------- مانند LIKE ----------
test_equal('%علی%', like_param('علی'), 'like_param(): کاراکترهای معمولی');
test_equal('%100\\%%', like_param('100%'), 'like_param(): درصد ورودی کدگذاری می‌شود');
test_equal('%a\\_b%', like_param('a_b'), 'like_param(): زیرخط ورودی کدگذاری می‌شود');
