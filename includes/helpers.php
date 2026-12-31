<?php
/**
 * توابع کمکی عمومی
 */

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function clean($value, bool $trim = true): string
{
    $value = is_string($value) ? $value : '';
    $value = str_replace("\0", '', $value);
    return $trim ? trim($value) : $value;
}

function base_url(): string
{
    return defined('BASE_URL') ? BASE_URL : '/';
}

function url(string $page = 'dashboard', array $params = []): string
{
    if ($page === '') {
        return base_url();
    }
    $params = array_merge(['page' => $page], $params);
    return base_url() . 'index.php?' . http_build_query($params);
}

function asset(string $path): string
{
    return base_url() . 'assets/' . ltrim($path, '/');
}

function redirect(string $location): void
{
    if (!headers_sent()) {
        header('Location: ' . $location);
    } else {
        echo '<script>location.href=' . json_encode($location) . '</script>';
    }
    exit;
}

/* -------------------------------------------------------------------------- */
/* امنیت: CSRF و وارد کردن داده                                                */
/* -------------------------------------------------------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        http_response_code(403);
        exit('درخواست نامعتبر است (خطای امنیتی CSRF). لطفاً صفحه را دوباره بارگذاری کنید.');
    }
}

function post(string $key, $default = '')
{
    return $_POST[$key] ?? $default;
}

function get(string $key, $default = '')
{
    return $_GET[$key] ?? $default;
}

function post_int(string $key, int $default = 0): int
{
    return (int) post($key, $default);
}

function get_int(string $key, int $default = 0): int
{
    return (int) get($key, $default);
}

/* -------------------------------------------------------------------------- */
/* پیام‌های لحظه‌ای و مقادیر فرم                                               */
/* -------------------------------------------------------------------------- */

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'][] = ['message' => $message, 'type' => $type];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($items) ? $items : [];
}

function old(string $key, $default = '')
{
    return $_SESSION['old_input'][$key] ?? $default;
}

function set_old(array $data): void
{
    $_SESSION['old_input'] = $data;
}

function clear_old(): void
{
    unset($_SESSION['old_input']);
}

/* -------------------------------------------------------------------------- */
/* تاریخ و تقویم فارسی                                                        */
/* -------------------------------------------------------------------------- */

function persian_digits($value): string
{
    $map = ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹'];
    return strtr((string) $value, $map);
}

function jalali_from_gregorian(int $gy, int $gm, int $gd): array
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
    $jm = 1;
    for (; $jm <= 12; $jm++) {
        $limit = ($jm <= 6) ? 31 : 30;
        if ($days < $limit) {
            break;
        }
        $days -= $limit;
    }
    return [$jy, $jm, $days + 1];
}

function persian_date($date, bool $withTime = false, bool $digits = true): string
{
    if (!$date || $date === '0000-00-00') {
        return '—';
    }
    $ts = is_numeric($date) ? (int) $date : strtotime((string) $date);
    if ($ts === false) {
        return e($date);
    }
    $months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
               'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    [$jy, $jm, $jd] = jalali_from_gregorian((int) date('Y', $ts), (int) date('n', $ts), (int) date('j', $ts));
    $out = $jd . ' ' . $months[$jm - 1] . ' ' . $jy;
    if ($withTime) {
        $out .= ' · ' . date('H:i', $ts);
    }
    return $digits ? persian_digits($out) : $out;
}

