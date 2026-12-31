<?php
/**
 * تست‌های دقیق‌تر تقویم شمسی — رفت‌وبرگشت برای همه روزهای یک سال
 */

$failures = 0;
$checked = 0;
$start = strtotime('2025-03-21'); // 1404/01/01
for ($i = 0; $i < 365; $i++) {
    $ts = $start + ($i * 86400);
    list($jy, $jm, $jd) = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    list($gy, $gm, $gd) = jalali_to_gregorian($jy, $jm, $jd);
    $checked++;
    if ($gy !== (int) date('Y', $ts) || $gm !== (int) date('n', $ts) || $gd !== (int) date('j', $ts)) {
        $failures++;
        echo "    عدم تطابق: " . date('Y-m-d', $ts) . " -> $jy/$jm/$jd -> $gy-$gm-$gd\n";
    }
}
test_equal(0, $failures, "تقویم شمسی: رفت‌وبرگشت همه $checked روز سال ۱۴۰۴ درست است");

// ابتدای سال‌ها و کبیسه‌ها
test_equal('2025-03-21', parse_date('1404/01/01'), 'شروع ۱۴۰۴');
test_equal('2026-03-21', parse_date('1405/01/01'), 'شروع ۱۴۰۵');
test_equal('2025-03-20', parse_date('1403/12/30'), 'پایان ۱۴۰۳ (کبیسه)');
test_equal('2025-03-21', parse_date('1404/01/01'), 'ابتدای ۱۴۰۴ بعد از کبیسه');

// اعتبارسنجی روزهای ماه
test(parse_date('1404/07/30') !== null, 'ماه ۷ روز ۳۰ دارد');
test(parse_date('1404/07/31') === null, 'ماه ۷ روز ۳۱ ندارد');
test(parse_date('1404/06/31') !== null, 'ماه ۶ روز ۳۱ دارد');
test(parse_date('1404/12/30') !== null, 'ماه ۱۲ روز ۳۰ دارد');

// تاریخ‌های میلادی معتبر/نامعتبر
test(parse_date('2025-02-29') === null, 'سال میلادی غیرکبیسه ۲۹ فوریه ندارد');
test(parse_date('2024-02-29') !== null, 'سال میلادی کبیسه ۲۹ فوریه دارد');
test(parse_date('2025-13-01') === null, 'ماه ۱۳ میلادی نامعتبر است');

// نمایش
test_equal('۱۴۰۴/۰۱/۰۱', fmt_date('2025-03-21'), 'نمایش تاریخ ۱۴۰۴/۰۱/۰۱');
test_equal('۱۴۰۳/۱۲/۳۰', fmt_date('2025-03-20'), 'نمایش تاریخ ۱۴۰۳/۱۲/۳۰');
