<?php
declare(strict_types=1);
/**
 * Test double (never shipped): a local stand-in for ZarinPal v4, Zibal and Kavenegar, used as a
 * `php -S` router. The app reaches it through GYM_HTTP_FAKE_BASE, which rewrites every provider URL
 * to {base}/{host}{path} (core/Http.php), so no test ever touches the real network.
 *
 *   FAKE_STATE=/tmp/fake.json php -S 127.0.0.1:8766 tests/fixtures/fake_gateway.php
 *
 * Control: POST /__mode with mode=ok|cancel|mismatch|fail_verify|down (next transactions),
 *          GET /__state (JSON dump), GET /__sms (messages sent via the fake Kavenegar).
 */
$stateFile = getenv('FAKE_STATE') ?: sys_get_temp_dir() . '/gym-fake-gateway.json';
$load = static function () use ($stateFile): array {
    $s = is_file($stateFile) ? json_decode((string)file_get_contents($stateFile), true) : null;
    return is_array($s) ? $s : ['mode' => 'ok', 'tx' => [], 'sms' => [], 'verify_calls' => 0];
};
$save = static function (array $s) use ($stateFile): void {
    file_put_contents($stateFile, json_encode($s, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
};
$json = static function ($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
};
$path = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string)file_get_contents('php://input'), true) ?: [];
$s = $load();

if ($path === '/__mode') {
    $s['mode'] = (string)($_POST['mode'] ?? $body['mode'] ?? 'ok');
    $save($s);
    $json(['mode' => $s['mode']]);
    return true;
}
if ($path === '/__state') {
    $json($s);
    return true;
}
if ($path === '/__sms') {
    $json($s['sms']);
    return true;
}
if ($s['mode'] === 'down') {
    http_response_code(503);
    echo 'down';
    return true;
}

// ---------------- ZarinPal v4 ----------------
if (preg_match('~^/(payment|sandbox)\.zarinpal\.com/pg/v4/payment/request\.json$~', $path)) {
    if (!preg_match('/^[0-9a-f\-]{36}$/i', (string)($body['merchant_id'] ?? '')) || (int)($body['amount'] ?? 0) < 1000) {
        $json(['data' => [], 'errors' => ['code' => -9, 'message' => 'The input params invalid, validation error.']], 400);
        return true;
    }
    $auth = 'A' . str_pad(bin2hex(random_bytes(8)), 35, '0', STR_PAD_LEFT);
    $s['tx'][$auth] = ['gw' => 'zarinpal', 'amount' => (int)$body['amount'], 'callback' => (string)$body['callback_url'], 'verified' => 0,
        'mode' => $s['mode'], 'currency' => $body['currency'] ?? null, 'merchant' => $body['merchant_id']];
    $save($s);
    $json(['data' => ['code' => 100, 'message' => 'Success', 'authority' => $auth, 'fee_type' => 'Merchant', 'fee' => 100], 'errors' => []]);
    return true;
}
if (preg_match('~^/(payment|sandbox)\.zarinpal\.com/pg/StartPay/([A-Za-z0-9]+)$~', $path, $m)) {
    $tx = $s['tx'][$m[2]] ?? null;
    if (!$tx) {
        http_response_code(404);
        echo 'unknown authority';
        return true;
    }
    $status = $tx['mode'] === 'cancel' ? 'NOK' : 'OK';
    header('Location: ' . $tx['callback'] . (strpos($tx['callback'], '?') === false ? '?' : '&') . 'Authority=' . $m[2] . '&Status=' . $status, true, 302);
    return true;
}
if (preg_match('~^/(payment|sandbox)\.zarinpal\.com/pg/v4/payment/verify\.json$~', $path)) {
    $s['verify_calls']++;
    $auth = (string)($body['authority'] ?? '');
    $tx = $s['tx'][$auth] ?? null;
    if (!$tx) {
        $save($s);
        $json(['data' => [], 'errors' => ['code' => -54, 'message' => 'Invalid authority.']], 400);
        return true;
    }
    if ((int)($body['amount'] ?? 0) !== $tx['amount']) {
        $save($s);
        $json(['data' => [], 'errors' => ['code' => -50, 'message' => 'Session is not valid, amounts values is not the same.']], 400);
        return true;
    }
    if ($tx['mode'] === 'fail_verify') {
        $save($s);
        $json(['data' => [], 'errors' => ['code' => -51, 'message' => 'Session is not active, paid try is unsuccessful.']], 400);
        return true;
    }
    $s['tx'][$auth]['verified']++;
    $save($s);
    $json(['data' => ['code' => $s['tx'][$auth]['verified'] > 1 ? 101 : 100, 'message' => 'Verified', 'card_pan' => '502229******5995',
        'card_hash' => str_repeat('A', 64), 'ref_id' => 201000 + count($s['tx']), 'fee_type' => 'Merchant', 'fee' => 0], 'errors' => []]);
    return true;
}

