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
    return amount_fa($amount) . ' ' . currency_label();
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

// ---------- Settings (key/value table) ----------

/** Read a club setting (cached per request). */
function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (DB::all('SELECT k, v FROM {settings}') as $r) {
                $cache[$r['k']] = $r['v'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : $default;
}

function set_setting(string $key, string $value): void
{
    DB::run('INSERT INTO {settings} (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$key, $value]);
}

/** Display unit for money: amounts are stored in Toman; "rial" shows them x10. */
function currency_unit(): string
{
    return setting('currency', 'toman') === 'rial' ? 'rial' : 'toman';
}

/** Amount (stored in Toman) formatted with Persian digits and thousands separators, no unit. */
function amount_fa(int $toman): string
{
    $v = currency_unit() === 'rial' ? $toman * 10 : $toman;
    return fa(number_format($v, 0, '.', '٬'));
}

function currency_label(): string
{
    return currency_unit() === 'rial' ? 'ریال' : 'تومان';
}

/** Parse a money input typed in the current display unit (Persian/Latin digits, separators) to Toman. */
function parse_amount(string $raw): ?int
{
    $s = preg_replace('/[\s,٬]/u', '', to_latin_digits(trim($raw)));
    if ($s === '' || !ctype_digit($s) || strlen($s) > 12) {
        return null;
    }
    $v = (int)$s;
    if (currency_unit() === 'rial') {
        if ($v % 10 !== 0) {
            return null;
        }
        $v = intdiv($v, 10);
    }
    return $v <= Ledger::MAX_AMOUNT ? $v : null;
}

/** Protect CSV cells from spreadsheet formula injection (=, +, -, @, tab, CR at start). */
function csv_cell($v): string
{
    $s = (string)($v ?? '');
    if ($s !== '' && strpbrk($s[0], "=+-@\t\r") !== false && !preg_match('/^-?\d+(\.\d+)?$/', $s)) {
        $s = "'" . $s;
    }
    return $s;
}

/** Stream an array of rows as a UTF-8 CSV with BOM (so Excel shows Persian correctly). */
function send_csv(string $filename, array $header, array $rows): void
{
    header_remove('Content-Security-Policy');
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) . '"');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'none'");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array_map('csv_cell', $header), ',', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_cell', $r), ',', '"', '');
    }
    fclose($out);
    exit;
}

/** Relative time in Persian for recent timestamps ("۵ دقیقه پیش"). */
function ago_fa(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) {
        return 'همین حالا';
    }
    if ($diff < 3600) {
        return fa((string)intdiv($diff, 60)) . ' دقیقه پیش';
    }
    if ($diff < 86400) {
        return fa((string)intdiv($diff, 3600)) . ' ساعت پیش';
    }
    if ($diff < 86400 * 7) {
        return fa((string)intdiv($diff, 86400)) . ' روز پیش';
    }
    return jdate_fa(substr($datetime, 0, 10));
}

/** Money input (formatted live by JS; parsed with parse_amount()). */
function money_input(string $name, ?int $toman, array $errors = [], bool $required = false, string $id = ''): string
{
    $id = $id ?: $name;
    $val = $toman === null ? '' : amount_fa($toman);
    return '<span class="money-field"><input id="' . e($id) . '" name="' . e($name) . '" type="text" class="money" inputmode="numeric" dir="ltr" autocomplete="off"'
        . ' value="' . e($val) . '"' . ($required ? ' required' : '') . aria_err($errors, $name) . '><span class="unit" aria-hidden="true">' . e(currency_label()) . '</span></span>';
}

/**
 * Progress bar as inline SVG (CSP forbids style attributes, SVG geometry is allowed).
 * Fills from the right (RTL). $tone: '' | 'ok' | 'warn' | 'danger' | 'lime'.
 */
function pbar(float $pct, string $tone = '', string $label = ''): string
{
    $p = max(0.0, min(100.0, $pct));
    $w = round($p, 1);
    return '<svg class="pbar' . ($tone ? ' pbar-' . e($tone) : '') . '" viewBox="0 0 100 6" preserveAspectRatio="none" focusable="false"'
        . ($label !== '' ? ' role="img" aria-label="' . e($label) . '"' : ' aria-hidden="true"') . '>'
        . '<rect class="pbar-track" x="0" y="0" width="100" height="6" rx="3"/>'
        . ($w > 0 ? '<rect class="pbar-fill" x="' . (100 - $w) . '" y="0" width="' . $w . '" height="6" rx="3"/>' : '')
        . '</svg>';
}