function today(): string
{
    return date('Y-m-d');
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

const WEEK_DAYS = [
    0 => 'شنبه', 1 => 'یکشنبه', 2 => 'دوشنبه', 3 => 'سه‌شنبه',
    4 => 'چهارشنبه', 5 => 'پنجشنبه', 6 => 'جمعه',
];

function day_name(int $day): string
{
    return WEEK_DAYS[$day] ?? '—';
}

function days_label($days): string
{
    if (!$days) {
        return '—';
    }
    $list = array_filter(array_map('intval', explode(',', (string) $days)), fn($d) => $d >= 0 && $d <= 6);
    sort($list);
    $names = array_map(fn($d) => day_name($d), $list);
    return implode('، ', $names);
}

function today_day_index(): int
{
    // php date('w'): 0=یکشنبه ... 6=شنبه  =>  تبدیل به 0=شنبه ... 6=جمعه
    return ((int) date('w') + 6) % 7;
}

/* -------------------------------------------------------------------------- */
/* برچسب وضعیت‌ها                                                             */
/* -------------------------------------------------------------------------- */

const STATUS_MAP = [
    'active'      => ['فعال', 'success'],
    'inactive'    => ['غیرفعال', 'muted'],
    'paused'      => ['معلق', 'warning'],
    'scheduled'   => ['برنامه‌ریزی‌شده', 'info'],
    'completed'   => ['پایان‌یافته', 'primary'],
    'cancelled'   => ['لغوشده', 'danger'],
    'present'     => ['حاضر', 'success'],
    'absent'      => ['غایب', 'danger'],
    'late'        => ['دیرآمد', 'warning'],
    'excused'     => ['موجه', 'info'],
    'dropped'     => ['انصرافی', 'muted'],
    'in_progress' => ['در حال انجام', 'info'],
    'achieved'    => ['محقق‌شده', 'success'],
    'admin'       => ['مدیر', 'primary'],
    'coach'       => ['مربی', 'info'],
    'athlete'     => ['ورزشکار', 'success'],
];

function status_badge(string $status): string
{
    [$label, $tone] = STATUS_MAP[$status] ?? [e($status), 'muted'];
    return '<span class="badge badge-' . $tone . '">' . e($label) . '</span>';
}

/* -------------------------------------------------------------------------- */
/* تنظیمات باشگاه و گزارش فعالیت                                              */
/* -------------------------------------------------------------------------- */

function setting(string $key, string $default = ''): string
{
    global $__settings;
    if (!is_array($__settings)) {
        $__settings = [];
        try {
            foreach (fetch_all('SELECT setting_key, setting_value FROM {prefix}settings') as $row) {
                $__settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $__settings = [];
        }
    }
    return $__settings[$key] ?? $default;
}

function save_setting(string $key, string $value): void
{
    global $__settings;
    $exists = fetch_column('SELECT COUNT(*) FROM {prefix}settings WHERE setting_key = ?', [$key]);
    if ($exists) {
        db_update('settings', ['setting_value' => $value], 'setting_key = :k', [':k' => $key]);
    } else {
        db_insert('settings', ['setting_key' => $key, 'setting_value' => $value]);
    }
    $__settings[$key] = $value;
}

function log_action(string $action, string $entity = '', int $entityId = 0, string $details = ''): void
{
    try {
        db_insert('audit_logs', [
            'user_id'    => current_user()['id'] ?? null,
            'action'     => $action,
            'entity'     => $entity,
            'entity_id'  => $entityId,
            'details'    => $details,
            'created_at' => now(),
        ]);
    } catch (Throwable $e) {
        // ثبت فعالیت نباید جریان کار را متوقف کند
    }
}

function option_list(array $rows, $selected, string $labelKey = 'name', string $valueKey = 'id', string $placeholder = 'انتخاب کنید'): string
{
    $html = '<option value="">' . e($placeholder) . '</option>';
    foreach ($rows as $row) {
        $sel = ((string) $row[$valueKey] === (string) $selected) ? ' selected' : '';
        $html .= '<option value="' . e($row[$valueKey]) . '"' . $sel . '>' . e($row[$labelKey]) . '</option>';
    }
    return $html;
}

function truncate_text($text, int $len = 60): string
{
    $text = trim(strip_tags((string) ($text ?? '')));
    return mb_strlen($text, 'UTF-8') > $len ? mb_substr($text, 0, $len, 'UTF-8') . '…' : $text;
}

function safe_filename(string $name): string
{
    return preg_replace('/[^a-zA-Z0-9._-]/', '_', $name) ?: 'backup';
}
