<?php
/**
 * توابع کمکی عمومی سامانه مدیریت باشگاه
 * سازگار با PHP 7.4 و بالاتر
 */

/* -------------------------------------------------------------------------- */
/*  خروجی و امنیت                                                             */
/* -------------------------------------------------------------------------- */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page = 'dashboard', array $params = []): string
{
    $params = array_filter($params, static function ($v) {
        return $v !== null && $v !== '';
    });
    $qs = http_build_query(array_merge(['page' => $page], $params));
    return 'index.php?' . $qs;
}

function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/') . '?v=' . APP_VERSION;
}

function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

function post(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function get(string $key, $default = '')
{
    return $_GET[$key] ?? $default;
}

function int_get(string $key, int $default = 0): int
{
    $v = get($key, $default);
    return (int) $v;
}

function int_post(string $key, int $default = 0): int
{
    $v = post($key, $default);
    return (int) $v;
}

function is_post(): bool
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function require_post(): void
{
    if (!is_post()) {
        http_response_code(405);
        exit('درخواست نامعتبر است.');
    }
}

/* -------------------------------------------------------------------------- */
/*  توکن CSRF                                                                 */
/* -------------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '' || empty($_SESSION['_csrf']) || !hash_equals($_SESSION['_csrf'], $token)) {
        http_response_code(419);
        exit('نشست شما منقضی شده است. لطفاً صفحه را دوباره بارگذاری کنید.');
    }
}

/* -------------------------------------------------------------------------- */
/*  پیام‌های فلش                                                               */
/* -------------------------------------------------------------------------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'text' => $message];
}

function flash_success(string $message): void
{
    flash('success', $message);
}

function flash_error(string $message): void
{
    flash('error', $message);
}

function flash_pull(): array
{
    $items = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $items;
}

/* -------------------------------------------------------------------------- */
/*  اعداد و پول                                                               */
/* -------------------------------------------------------------------------- */

function fa_digits($text): string
{
    return strtr((string) $text, [
        '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
    ]);
}

function en_digits($text): string
{
    return strtr((string) $text, [
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ]);
}

function fa_num($number, int $decimals = 0): string
{
    if ($number === null || $number === '') {
        return '—';
    }
    return fa_digits(number_format((float) $number, $decimals, '٫', '٬'));
}

function money($amount, bool $withUnit = true): string
{
    if ($amount === null || $amount === '') {
        $amount = 0;
    }
    $formatted = fa_num($amount);
    if (!$withUnit) {
        return $formatted;
    }
    return $formatted . ' <small class="cur">' . e(setting('currency', 'تومان')) . '</small>';
}

function percent($part, $total, int $decimals = 0): string
{
    if ((float) $total == 0.0) {
        return fa_num(0, $decimals) . '٪';
    }
    return fa_num(((float) $part / (float) $total) * 100, $decimals) . '٪';
}

function num_or_null($value)
{
    $value = trim(en_digits((string) $value));
    $value = str_replace(['٫', ','], ['', ''], $value);
    if ($value === '') {
        return null;
    }
    return (float) $value;
}

/* -------------------------------------------------------------------------- */
/*  تاریخ شمسی (جلالی)                                                        */
/* -------------------------------------------------------------------------- */

function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $g_d_m = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + (int) (($gy2 + 3) / 4) - (int) (($gy2 + 99) / 100)
        + (int) (($gy2 + 399) / 400) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * (int) ($days / 12053));
    $days %= 12053;
    $jy += 4 * (int) ($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += (int) (($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + (int) ($days / 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + (int) (($days - 186) / 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return [$jy, $jm, $jd];
}

function jalali_to_gregorian(int $jy, int $jm, int $jd): array
{
    $jy += 1595;
    $days = -355668 + (365 * $jy) + ((int) ($jy / 33) * 8) + (int) ((($jy % 33) + 3) / 4)
        + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
    $gy = 400 * (int) ($days / 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * (int) (--$days / 36524);
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }
    $gy += 4 * (int) ($days / 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += (int) (($days - 1) / 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $isLeap = (($gy % 4 === 0) && ($gy % 100 !== 0)) || ($gy % 400 === 0);
    $sal_a = [0, 31, $isLeap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    for ($gm = 0; $gm < 13 && $gd > $sal_a[$gm]; $gm++) {
        $gd -= $sal_a[$gm];
    }
    return [$gy, $gm, $gd];
}

function jalali_months(): array
{
    return [
        1 => 'فروردین', 2 => 'اردیبهشت', 3 => 'خرداد', 4 => 'تیر', 5 => 'مرداد', 6 => 'شهریور',
        7 => 'مهر', 8 => 'آبان', 9 => 'آذر', 10 => 'دی', 11 => 'بهمن', 12 => 'اسفند',
    ];
}

function jalali_month_name(int $m): string
{
    $months = jalali_months();
    return $months[$m] ?? '';
}

/**
 * تبدیل تاریخ میلادی (Y-m-d یا دیت‌تایم) به تاریخ شمسی خوانا
 */
function jdate($date, bool $withTime = false, bool $persianDigits = true): string
{
    if (!$date || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime((string) $date);
    if ($ts === false) {
        return '—';
    }
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $out = $jy . '/' . str_pad((string) $jm, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string) $jd, 2, '0', STR_PAD_LEFT);
    if ($withTime) {
        $out .= ' - ' . date('H:i', $ts);
    }
    return $persianDigits ? fa_digits($out) : $out;
}

/**
 * تاریخ شمسی کامل با نام ماه: ۱۰ آذر ۱۴۰۴
 */
function jdate_long($date, bool $withWeekday = false): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime((string) $date);
    if ($ts === false) {
        return '—';
    }
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $out = fa_digits($jd) . ' ' . jalali_month_name($jm) . ' ' . fa_digits($jy);
    if ($withWeekday) {
        $out = persian_weekday_name((int) date('w', $ts)) . '، ' . $out;
    }
    return $out;
}

/**
 * مقدار مناسب برای input تاریخ: 1404/09/10
 */
function jdate_input($date): string
{
    if (!$date) {
        return '';
    }
    $ts = strtotime((string) $date);
    if ($ts === false) {
        return '';
    }
    [$jy, $jm, $jd] = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    return $jy . '/' . str_pad((string) $jm, 2, '0', STR_PAD_LEFT) . '/' . str_pad((string) $jd, 2, '0', STR_PAD_LEFT);
}

/**
 * تبدیل ورودی تاریخ شمسی (یا میلادی) به Y-m-d میلادی برای ذخیره در دیتابیس
 * خروجی null در صورت خالی بودن، false در صورت نامعتبر بودن
 */
function parse_date_input($input)
{
    $input = trim(en_digits((string) $input));
    if ($input === '') {
        return null;
    }
    $input = str_replace(['-', '.', ' '], '/', $input);
    $parts = explode('/', $input);
    if (count($parts) !== 3) {
        return false;
    }
    $y = (int) $parts[0];
    $m = (int) $parts[1];
    $d = (int) $parts[2];
    if ($y <= 0 || $m < 1 || $m > 12 || $d < 1 || $d > 31) {
        return false;
    }
    if ($y > 1500) { // تاریخ میلادی وارد شده است
        if (!checkdate($m, $d, $y)) {
            return false;
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }
    if ($y < 1200) {
        return false;
    }
    [$gy, $gm, $gd] = jalali_to_gregorian($y, $m, $d);
    if (!checkdate($gm, $gd, $gy)) {
        return false;
    }
    // اعتبارسنجی دقیق: بازگشت به شمسی باید همان مقدار باشد
    [$jy, $jm, $jd] = gregorian_to_jalali($gy, $gm, $gd);
    if ($jy !== $y || $jm !== $m || $jd !== $d) {
        return false;
    }
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

function persian_weekdays(): array
{
    return [
        1 => 'شنبه', 2 => 'یکشنبه', 3 => 'دوشنبه', 4 => 'سه‌شنبه',
        5 => 'چهارشنبه', 6 => 'پنجشنبه', 7 => 'جمعه',
    ];
}

function persian_weekday_name(int $gregorianW): string
{
    $map = [0 => 2, 1 => 3, 2 => 4, 3 => 5, 4 => 6, 5 => 7, 6 => 1];
    $days = persian_weekdays();
    return $days[$map[$gregorianW] ?? 1];
}

function weekday_index_from_date($date): int
{
    $ts = strtotime((string) $date);
    $map = [0 => 2, 1 => 3, 2 => 4, 3 => 5, 4 => 6, 5 => 7, 6 => 1];
    return $map[(int) date('w', $ts === false ? time() : $ts)];
}

function format_days($days): string
{
    if (!$days) {
        return '—';
    }
    $list = is_array($days) ? $days : explode(',', (string) $days);
    $names = persian_weekdays();
    $out = [];
    foreach ($list as $d) {
        $d = (int) trim($d);
        if (isset($names[$d])) {
            $out[] = $names[$d];
        }
    }
    return $out ? implode('، ', $out) : '—';
}

function days_array($days): array
{
    if (!$days) {
        return [];
    }
    $list = is_array($days) ? $days : explode(',', (string) $days);
    return array_values(array_filter(array_map('intval', $list)));
}

function today_iso(): string
{
    return date('Y-m-d');
}

function now_iso(): string
{
    return date('Y-m-d H:i:s');
}

function days_until($date): int
{
    $ts = strtotime((string) $date);
    if ($ts === false) {
        return 0;
    }
    $today = strtotime(date('Y-m-d'));
    return (int) round(($ts - $today) / 86400);
}

function time_range($from, $to): string
{
    $out = substr((string) $from, 0, 5);
    if ($to) {
        $out .= ' تا ' . substr((string) $to, 0, 5);
    }
    return fa_digits($out);
}

/* -------------------------------------------------------------------------- */
/*  تنظیمات سامانه                                                           */
/* -------------------------------------------------------------------------- */

function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db_all('SELECT k, v FROM settings') as $row) {
                $cache[$row['k']] = $row['v'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function setting_set(string $key, $value): void
{
    $exists = db_val('SELECT COUNT(*) FROM settings WHERE k = ?', [$key]);
    if ($exists) {
        db_update('settings', ['v' => (string) $value], 'k = ?', [$key]);
    } else {
        db_insert('settings', ['k' => $key, 'v' => (string) $value]);
    }
}

/* -------------------------------------------------------------------------- */
/*  نام و آواتار                                                              */
/* -------------------------------------------------------------------------- */

function full_name(array $person): string
{
    $name = trim(($person['first_name'] ?? '') . ' ' . ($person['last_name'] ?? ''));
    return $name !== '' ? $name : 'بدون نام';
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name));
    if (!$parts) {
        return '؟';
    }
    $out = mb_substr($parts[0], 0, 1, 'UTF-8');
    if (count($parts) > 1) {
        $out .= mb_substr(end($parts), 0, 1, 'UTF-8');
    }
    return $out;
}

function avatar_color($seed): string
{
    $palette = ['#0e9f6e', '#2563eb', '#7c3aed', '#db2777', '#ea580c', '#0891b2', '#4d7c0f', '#b45309'];
    $hash = crc32((string) $seed);
    return $palette[$hash % count($palette)];
}

function avatar(array $person, string $size = ''): string
{
    $name = full_name($person);
    $cls = 'avatar' . ($size ? ' avatar-' . $size : '');
    $photo = $person['photo'] ?? '';
    if ($photo && is_file(APP_ROOT . '/storage/uploads/' . $photo)) {
        return '<span class="' . $cls . '"><img src="storage/uploads/' . e($photo) . '" alt="' . e($name) . '"></span>';
    }
    return '<span class="' . $cls . '" style="background:' . avatar_color($name) . '">' . e(initials($name)) . '</span>';
}

/* -------------------------------------------------------------------------- */
/*  نشان‌ها (Badge)                                                            */
/* -------------------------------------------------------------------------- */

function badge(string $label, string $tone = 'muted'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($label) . '</span>';
}

function athlete_status_badge($status): string
{
    $map = [
        'active' => ['فعال', 'success'],
        'inactive' => ['غیرفعال', 'muted'],
        'trial' => ['آزمایشی', 'warning'],
        'suspended' => ['تعلیق', 'danger'],
    ];
    [$label, $tone] = $map[$status] ?? ['نامشخص', 'muted'];
    return badge($label, $tone);
}

function enrollment_status_badge($status): string
{
    $map = [
        'active' => ['در حال انجام', 'success'],
        'completed' => ['تکمیل شده', 'info'],
        'cancelled' => ['لغو شده', 'danger'],
        'pending' => ['در انتظار', 'warning'],
    ];
    [$label, $tone] = $map[$status] ?? ['نامشخص', 'muted'];
    return badge($label, $tone);
}

function attendance_status_badge($status): string
{
    $map = [
        'present' => ['حاضر', 'success'],
        'absent' => ['غایب', 'danger'],
        'late' => ['تأخیر', 'warning'],
        'excused' => ['مرخصی', 'info'],
    ];
    [$label, $tone] = $map[$status] ?? ['ثبت نشده', 'muted'];
    return badge($label, $tone);
}

/* -------------------------------------------------------------------------- */
/*  آیکون‌ها                                                                   */
/* -------------------------------------------------------------------------- */

function icon(string $name, string $class = ''): string
{
    static $icons = null;
    if ($icons === null) {
        $icons = [
            'dashboard' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
            'athlete' => '<circle cx="12" cy="8" r="3.6"/><path d="M4.5 21c.7-3.6 3.8-5.6 7.5-5.6s6.8 2 7.5 5.6"/>',
            'athletes' => '<circle cx="9" cy="8" r="3.2"/><path d="M2.5 20c.6-3.2 3.2-5 6.5-5s5.9 1.8 6.5 5"/><path d="M16 5.2a3.2 3.2 0 0 1 0 6.1"/><path d="M18.2 15.4c2 .6 3.2 2.2 3.5 4.6"/>',
            'sports' => '<path d="M6.5 6.5v11M3.5 8.5v7M17.5 6.5v11M20.5 8.5v7M6.5 12h11"/>',
            'coach' => '<circle cx="12" cy="7.5" r="3.5"/><path d="M5 21c.6-4 3.4-6.2 7-6.2s6.4 2.2 7 6.2"/><path d="M9.5 3.6 12 2l2.5 1.6"/>',
            'classes' => '<rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10.5h17"/><path d="M8 15h2M14 15h2M8 18.5h2M14 18.5h2"/>',
            'enroll' => '<rect x="5" y="4" width="14" height="17" rx="2.5"/><path d="M9 4V2.8h6V4"/><path d="M9 10h6M9 14h6M9 18h3"/>',
            'attendance' => '<rect x="4" y="4" width="16" height="17" rx="2.5"/><path d="M8 3v3M16 3v3M4 9.5h16"/><path d="m8.5 15.2 2.2 2.2 4.3-4.3"/>',
            'progress' => '<path d="M3.5 20h17"/><path d="M6.5 16.5V12M11 16.5V7.5M15.5 16.5v-6M20 16.5V4.5"/>',
            'payments' => '<rect x="3" y="6" width="18" height="13" rx="3"/><path d="M3 10.5h18"/><circle cx="16.5" cy="15" r="1.2"/>',
            'reports' => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M7.5 16l3.5-4 3 2.5L19 8"/>',
            'users' => '<circle cx="12" cy="8" r="3.4"/><path d="M5 20.5c.6-3.6 3.4-5.6 7-5.6s6.4 2 7 5.6"/><path d="M17.5 3.6 19 5l2-2"/>',
            'settings' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H10a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V10a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
            'logout' => '<path d="M14 20H6.5A2.5 2.5 0 0 1 4 17.5v-11A2.5 2.5 0 0 1 6.5 4H14"/><path d="M17 8.5 20.5 12 17 15.5"/><path d="M10.5 12h10"/>',
            'plus' => '<path d="M12 5v14M5 12h14"/>',
            'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
            'edit' => '<path d="M4 20h4l10-10a2.5 2.5 0 0 0-3.5-3.5L4.5 16.5 4 20z"/><path d="M13.5 6.5 17.5 10.5"/>',
            'trash' => '<path d="M4 7h16"/><path d="M9 7V4.5h6V7"/><path d="M6 7l1 13h10l1-13"/><path d="M10 11v5M14 11v5"/>',
            'eye' => '<path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12z"/><circle cx="12" cy="12" r="3"/>',
            'download' => '<path d="M12 4v11"/><path d="m7.5 11 4.5 4.5L16.5 11"/><path d="M4.5 19.5h15"/>',
            'upload' => '<path d="M12 19V8"/><path d="m7.5 12 4.5-4.5L16.5 12"/><path d="M4.5 4.5h15"/>',
            'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
            'clock' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
            'phone' => '<path d="M6 3.5h3l1.5 4-2 1.5a11 11 0 0 0 5.5 5.5l1.5-2 4 1.5v3a2 2 0 0 1-2.2 2A16 16 0 0 1 4 5.7 2 2 0 0 1 6 3.5z"/>',
            'user' => '<circle cx="12" cy="8" r="3.6"/><path d="M4.8 20.5c.7-3.7 3.6-5.7 7.2-5.7s6.5 2 7.2 5.7"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/>',
            'calendar' => '<rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M8 3v4M16 3v4M3.5 10.5h17"/>',
            'check' => '<path d="m5 12.5 4.5 4.5L19 7"/>',
            'alert' => '<path d="M12 3.5 21 19.5H3z"/><path d="M12 9.5v4.2M12 16.6v.1"/>',
            'info' => '<circle cx="12" cy="12" r="8.5"/><path d="M12 11v5.5M12 7.6v.1"/>',
            'arrow-left' => '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
            'arrow-right' => '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
            'chevron-left' => '<path d="m14.5 6-6 6 6 6"/>',
            'chevron-right' => '<path d="m9.5 6 6 6-6 6"/>',
            'filter' => '<path d="M4 5.5h16l-6.5 7.5v5.5l-3 1.5v-7z"/>',
            'printer' => '<path d="M7 9V4h10v5"/><rect x="4" y="9" width="16" height="7" rx="2"/><path d="M7 14h10v6H7z"/>',
            'key' => '<circle cx="8" cy="15" r="3.5"/><path d="m10.5 12.5 6-6"/><path d="m14 5.5 3 3M16.5 3 20 6.5"/>',
            'image' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2.5"/><circle cx="9" cy="10" r="1.8"/><path d="m5 17.5 4.5-4.5 3 3 3-2.5 3.5 4"/>',
            'database' => '<ellipse cx="12" cy="6" rx="7.5" ry="3"/><path d="M4.5 6v6c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3V6"/><path d="M4.5 12v6c0 1.7 3.4 3 7.5 3s7.5-1.3 7.5-3v-6"/>',
            'refresh' => '<path d="M20 11a8 8 0 0 0-14-4.5L3.5 9"/><path d="M4 13a8 8 0 0 0 14 4.5L20.5 15"/><path d="M3.5 4.5V9H8M20.5 19.5V15H16"/>',
            'award' => '<circle cx="12" cy="9" r="5"/><path d="m8.5 13.5-1.5 7L12 18l5 2.5-1.5-7"/>',
            'target' => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.5"/><circle cx="12" cy="12" r="1"/>',
            'heart' => '<path d="M12 20s-7.5-4.6-7.5-9.4A4.1 4.1 0 0 1 12 7.5a4.1 4.1 0 0 1 7.5 3.1C19.5 15.4 12 20 12 20z"/>',
            'zap' => '<path d="M13 3 5.5 13.5H11l-1 7.5L18 10h-5.5z"/>',
            'scale' => '<rect x="3.5" y="4" width="17" height="16" rx="3"/><path d="M8 9.5a4.5 4.5 0 0 1 8 0"/><path d="m12 9.5 2.5 3"/>',
            'file' => '<path d="M6 3.5h7l5 5v12H6z"/><path d="M13 3.5v5h5"/><path d="M9 13h6M9 16.5h4"/>',
            'backup' => '<path d="M12 3.5v10"/><path d="m8 9.5 4 4 4-4"/><path d="M5 14.5v4A1.5 1.5 0 0 0 6.5 20h11a1.5 1.5 0 0 0 1.5-1.5v-4"/>',
            'external' => '<path d="M14 4h6v6"/><path d="m20 4-8.5 8.5"/><path d="M18 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h5"/>',
            'sparkle' => '<path d="M12 3.5 13.8 9l5.5 1.8-5.5 1.8L12 18l-1.8-5.4L4.7 10.8 10.2 9z"/>',
            'shield' => '<path d="M12 3 5 6v6c0 4.2 2.9 7.5 7 9 4.1-1.5 7-4.8 7-9V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
            'grid' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        ];
    }
    $path = $icons[$name] ?? $icons['info'];
    return '<svg class="icon' . ($class !== '' ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/* -------------------------------------------------------------------------- */
/*  آپلود تصویر                                                              */
/* -------------------------------------------------------------------------- */

function upload_error_message(int $code): string
{
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'حجم فایل بیشتر از حد مجاز سرور است.',
        UPLOAD_ERR_FORM_SIZE => 'حجم فایل بیشتر از حد مجاز فرم است.',
        UPLOAD_ERR_PARTIAL => 'فایل به‌طور کامل آپلود نشد.',
        UPLOAD_ERR_NO_FILE => 'فایلی انتخاب نشده است.',
        UPLOAD_ERR_NO_TMP_DIR => 'پوشه موقت سرور در دسترس نیست.',
        UPLOAD_ERR_CANT_WRITE => 'نوشتن فایل روی سرور ممکن نشد.',
    ];
    return $messages[$code] ?? 'خطای نامشخص در آپلود فایل.';
}

/**
 * ذخیره تصویر آپلود شده؛ نام فایل یا null برمی‌گرداند. در صورت خطا استثنا می‌اندازد.
 */
function save_upload(string $field, string $prefix = 'img'): ?string
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException(upload_error_message((int) $file['error']));
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('حجم تصویر نباید بیشتر از ۳ مگابایت باشد.');
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false) {
        throw new RuntimeException('فایل انتخاب‌شده تصویر معتبر نیست.');
    }
    $mime = $info['mime'] ?? '';
    $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($extMap[$mime])) {
        throw new RuntimeException('فقط تصویر با فرمت JPG، PNG یا WEBP مجاز است.');
    }
    $dir = APP_ROOT . '/storage/uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new RuntimeException('پوشه storage/uploads قابل نوشتن نیست.');
    }
    $name = $prefix . '-' . date('Ymd') . '-' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        if (!@copy($file['tmp_name'], $dir . '/' . $name)) {
            throw new RuntimeException('ذخیره تصویر روی سرور ممکن نشد.');
        }
    }
    return $name;
}

function delete_upload(?string $name): void
{
    if (!$name) {
        return;
    }
    $path = APP_ROOT . '/storage/uploads/' . basename($name);
    if (is_file($path)) {
        @unlink($path);
    }
}

/* -------------------------------------------------------------------------- */
/*  صفحه‌بندی                                                                  */
/* -------------------------------------------------------------------------- */

function paginate(int $total, int $perPage = 15): array
{
    $perPage = max(1, $perPage);
    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($pages, (int) get('p', 1)));
    $offset = ($page - 1) * $perPage;
    return [
        'total' => $total,
        'per_page' => $perPage,
        'page' => $page,
        'pages' => $pages,
        'offset' => $offset,
        'from' => $total === 0 ? 0 : $offset + 1,
        'to' => min($total, $offset + $perPage),
    ];
}

function pager(array $pg, string $page, array $params = []): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    $html = '<nav class="pager" aria-label="صفحه‌بندی">';
    $makeUrl = static function (int $p) use ($page, $params) {
        return url($page, array_merge($params, ['p' => $p]));
    };
    $html .= '<a class="pager-btn' . ($pg['page'] <= 1 ? ' disabled' : '') . '" href="' . e($makeUrl(max(1, $pg['page'] - 1))) . '">' . icon('chevron-right') . '</a>';
    $start = max(1, $pg['page'] - 2);
    $end = min($pg['pages'], $start + 4);
    $start = max(1, $end - 4);
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<a class="pager-btn' . ($i === $pg['page'] ? ' active' : '') . '" href="' . e($makeUrl($i)) . '">' . fa_digits($i) . '</a>';
    }
    $html .= '<a class="pager-btn' . ($pg['page'] >= $pg['pages'] ? ' disabled' : '') . '" href="' . e($makeUrl(min($pg['pages'], $pg['page'] + 1))) . '">' . icon('chevron-left') . '</a>';
    $html .= '<span class="pager-info">' . fa_digits($pg['from']) . ' تا ' . fa_digits($pg['to']) . ' از ' . fa_digits($pg['total']) . '</span>';
    $html .= '</nav>';
    return $html;
}