/** Integer to Persian words ("یک میلیون و دویست هزار"), used on receipts. */
function num_to_words_fa(int $n): string
{
    if ($n === 0) {
        return 'صفر';
    }
    $ones = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
    $tens = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
    $hundreds = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
    $scales = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد'];
    $three = static function (int $x) use ($ones, $tens, $hundreds): string {
        $parts = [];
        if ($x >= 100) {
            $parts[] = $hundreds[intdiv($x, 100)];
            $x %= 100;
        }
        if ($x >= 20) {
            $parts[] = $tens[intdiv($x, 10)];
            $x %= 10;
        }
        if ($x > 0) {
            $parts[] = $ones[$x];
        }
        return implode(' و ', $parts);
    };
    $out = [];
    $i = 0;
    while ($n > 0 && $i < count($scales)) {
        $chunk = $n % 1000;
        if ($chunk) {
            $out[] = trim($three($chunk) . ' ' . $scales[$i]);
        }
        $n = intdiv($n, 1000);
        $i++;
    }
    return implode(' و ', array_reverse($out));
}

/**
 * A link that opens a form in the shared modal (`#form-dialog`) from a <template>, and falls back
 * to a full-page form at $href without JavaScript. $tpl is the template id on the page;
 * $action the POST URL the cloned form is pointed at.
 */
function dialog_link(string $label, string $href, string $tpl, string $action, string $title, string $text = '', string $class = 'btn btn-sm btn-ghost', string $aria = ''): string
{
    return '<a class="' . e($class) . '" href="' . e($href) . '" data-dialog="' . e($tpl) . '" data-action="' . e($action) . '"'
        . ' data-title="' . e($title) . '"' . ($text !== '' ? ' data-text="' . e($text) . '"' : '')
        . ($aria !== '' ? ' aria-label="' . e($aria) . '"' : '') . '>' . $label . '</a>';
}

/** Render a partial view to a string. */
function partial(string $name, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require APP_PATH . '/views/partials/' . $name . '.php';
    return (string)ob_get_clean();
}

// ---------- Public (absolute) URLs (v4) ----------

/**
 * Detected public base: scheme + host + app folder of the current request ("https://club.ir/gym/").
 * HTTP_HOST is client-supplied, so it is only a default; the admin can pin the real address in
 * Settings (public_base_url), which QR codes, SMS links and the payment callback then use.
 */
function detected_base_url(): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
        $host = 'localhost';
    }
    return (is_https() ? 'https://' : 'http://') . $host . BASE_URL;
}

/** Normalise an admin-entered base URL; null when it is not a plain http(s) address. */
function normalize_base_url(string $u): ?string
{
    $u = trim($u);
    if ($u === '') {
        return '';
    }
    $p = parse_url($u);
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])
        || isset($p['query']) || isset($p['fragment']) || isset($p['user']) || isset($p['pass'])
        || !preg_match('/^[A-Za-z0-9.\-]+$/', $p['host'])) {
        return null;
    }
    $path = preg_replace('~/index\.php$~', '/', (string)($p['path'] ?? '/'));
    $path = '/' . trim((string)$path, '/');
    return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . (int)$p['port'] : '') . rtrim($path, '/') . '/';
}

function public_base_url(): string
{
    $set = (string)setting('public_base_url', '');
    return $set !== '' ? $set : detected_base_url();
}

/** Absolute URL for links that leave the browser session (SMS, QR, gateway callback). */
function public_url(string $route, array $params = []): string
{
    $q = array_merge(['r' => $route], $params);
    return public_base_url() . 'index.php?' . str_replace('%2F', '/', http_build_query($q));
}

/** JSON response (no-store) and stop. */
function json_out(array $data, int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Was the request sent by our fetch() helpers (expects JSON)? */
function wants_json(): bool
{
    return stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
}
