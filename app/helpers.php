<?php
/**
 * توابع کمکی عمومی سامانه مدیریت باشگاه
 * سازگار با PHP 7.4 و بالاتر
 */

if (!function_exists('str_contains')) {
    function str_contains($haystack, $needle)
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

if (!function_exists('str_starts_with')) {
    function str_starts_with($haystack, $needle)
    {
        return strncmp($haystack, $needle, strlen($needle)) === 0;
    }
}

/** خروجی امن HTML */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** مسیر پایه برنامه (برای نصب در زیرپوشه) */
function base_path()
{
    static $base = null;
    if ($base === null) {
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
        $base = ($dir === '/' || $dir === '.' || $dir === '') ? '' : rtrim($dir, '/');
    }
    return $base;
}

/** ساخت آدرس داخلی برنامه */
function url($route, array $params = array())
{
    $query = array_merge(array('r' => $route), $params);
    return base_path() . '/index.php?' . http_build_query($query);
}

/** آدرس فایل‌های استاتیک */
function asset($path)
{
    return base_path() . '/assets/' . ltrim($path, '/');
}

/** هدایت و پایان اسکریپت */
function redirect($route, array $params = array())
{
    header('Location: ' . url($route, $params));
    exit;
}

/** ریدایرکت به یک آدرس دلخواه */
function redirect_raw($location)
{
    header('Location: ' . $location);
    exit;
}

/** پیام موقت (فلش) */
function flash($type, $message)
{
    if (!isset($_SESSION['_flash'])) {
        $_SESSION['_flash'] = array();
    }
    $_SESSION['_flash'][] = array('type' => $type, 'message' => $message);
}

/** دریافت و پاک‌سازی پیام‌های موقت */
function take_flashes()
{
    $items = isset($_SESSION['_flash']) ? $_SESSION['_flash'] : array();
    unset($_SESSION['_flash']);
    return $items;
}

/** نگه‌داشتن مقادیر فرم برای نمایش مجدد */
function with_input(array $data)
{
    $_SESSION['_old'] = $data;
}

function old($key, $default = '')
{
    if (isset($_SESSION['_old']) && array_key_exists($key, $_SESSION['_old'])) {
        return $_SESSION['_old'][$key];
    }
    return $default;
}

function clear_old()
{
    unset($_SESSION['_old']);
}

/** توکن CSRF */
function csrf_token()
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['_csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify()
{
    $sent = isset($_POST['_token']) ? (string) $_POST['_token'] : '';
    if ($sent === '' || empty($_SESSION['_csrf']) || !hash_equals((string) $_SESSION['_csrf'], $sent)) {
        http_response_code(419);
        flash('danger', 'نشست شما منقضی شده است. لطفاً دوباره تلاش کنید.');
        redirect('dashboard');
    }
}

/** دریافت مقدار POST/GET به صورت رشته */
function input($key, $default = '')
{
    if (isset($_POST[$key])) {
        $v = $_POST[$key];
    } elseif (isset($_GET[$key])) {
        $v = $_GET[$key];
    } else {
        return $default;
    }
    return is_string($v) ? trim($v) : $v;
}

function post($key, $default = '')
{
    if (!isset($_POST[$key])) {
        return $default;
    }
    $v = $_POST[$key];
    return is_string($v) ? trim($v) : $v;
}

function get_param($key, $default = '')
{
    if (!isset($_GET[$key])) {
        return $default;
    }
    $v = $_GET[$key];
    return is_string($v) ? trim($v) : $v;
}

function int_param($key, $default = 0)
{
    $v = get_param($key, '');
    return $v === '' ? $default : (int) $v;
}

function is_post()
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST';
}

/* ------------------------------------------------------------------ */
/* اعداد و ارقام فارسی                                                 */
/* ------------------------------------------------------------------ */

function fa_num($value)
{
    $en = array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9');
    $fa = array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹');
    return str_replace($en, $fa, (string) $value);
}

/** تبدیل ارقام فارسی/عربی به لاتین */
function en_digits($value)
{
    $value = str_replace(array('۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'), array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9'), (string) $value);
    $value = str_replace(array('٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'), array('0', '1', '2', '3', '4', '5', '6', '7', '8', '9'), $value);
    return $value;
}

/**
 * تاریخ پیش‌فرض فیلد (شمسی) برای نمایش در فرم‌ها
 * ورودی میلادی ISO، خروجی رشته شمسی 1404/10/10
 */
function fa_date_input($iso)
{
    if ($iso === null || $iso === '' || $iso === '0000-00-00') {
        return '';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return '';
    }
    list($jy, $jm, $jd) = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    return sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
}

function fmt_num($value, $decimals = 0)
{
    if ($value === null || $value === '') {
        return '—';
    }
    return fa_num(str_replace('.', '٫', number_format((float) $value, $decimals, '.', ',')));
}

function fmt_money($value)
{
    if ($value === null || $value === '') {
        return '—';
    }
    return fa_num(number_format((float) $value, 0, '.', ',')) . ' ' . setting('currency', 'تومان');
}

function fmt_int($value)
{
    return fa_num(number_format((float) $value, 0, '.', ','));
}

/* ------------------------------------------------------------------ */
/* تاریخ شمسی (جلالی)                                                  */
/* ------------------------------------------------------------------ */

function gregorian_to_jalali($gy, $gm, $gd)
{
    $gy = (int) $gy;
    $gm = (int) $gm;
    $gd = (int) $gd;
    $g_d_m = array(0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334);
    $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
    $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gd + $g_d_m[$gm - 1];
    $jy = -1595 + (33 * intdiv($days, 12053));
    $days %= 12053;
    $jy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $jy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    if ($days < 186) {
        $jm = 1 + intdiv($days, 31);
        $jd = 1 + ($days % 31);
    } else {
        $jm = 7 + intdiv($days - 186, 30);
        $jd = 1 + (($days - 186) % 30);
    }
    return array($jy, $jm, $jd);
}

function jalali_to_gregorian($jy, $jm, $jd)
{
    $jy = (int) $jy;
    $jm = (int) $jm;
    $jd = (int) $jd;
    $jy += 1595;
    $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8) + intdiv(($jy % 33) + 3, 4) + $jd + (($jm < 7) ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);
    $gy = 400 * intdiv($days, 146097);
    $days %= 146097;
    if ($days > 36524) {
        $gy += 100 * intdiv(--$days, 36524);
        $days %= 36524;
        if ($days >= 365) {
            $days++;
        }
    }
    $gy += 4 * intdiv($days, 1461);
    $days %= 1461;
    if ($days > 365) {
        $gy += intdiv($days - 1, 365);
        $days = ($days - 1) % 365;
    }
    $gd = $days + 1;
    $leap = (($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0);
    $sal_a = array(0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31);
    $gm = 0;
    for ($gm = 1; $gm <= 12 && $gd > $sal_a[$gm]; $gm++) {
        $gd -= $sal_a[$gm];
    }
    return array($gy, $gm, $gd);
}

/** نمایش تاریخ ذخیره‌شده (میلادی ISO) به صورت شمسی */
function fmt_date($iso, $withTime = false)
{
    if ($iso === null || $iso === '' || $iso === '0000-00-00' || $iso === '0000-00-00 00:00:00') {
        return '—';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return '—';
    }
    list($jy, $jm, $jd) = gregorian_to_jalali((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $out = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);
    if ($withTime) {
        $out .= ' - ' . date('H:i', $ts);
    }
    return fa_num($out);
}

/** تاریخ امروز به ISO */
function today_iso()
{
    return date('Y-m-d');
}

/**
 * تبدیل ورودی تاریخ (شمسی یا میلادی) به ISO میلادی
 * ورودی‌های قابل قبول: 1404/10/10 ، 1404-10-10 ، 2025-12-31
 */
function parse_date($input)
{
    $input = trim(en_digits((string) $input));
    $input = str_replace(array('\\', '.'), array('/', '/'), $input);
    if ($input === '') {
        return null;
    }
    $parts = preg_split('/[\/\-]/', $input);
    if (!$parts || count($parts) !== 3) {
        return null;
    }
    $y = (int) $parts[0];
    $m = (int) $parts[1];
    $d = (int) $parts[2];
    if ($m < 1 || $m > 12 || $d < 1 || $d > 31) {
        return null;
    }
    if ($y >= 1700) {
        if (!checkdate($m, $d, $y)) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $y, $m, $d);
    }
    if ($y < 1200 || $y > 1600) {
        return null;
    }
    // اعتبارسنجی روزهای ماه شمسی
    if ($m <= 6 && $d > 31) {
        return null;
    }
    if ($m >= 7 && $m <= 11 && $d > 30) {
        return null;
    }
    if ($m === 12 && $d > 30) {
        return null;
    }
    list($gy, $gm, $gd) = jalali_to_gregorian($y, $m, $d);
    if (!checkdate($gm, $gd, $gy)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
}

/** تبدیل زمان HH:MM به شکل معتبر */
function parse_time($input)
{
    $input = trim(en_digits((string) $input));
    if ($input === '') {
        return null;
    }
    if (!preg_match('/^(\d{1,2}):(\d{2})/', $input, $m)) {
        return null;
    }
    $h = (int) $m[1];
    $i = (int) $m[2];
    if ($h > 23 || $i > 59) {
        return null;
    }
    return sprintf('%02d:%02d', $h, $i);
}

function fmt_time($time)
{
    if ($time === null || $time === '') {
        return '—';
    }
    return fa_num(substr((string) $time, 0, 5));
}

/** سن از تاریخ تولد */
function age_from_birth($iso)
{
    if (!$iso) {
        return null;
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return null;
    }
    return (int) floor((time() - $ts) / (365.25 * 24 * 3600));
}

/* ------------------------------------------------------------------ */
/* روزهای هفته                                                         */
/* ------------------------------------------------------------------ */

function week_days()
{
    return array(0 => 'شنبه', 1 => 'یکشنبه', 2 => 'دوشنبه', 3 => 'سه‌شنبه', 4 => 'چهارشنبه', 5 => 'پنجشنبه', 6 => 'جمعه');
}

/** ایندکس روز هفته فارسی برای تاریخ امروز (۰ = شنبه) */
function today_dow()
{
    $w = (int) date('w'); // 0=Sunday ... 6=Saturday
    return ($w + 1) % 7;  // 0=Saturday ... 6=Friday
}

function day_name($index)
{
    $days = week_days();
    $index = (int) $index;
    return isset($days[$index]) ? $days[$index] : '';
}

function normalize_days($value)
{
    $list = is_array($value) ? $value : explode(',', (string) $value);
    $clean = array();
    foreach ($list as $d) {
        $d = trim(en_digits((string) $d));
        if ($d === '' || !ctype_digit($d)) {
            continue;
        }
        $d = (int) $d;
        if ($d >= 0 && $d <= 6 && !in_array($d, $clean, true)) {
            $clean[] = $d;
        }
    }
    sort($clean);
    return $clean;
}

function format_days($csv)
{
    $clean = normalize_days($csv);
    if (!$clean) {
        return '—';
    }
    $names = array();
    foreach ($clean as $d) {
        $names[] = day_name($d);
    }
    return implode('، ', $names);
}

/* ------------------------------------------------------------------ */
/* برچسب‌ها                                                            */
/* ------------------------------------------------------------------ */

function role_label($role)
{
    $map = array('admin' => 'مدیر سامانه', 'manager' => 'مدیر باشگاه', 'coach' => 'مربی');
    return isset($map[$role]) ? $map[$role] : $role;
}

function level_label($level)
{
    $map = array('beginner' => 'مبتدی', 'intermediate' => 'متوسط', 'advanced' => 'پیشرفته', 'pro' => 'حرفه‌ای');
    return isset($map[$level]) ? $map[$level] : $level;
}

function gender_label($g)
{
    return $g === 'female' ? 'خانم' : 'آقا';
}

function athlete_status_label($s)
{
    $map = array('active' => 'فعال', 'inactive' => 'غیرفعال', 'archived' => 'بایگانی');
    return isset($map[$s]) ? $map[$s] : $s;
}

function class_status_label($s)
{
    $map = array('planned' => 'در حال برنامه‌ریزی', 'active' => 'در حال برگزاری', 'finished' => 'پایان‌یافته', 'cancelled' => 'لغو شده');
    return isset($map[$s]) ? $map[$s] : $s;
}

function enroll_status_label($s)
{
    $map = array('active' => 'فعال', 'completed' => 'تکمیل‌شده', 'cancelled' => 'لغو شده');
    return isset($map[$s]) ? $map[$s] : $s;
}

function badge_class($status)
{
    $map = array(
        'active' => 'badge-success',
        'inactive' => 'badge-muted',
        'archived' => 'badge-muted',
        'planned' => 'badge-info',
        'finished' => 'badge-muted',
        'cancelled' => 'badge-danger',
        'completed' => 'badge-info',
        'beginner' => 'badge-info',
        'intermediate' => 'badge-success',
        'advanced' => 'badge-warn',
        'pro' => 'badge-purple',
        'male' => 'badge-info',
        'female' => 'badge-purple',
        'present' => 'badge-success',
        'absent' => 'badge-danger',
        'excused' => 'badge-warn',
    );
    return isset($map[$status]) ? $map[$status] : 'badge-muted';
}

function payment_method_label($m)
{
    $map = array('cash' => 'نقدی', 'card' => 'کارت‌خوان', 'online' => 'پرداخت آنلاین', 'transfer' => 'کارت به کارت', 'cheque' => 'چک');
    return isset($map[$m]) ? $map[$m] : (string) $m;
}

/** حروف اول نام برای آواتار */
function initials($first, $last = '')
{
    $f = trim((string) $first);
    $l = trim((string) $last);
    $out = '';
    if ($f !== '') {
        $out .= mb_substr($f, 0, 1, 'UTF-8');
    }
    if ($l !== '') {
        $out .= mb_substr($l, 0, 1, 'UTF-8');
    }
    return $out !== '' ? $out : '؟';
}

function full_name($first, $last)
{
    return trim((string) $first . ' ' . (string) $last);
}

/* ------------------------------------------------------------------ */
/* صفحه‌بندی                                                           */
/* ------------------------------------------------------------------ */

function paginate($total, $perPage, $page)
{
    $total = (int) $total;
    $perPage = max(1, (int) $perPage);
    $pages = (int) ceil($total / $perPage);
    if ($pages < 1) {
        $pages = 1;
    }
    $page = (int) $page;
    if ($page < 1) {
        $page = 1;
    }
    if ($page > $pages) {
        $page = $pages;
    }
    return array(
        'total' => $total,
        'per_page' => $perPage,
        'page' => $page,
        'pages' => $pages,
        'offset' => ($page - 1) * $perPage,
    );
}

/** رندر یک قالب */
function view($template, array $data = array())
{
    $file = APP_ROOT . '/app/views/' . $template . '.php';
    if (!is_file($file)) {
        http_response_code(500);
        echo 'قالب یافت نشد: ' . e($template);
        exit;
    }
    extract($data, EXTR_SKIP);
    ob_start();
    include $file;
    $content = ob_get_clean();
    $layoutFile = APP_ROOT . '/app/views/layout.php';
    include $layoutFile;
    clear_old();
}

/** رندر بدون قالب (برای ورود و صفحات مستقل) */
function view_plain($template, array $data = array())
{
    $file = APP_ROOT . '/app/views/' . $template . '.php';
    if (!is_file($file)) {
        http_response_code(500);
        echo 'قالب یافت نشد: ' . e($template);
        exit;
    }
    extract($data, EXTR_SKIP);
    include $file;
    clear_old();
}

function json_response($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** بررسی رشته خالی نبودن */
function filled($v)
{
    return $v !== null && trim((string) $v) !== '';
}

/** محدود کردن طول رشته */
function limit_str($value, $max)
{
    return mb_substr((string) $value, 0, $max, 'UTF-8');
}
