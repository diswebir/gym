<?php
declare(strict_types=1);

function app_config(?string $key = null, $default = null)
{
    $config = $GLOBALS['app_config'];
    if ($key === null) {
        return $config;
    }
    return $config[$key] ?? $default;
}

function is_installed(): bool
{
    return !empty($GLOBALS['app_config']['installed']);
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function text_substr(string $value, int $start, ?int $length = null): string
{
    if (function_exists('mb_substr')) {
        return $length === null ? mb_substr($value, $start) : mb_substr($value, $start, $length);
    }
    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    if ($characters === false) {
        return $length === null ? substr($value, $start) : substr($value, $start, $length);
    }
    $length = $length ?? max(0, count($characters) - $start);
    return implode('', array_slice($characters, $start, $length));
}

function text_strlen(string $value): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($value);
    }
    $characters = preg_split('//u', $value, -1, PREG_SPLIT_NO_EMPTY);
    return $characters === false ? strlen($value) : count($characters);
}

function url(string $route = '', array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return 'index.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/');
}

function redirect(string $route, array $params = []): void
{
    header('Location: ' . url($route, $params));
    exit;
}

function redirect_to(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function old(string $key, $default = '')
{
    $old = $_SESSION['old'] ?? [];
    return is_array($old) && array_key_exists($key, $old) ? $old[$key] : $default;
}

function clear_old(): void
{
    unset($_SESSION['old']);
}

function remember_old(array $data): void
{
    $_SESSION['old'] = $data;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $token = $_POST['_token'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        set_flash('error', 'نشست صفحه منقضی شده است. لطفاً دوباره تلاش کنید.');
        redirect_to($_SERVER['HTTP_REFERER'] ?? url('dashboard'));
    }
}

function current_user(): ?array
{
    static $user = null;
    static $loaded = false;
    if ($loaded) {
        return $user;
    }
    $loaded = true;
    if (empty($_SESSION['user_id']) || !is_installed()) {
        return null;
    }
    try {
        $stmt = db()->prepare('SELECT id, name, username, role, active FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([(int)$_SESSION['user_id']]);
        $user = $stmt->fetch() ?: null;
        if ($user && empty($user['active'])) {
            unset($_SESSION['user_id']);
            $user = null;
        }
    } catch (Throwable $e) {
        $user = null;
    }
    return $user;
}

function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('error', 'برای دسترسی به پنل مدیریت وارد شوید.');
        redirect('login');
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$user['id'];
    unset($_SESSION['old']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function log_activity(string $action, string $entityType, $entityId, string $description): void
{
    try {
        $user = current_user();
        $stmt = db()->prepare('INSERT INTO activities (user_id, action, entity_type, entity_id, description, created_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$user['id'] ?? null, $action, $entityType, $entityId !== null ? (int)$entityId : null, $description, date('Y-m-d H:i:s')]);
    } catch (Throwable $e) {
        // Activity history must never block the main operation.
    }
}

function fa_digits($value): string
{
    return str_replace(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'], (string)$value);
}

function fa_number($value): string
{
    return fa_digits(number_format((float)$value));
}

/** Convert a Gregorian date to the Jalali calendar (algorithm by jdf.scr.ir). */
function gregorian_to_jalali(int $gy, int $gm, int $gd): array
{
    $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    $gy2 = $gm > 2 ? $gy + 1 : $gy;
    $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400) + $gDaysInMonth[$gm - 1] + $gd;
    $jy = -1595 + 33 * intdiv($days, 12053);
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
    return [$jy, $jm, $jd];
}

function fa_date($date, string $format = 'Y/m/d'): string
{
    if (!$date) {
        return '—';
    }
    $timestamp = is_numeric($date) ? (int)$date : strtotime((string)$date);
    if (!$timestamp) {
        return (string)$date;
    }
    [$jy, $jm, $jd] = gregorian_to_jalali((int)date('Y', $timestamp), (int)date('n', $timestamp), (int)date('j', $timestamp));
    $weekdays = ['یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه', 'شنبه'];
    $replacements = [
        'Y' => (string)$jy,
        'm' => str_pad((string)$jm, 2, '0', STR_PAD_LEFT),
        'd' => str_pad((string)$jd, 2, '0', STR_PAD_LEFT),
        'l' => $weekdays[(int)date('w', $timestamp)],
        'H' => date('H', $timestamp),
        'i' => date('i', $timestamp),
        's' => date('s', $timestamp),
    ];
    return strtr($format, $replacements);
}

function fa_datetime($date): string
{
    return fa_date($date, 'Y/m/d - H:i');
}

function status_label(string $status): string
{
    $labels = [
        'active' => 'فعال', 'inactive' => 'غیرفعال', 'completed' => 'تکمیل‌شده',
        'cancelled' => 'لغو شده', 'unpaid' => 'پرداخت نشده', 'paid' => 'پرداخت شده',
        'present' => 'حاضر', 'absent' => 'غایب', 'late' => 'تأخیر', 'excused' => 'موجه',
    ];
    return $labels[$status] ?? $status;
}

function status_class(string $status): string
{
    return in_array($status, ['active', 'paid', 'present', 'completed'], true) ? 'success' : (in_array($status, ['unpaid', 'absent', 'cancelled', 'inactive'], true) ? 'danger' : 'warning');
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    return e(text_substr($parts[0] ?? 'ب', 0, 1) . (isset($parts[1]) ? text_substr($parts[1], 0, 1) : ''));
}

function day_name(string $day): string
{
    $days = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
    return $days[(int)$day] ?? $day;
}

function render(string $view, array $data = []): void
{
    extract($data, EXTR_SKIP);
    $viewFile = ROOT_DIR . '/app/views/' . $view . '.php';
    if (!is_file($viewFile)) {
        throw new RuntimeException('View not found: ' . $view);
    }
    $fullPage = in_array($view, ['login', 'install/index'], true);
    if ($fullPage) {
        require $viewFile;
        return;
    }
    ob_start();
    require $viewFile;
    $content = ob_get_clean();
    $user = $data['user'] ?? current_user();
    $title = $data['title'] ?? 'پنل مدیریت';
    require ROOT_DIR . '/app/views/layout.php';
}

function pagination_count(int $total, int $perPage = 20): int
{
    return max(1, (int)ceil($total / $perPage));
}
