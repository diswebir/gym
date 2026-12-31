<?php
declare(strict_types=1);

// ---------- Strings / i18n ----------

function t(string $key, array $vars = []): string
{
    static $lang = null;
    if ($lang === null) {
        $lang = require APP_PATH . '/lang/fa.php';
    }
    $s = $lang[$key] ?? $key;
    foreach ($vars as $k => $v) {
        $s = str_replace('{' . $k . '}', (string)$v, $s);
    }
    return $s;
}

/** HTML-escape for text and attribute contexts. */
function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Latin digits -> Persian digits (display only). */
function fa($value): string
{
    return strtr((string)($value ?? ''), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
        '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', '.' => '٫']);
}

/** Escape + Persian digits, the common view case. */
function efa($value): string
{
    return e(fa($value));
}

/** Persian (۰-۹) and Arabic-Indic (٠-٩) digits -> Latin; used on every numeric input boundary. */
function to_latin_digits(string $s): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        for ($i = 0; $i < 10; $i++) {
            $map[$fa[$i]] = (string)$i;
            $map[$ar[$i]] = (string)$i;
        }
        $map['٫'] = '.';
        $map['٬'] = '';
    }
    return strtr($s, $map);
}

/** Normalise Arabic letter variants to Persian ones (ي->ی, ك->ک) for consistent search/storage. */
function normalize_fa(string $s): string
{
    return trim(strtr($s, ['ي' => 'ی', 'ك' => 'ک', 'ى' => 'ی', 'ە' => 'ه']));
}

/** Integer amount with Persian thousands separator. */
function money(?int $amount): string
{
    if ($amount === null) {
        return t('common.none');
    }
    return fa(number_format($amount, 0, '.', '٬')) . ' ' . t('currency.toman');
}

function jdate_fa(?string $sqlDate): string
{
    $d = Jdate::fromSql($sqlDate);
    return $d === '' ? t('common.none') : fa($d);
}

function jdate_long(?string $sqlDate): string
{
    $d = Jdate::longFromSql($sqlDate);
    return $d === '' ? t('common.none') : fa($d);
}

function time_fa(?string $time): string
{
    return $time ? fa(substr($time, 0, 5)) : '';
}

/** Days bitmask -> "شنبه، دوشنبه، چهارشنبه". */
function days_label(int $mask, bool $short = false): string
{
    $out = [];
    for ($i = 0; $i < 7; $i++) {
        if ($mask & (1 << $i)) {
            $out[] = t(($short ? 'dayshort.' : 'day.') . $i);
        }
    }
    return $out ? implode($short ? ' ' : '، ', $out) : t('common.none');
}

function age_from(?string $birthSql): ?int
{
    if (!$birthSql) {
        return null;
    }
    try {
        return (new DateTime($birthSql))->diff(new DateTime('today'))->y;
    } catch (Exception $e) {
        return null;
    }
}

// ---------- Validation ----------

function valid_mobile(string $m): bool
{
    return (bool)preg_match('/^09\d{9}$/', $m);
}

function valid_phone(string $p): bool
{
    return (bool)preg_match('/^0\d{9,10}$/', $p);
}

/** Iranian national code (کد ملی) checksum. */
function valid_national_code(string $code): bool
{
    if (!preg_match('/^\d{10}$/', $code) || preg_match('/^(\d)\1{9}$/', $code)) {
        return false;
    }
    $sum = 0;
    for ($i = 0; $i < 9; $i++) {
        $sum += (int)$code[$i] * (10 - $i);
    }
    $r = $sum % 11;
    $check = (int)$code[9];
    return ($r < 2 && $check === $r) || ($r >= 2 && $check === 11 - $r);
}

function valid_time(string $t): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);
}

// ---------- Request ----------

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Trimmed string input from POST, with Persian letter normalisation. */
function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    $v = normalize_fa($v);
    return mb_substr($v, 0, $max);
}

/** Numeric-ish input (digits converted to Latin, spaces/separators removed). */
function post_num(string $key): string
{
    $v = $_POST[$key] ?? '';
    if (!is_string($v)) {
        return '';
    }
    return preg_replace('/[\s,٬]/u', '', to_latin_digits(trim($v)));
}