// ---------------- Zibal ----------------
if ($path === '/gateway.zibal.ir/v1/request') {
    $track = (string)random_int(1000000000, 9999999999);
    $s['tx'][$track] = ['gw' => 'zibal', 'amount' => (int)($body['amount'] ?? 0), 'callback' => (string)($body['callbackUrl'] ?? ''), 'verified' => 0,
        'mode' => $s['mode'], 'order' => $body['orderId'] ?? null, 'merchant' => $body['merchant'] ?? null];
    $save($s);
    $json(['result' => 100, 'trackId' => (int)$track, 'message' => 'success']);
    return true;
}
if (preg_match('~^/gateway\.zibal\.ir/start/(\d+)$~', $path, $m)) {
    $tx = $s['tx'][$m[1]] ?? null;
    if (!$tx) {
        http_response_code(404);
        echo 'unknown track';
        return true;
    }
    $ok = $tx['mode'] === 'cancel' ? '0' : '1';
    header('Location: ' . $tx['callback'] . (strpos($tx['callback'], '?') === false ? '?' : '&') . 'success=' . $ok . '&trackId=' . $m[1] . '&orderId=' . rawurlencode((string)$tx['order']) . '&status=' . ($ok === '1' ? '2' : '-1'), true, 302);
    return true;
}
if ($path === '/gateway.zibal.ir/v1/verify') {
    $s['verify_calls']++;
    $track = (string)($body['trackId'] ?? '');
    $tx = $s['tx'][$track] ?? null;
    if (!$tx) {
        $save($s);
        $json(['result' => 203, 'message' => 'trackId نامعتبر']);
        return true;
    }
    if ($tx['mode'] === 'fail_verify') {
        $save($s);
        $json(['result' => 202, 'message' => 'سفارش پرداخت نشده یا ناموفق بوده است']);
        return true;
    }
    $s['tx'][$track]['verified']++;
    $save($s);
    $amount = $tx['mode'] === 'mismatch' ? $tx['amount'] - 10000 : $tx['amount'];
    $json($s['tx'][$track]['verified'] > 1
        ? ['result' => 201, 'message' => 'قبلا تایید شده', 'amount' => $amount]
        : ['result' => 100, 'message' => 'success', 'paidAt' => date('c'), 'amount' => $amount, 'status' => 1, 'refNumber' => (string)(777000 + count($s['tx'])),
           'cardNumber' => '62741****44', 'orderId' => $tx['order']]);
    return true;
}

// ---------------- Kavenegar (SMS) ----------------
if (preg_match('~^/api\.kavenegar\.com/v1/([^/]+)/sms/send\.json$~', $path, $m)) {
    parse_str((string)file_get_contents('php://input'), $form);
    $s['sms'][] = ['to' => $form['receptor'] ?? '', 'text' => $form['message'] ?? '', 'at' => date('c')];
    $save($s);
    $json(['return' => ['status' => 200, 'message' => 'تایید شد'], 'entries' => [['messageid' => 8790000 + count($s['sms']), 'status' => 1]]]);
    return true;
}

http_response_code(404);
echo 'fake gateway: no route for ' . $path;
return true;