/* -------------------------------------------------------------------------- */
/*  خروجی CSV (سازگار با اکسل فارسی)                                          */
/* -------------------------------------------------------------------------- */

function csv_download(string $filename, array $headers, array $rows): void
{
    if (ob_get_level()) {
        ob_end_clean();
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($rows as $row) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

/* -------------------------------------------------------------------------- */
/*  نمودارهای SVG                                                             */
/* -------------------------------------------------------------------------- */

/**
 * نمودار خطی
 * $points = [['label' => '...', 'value' => 12.5], ...]
 */
function chart_line(array $points, array $opts = []): string
{
    if (!$points) {
        return '<div class="chart-empty">داده‌ای برای نمایش وجود ندارد.</div>';
    }
    $w = 720;
    $h = 240;
    $padL = 44;
    $padR = 16;
    $padT = 18;
    $padB = 34;
    $values = array_map(static function ($p) {
        return (float) $p['value'];
    }, $points);
    $max = max($values);
    $min = min($values);
    if ($opts['zero_min'] ?? true) {
        $min = min(0, $min);
    }
    if ($max == $min) {
        $max = $min + 10;
    }
    $span = $max - $min;
    $max += $span * 0.12;
    $span = $max - $min;
    $count = count($points);
    $stepX = $count > 1 ? ($w - $padL - $padR) / ($count - 1) : 0;
    $coords = [];
    foreach ($values as $i => $v) {
        $xPos = $count === 1 ? ($padL + ($w - $padL - $padR) / 2) : $padL + $i * $stepX;
        $yPos = $padT + ($h - $padT - $padB) * (1 - (($v - $min) / $span));
        $coords[] = [$xPos, $yPos];
    }
    $color = $opts['color'] ?? 'var(--emerald)';
    $gradId = 'grad' . substr(md5(json_encode($points) . $color), 0, 8);
    $path = '';
    $linePoints = '';
    foreach ($coords as $i => $c) {
        $linePoints .= ($i === 0 ? 'M' : 'L') . round($c[0], 1) . ' ' . round($c[1], 1) . ' ';
    }
    $areaPoints = $linePoints . 'L' . round(end($coords)[0], 1) . ' ' . ($h - $padB) . ' L' . round($coords[0][0], 1) . ' ' . ($h - $padB) . ' Z';
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img">';
    $svg .= '<defs><linearGradient id="' . $gradId . '" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' . $color . '" stop-opacity="0.28"/><stop offset="100%" stop-color="' . $color . '" stop-opacity="0"/></linearGradient></defs>';
    // خطوط افقی
    for ($i = 0; $i <= 4; $i++) {
        $yPos = $padT + (($h - $padT - $padB) / 4) * $i;
        $val = $max - ($span / 4) * $i;
        $svg .= '<line x1="' . $padL . '" y1="' . round($yPos, 1) . '" x2="' . ($w - $padR) . '" y2="' . round($yPos, 1) . '" class="chart-grid"/>';
        $svg .= '<text x="' . ($padL - 8) . '" y="' . round($yPos + 4, 1) . '" class="chart-axis" text-anchor="end">' . fa_digits(round($val, $val >= 100 ? 0 : 1)) . '</text>';
    }
    $svg .= '<path d="' . $areaPoints . '" fill="url(#' . $gradId . ')"/>';
    $svg .= '<path d="' . $linePoints . '" fill="none" stroke="' . $color . '" stroke-width="2.6" stroke-linejoin="round" stroke-linecap="round"/>';
    foreach ($coords as $i => $c) {
        $label = (string) ($points[$i]['label'] ?? '');
        $value = $points[$i]['value'];
        $svg .= '<g><circle cx="' . round($c[0], 1) . '" cy="' . round($c[1], 1) . '" r="3.6" fill="#fff" stroke="' . $color . '" stroke-width="2.2"><title>' . e($label . ': ' . fa_num($value, (float) $value == floor((float) $value) ? 0 : 1)) . '</title></circle></g>';
    }
    // برچسب‌های محور افقی
    $labelStep = max(1, (int) ceil($count / 7));
    foreach ($points as $i => $p) {
        if ($i % $labelStep !== 0 && $i !== $count - 1) {
            continue;
        }
        $svg .= '<text x="' . round($coords[$i][0], 1) . '" y="' . ($h - 12) . '" class="chart-axis" text-anchor="middle">' . e(fa_digits($p['label'])) . '</text>';
    }
    $svg .= '</svg>';
    return $svg;
}

/**
 * نمودار ستونی
 * $items = [['label' => '...', 'value' => 10], ...]
 */
function chart_bars(array $items, array $opts = []): string
{
    if (!$items) {
        return '<div class="chart-empty">داده‌ای برای نمایش وجود ندارد.</div>';
    }
    $w = 720;
    $h = 240;
    $padL = 44;
    $padR = 16;
    $padT = 20;
    $padB = 36;
    $max = max(array_map(static function ($i) {
        return (float) $i['value'];
    }, $items));
    $max = $max > 0 ? $max * 1.15 : 10;
    $count = count($items);
    $slot = ($w - $padL - $padR) / $count;
    $barW = min(46, $slot * 0.55);
    $color = $opts['color'] ?? 'var(--emerald)';
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img">';
    for ($i = 0; $i <= 4; $i++) {
        $yPos = $padT + (($h - $padT - $padB) / 4) * $i;
        $val = $max - ($max / 4) * $i;
        $svg .= '<line x1="' . $padL . '" y1="' . round($yPos, 1) . '" x2="' . ($w - $padR) . '" y2="' . round($yPos, 1) . '" class="chart-grid"/>';
        $svg .= '<text x="' . ($padL - 8) . '" y="' . round($yPos + 4, 1) . '" class="chart-axis" text-anchor="end">' . fa_digits(round($val)) . '</text>';
    }
    foreach ($items as $i => $item) {
        $value = (float) $item['value'];
        $barH = ($h - $padT - $padB) * ($value / $max);
        $xPos = $padL + $slot * $i + ($slot - $barW) / 2;
        $yPos = $h - $padB - $barH;
        $svg .= '<rect x="' . round($xPos, 1) . '" y="' . round($yPos, 1) . '" width="' . round($barW, 1) . '" height="' . round(max(2, $barH), 1) . '" rx="6" fill="' . $color . '" opacity="' . (0.55 + 0.45 * ($i % 3) / 2) . '"><title>' . e($item['label'] . ': ' . fa_num($item['value'])) . '</title></rect>';
        $label = mb_strlen((string) $item['label'], 'UTF-8') > 12 ? mb_substr((string) $item['label'], 0, 11, 'UTF-8') . '…' : (string) $item['label'];
        $svg .= '<text x="' . round($xPos + $barW / 2, 1) . '" y="' . ($h - 12) . '" class="chart-axis" text-anchor="middle">' . e(fa_digits($label)) . '</text>';
    }
    $svg .= '</svg>';
    return $svg;
}

/**
 * نمودار حلقه‌ای (Donut)
 * $items = [['label' => '...', 'value' => 4, 'color' => '#...'], ...]
 */
function chart_donut(array $items): string
{
    $total = array_sum(array_map(static function ($i) {
        return (float) $i['value'];
    }, $items));
    if ($total <= 0) {
        return '<div class="chart-empty">داده‌ای برای نمایش وجود ندارد.</div>';
    }
    $r = 54;
    $cx = 70;
    $cy = 70;
    $circumference = 2 * M_PI * $r;
    $offset = 0;
    $svg = '<svg class="donut" viewBox="0 0 140 140" role="img">';
    $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="#eef2f3" stroke-width="16"/>';
    foreach ($items as $item) {
        $value = (float) $item['value'];
        if ($value <= 0) {
            continue;
        }
        $portion = $value / $total;
        $dash = $portion * $circumference;
        $svg .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="' . $r . '" fill="none" stroke="' . e($item['color'] ?? '#0e9f6e') . '" stroke-width="16" stroke-dasharray="' . round($dash, 2) . ' ' . round($circumference - $dash, 2) . '" stroke-dashoffset="' . round(-$offset, 2) . '" stroke-linecap="butt" transform="rotate(-90 ' . $cx . ' ' . $cy . ')"><title>' . e($item['label']) . ': ' . fa_num($value) . '</title></circle>';
        $offset += $dash;
    }
    $svg .= '<text x="' . $cx . '" y="' . ($cy - 2) . '" text-anchor="middle" class="donut-total">' . fa_num($total) . '</text>';
    $svg .= '<text x="' . $cx . '" y="' . ($cy + 16) . '" text-anchor="middle" class="chart-axis">مجموع</text>';
    $svg .= '</svg>';
    return $svg;
}

function chart_legend(array $items): string
{
    $html = '<ul class="legend">';
    foreach ($items as $item) {
        $html .= '<li><span class="legend-dot" style="background:' . e($item['color'] ?? '#0e9f6e') . '"></span><span class="legend-label">' . e($item['label']) . '</span><span class="legend-value">' . fa_num($item['value']) . '</span></li>';
    }
    return $html . '</ul>';
}

/* -------------------------------------------------------------------------- */
/*  بازه ماه‌های شمسی                                                          */
/* -------------------------------------------------------------------------- */

function jalali_month_bounds(int $jy, int $jm): array
{
    $start = jalali_to_gregorian($jy, $jm, 1);
    if ($jm < 12) {
        $next = jalali_to_gregorian($jy, $jm + 1, 1);
    } else {
        $next = jalali_to_gregorian($jy + 1, 1, 1);
    }
    $startTs = strtotime(sprintf('%04d-%02d-%02d', $start[0], $start[1], $start[2]));
    $nextTs = strtotime(sprintf('%04d-%02d-%02d', $next[0], $next[1], $next[2]));
    return [date('Y-m-d', $startTs), date('Y-m-d', $nextTs - 86400)];
}

function last_jalali_months(int $count = 6): array
{
    [$jy, $jm] = gregorian_to_jalali((int) date('Y'), (int) date('n'), (int) date('j'));
    $out = [];
    for ($i = $count - 1; $i >= 0; $i--) {
        $m = $jm - $i;
        $y = $jy;
        while ($m <= 0) {
            $m += 12;
            $y--;
        }
        [$start, $end] = jalali_month_bounds($y, $m);
        $out[] = [
            'jy' => $y,
            'jm' => $m,
            'label' => jalali_month_name($m),
            'start' => $start,
            'end' => $end,
        ];
    }
    return $out;
}

/* -------------------------------------------------------------------------- */
/*  متفرقه                                                                     */
/* -------------------------------------------------------------------------- */

function excerpt($text, int $length = 60): string
{
    $text = trim((string) $text);
    if (mb_strlen($text, 'UTF-8') <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length, 'UTF-8') . '…';
}

function age_from_birth($birth): string
{
    if (!$birth) {
        return '—';
    }
    $ts = strtotime((string) $birth);
    if ($ts === false) {
        return '—';
    }
    $diff = (int) floor((time() - $ts) / (365.25 * 86400));
    return $diff > 0 && $diff < 120 ? fa_digits($diff) . ' سال' : '—';
}

function blood_types(): array
{
    return ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
}

function athlete_levels(): array
{
    return ['مبتدی' => 'مبتدی', 'متوسط' => 'متوسط', 'پیشرفته' => 'پیشرفته', 'حرفه‌ای' => 'حرفه‌ای'];
}

function class_levels(): array
{
    return ['همه سطوح' => 'همه سطوح', 'مبتدی' => 'مبتدی', 'متوسط' => 'متوسط', 'پیشرفته' => 'پیشرفته', 'حرفه‌ای' => 'حرفه‌ای'];
}

function payment_types(): array
{
    return [
        'registration' => 'ثبت‌نام',
        'monthly' => 'شهریه',
        'private' => 'آموزش خصوصی',
        'equipment' => 'تجهیزات',
        'other' => 'سایر',
    ];
}

function payment_methods(): array
{
    return ['cash' => 'نقدی', 'card' => 'کارت به کارت', 'online' => 'آنلاین', 'pos' => 'کارت‌خوان'];
}

function role_label(string $role): string
{
    $roles = ['admin' => 'مدیر سامانه', 'staff' => 'کارمند', 'coach' => 'مربی'];
    return $roles[$role] ?? $role;
}

function role_badge(string $role): string
{
    $tone = ['admin' => 'danger', 'staff' => 'info', 'coach' => 'success'][$role] ?? 'muted';
    return badge(role_label($role), $tone);
}

function selected($a, $b): string
{
    return (string) $a === (string) $b ? ' selected' : '';
}

function checked($cond): string
{
    return $cond ? ' checked' : '';
}

function active_nav(string $page, string $current): string
{
    return $page === $current ? ' active' : '';
}

function json_for_js($data): string
{
    return e(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}