function get_int(string $key): int
{
    $v = $_GET[$key] ?? ($_POST[$key] ?? 0);
    return is_scalar($v) ? max(0, (int)to_latin_digits((string)$v)) : 0;
}

function get_str(string $key, int $max = 100): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? mb_substr(normalize_fa($v), 0, $max) : '';
}

function client_ip(): string
{
    // REMOTE_ADDR only: forwarded headers are client-controlled on shared hosting.
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

// ---------- URLs / responses ----------

function base_url(): string
{
    return BASE_URL;
}

/** Build an app URL: url('athletes/show', ['id' => 3]) -> /sub/index.php?r=athletes/show&id=3 */
function url(string $route = '', array $params = []): string
{
    $q = $route === '' ? $params : array_merge(['r' => $route], $params);
    // Keep "/" readable in the route parameter (it is a legal query character).
    return BASE_URL . 'index.php' . ($q ? '?' . str_replace('%2F', '/', http_build_query($q)) : '');
}

function asset(string $path): string
{
    $file = ROOT_PATH . '/assets/' . $path;
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return BASE_URL . 'assets/' . $path . '?v=' . $v;
}

function redirect(string $route, array $params = []): void
{
    header('Location: ' . url($route, $params), true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'msg' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $f;
}

// ---------- CSRF ----------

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

function csrf_valid(): bool
{
    $sent = $_POST['_csrf'] ?? '';
    return is_string($sent) && !empty($_SESSION['_csrf']) && hash_equals($_SESSION['_csrf'], $sent);
}

// ---------- Views ----------

function view(string $name, array $data = [], string $layout = 'layout/app'): void
{
    $file = APP_PATH . '/views/' . $name . '.php';
    if (!is_file($file)) {
        throw new RuntimeException('View not found: ' . $name);
    }
    extract($data, EXTR_SKIP);
    ob_start();
    require $file;
    $content = ob_get_clean();
    if ($layout === '') {
        echo $content;
        return;
    }
    require APP_PATH . '/views/' . $layout . '.php';
}

/** Render a field error under an input. */
function field_error(array $errors, string $key): string
{
    if (empty($errors[$key])) {
        return '';
    }
    return '<p class="field-error" id="err-' . e($key) . '">' . e($errors[$key]) . '</p>';
}

/** aria attributes for an input that may have an error. */
function aria_err(array $errors, string $key): string
{
    return empty($errors[$key]) ? '' : ' aria-invalid="true" aria-describedby="err-' . e($key) . '"';
}

function selected($a, $b): string
{
    return (string)$a === (string)$b ? ' selected' : '';
}

function checked(bool $c): string
{
    return $c ? ' checked' : '';
}

function initials(string $name): string
{
    $name = trim($name);
    return $name === '' ? '؟' : mb_substr($name, 0, 1);
}

function now_sql(): string
{
    return date('Y-m-d H:i:s');
}

function today_sql(): string
{
    return date('Y-m-d');
}

function abort(int $code, string $message = ''): void
{
    http_response_code($code);
    $titles = [403 => 'دسترسی غیرمجاز', 404 => 'پیدا نشد', 500 => 'خطای سرور'];
    $layout = (class_exists('Auth', false) && Auth::user()) ? 'layout/app' : 'layout/guest';
    view('errors/error', ['code' => $code, 'title' => $titles[$code] ?? 'خطا', 'message' => $message], $layout);
    exit;
}

/** Reject non-POST requests to state-changing actions. */
function require_post(): void
{
    if (!is_post()) {
        header('Allow: POST');
        abort(404);
    }
}

/** Jalali date text input (accepts Persian or Latin digits; normalised server-side). */
function jdate_input(string $name, string $value, array $errors = [], bool $required = false, string $id = ''): string
{
    $id = $id ?: $name;
    return '<input id="' . e($id) . '" name="' . e($name) . '" type="text" class="jdate" inputmode="numeric" dir="ltr"'
        . ' placeholder="۱۴۰۵/۰۱/۱۵" pattern="[0-9۰-۹]{4}/[0-9۰-۹]{1,2}/[0-9۰-۹]{1,2}" maxlength="10" autocomplete="off"'
        . ' value="' . e(fa($value)) . '"' . ($required ? ' required' : '') . aria_err($errors, $name) . '>';
}
