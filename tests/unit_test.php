<?php
declare(strict_types=1);
/**
 * Unit tests that need no database and no network (run: php tests/unit_test.php).
 * SMS drivers are exercised through a fake HTTP transport: request shape + response parsing.
 * Nothing here can send a real SMS.
 */
putenv('GYM_SMS_FORCE_LOG=1');
require __DIR__ . '/../app/bootstrap.php';
define('BASE_URL', '/');
define('APP_NAME', 'باشگاه تست');
define('APP_SECRET', str_repeat('k', 64));
ini_set('display_errors', '1');
ini_set('error_log', '');

$pass = 0;
$fail = 0;
function ok(string $name, bool $cond, string $detail = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ok   $name\n";
    } else {
        $fail++;
        echo "  FAIL $name" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

echo "== SMS helpers\n";
ok('normalizeMobile 09..', Sms::normalizeMobile('۰۹۱۲ ۱۲۳ ۴۵۶۷') === '09121234567');
ok('normalizeMobile +98..', Sms::normalizeMobile('+989121234567') === '09121234567');
ok('normalizeMobile 0098..', Sms::normalizeMobile('00989121234567') === '09121234567');
ok('normalizeMobile 912..', Sms::normalizeMobile('9121234567') === '09121234567');
ok('normalizeMobile rejects landline', Sms::normalizeMobile('02188776655') === null);

echo "== Required mobile (4.1): what the forms and CSV import accept\n";
ok('mobile: Arabic-Indic digits', Sms::normalizeMobile('٠٩١٢١٢٣٤٥٦٧') === '09121234567');
ok('mobile: 98 with spaces', Sms::normalizeMobile('98 912 123 4567') === '09121234567');
ok('mobile: dashes', Sms::normalizeMobile('0912-123-4567') === '09121234567');
ok('mobile: +98 with Persian digits', Sms::normalizeMobile('+۹۸۹۱۲۱۲۳۴۵۶۷') === '09121234567');
ok('mobile: empty is missing (required)', Sms::normalizeMobile('') === null && Sms::normalizeMobile(null) === null);
ok('mobile: too short / too long / not 09', Sms::normalizeMobile('0912123') === null && Sms::normalizeMobile('091212345678') === null && Sms::normalizeMobile('08121234567') === null);
ok('mobile: required-field message is Persian', strpos(t('v.mobile_required'), 'الزامی') !== false);
$mig = file_get_contents(__DIR__ . '/../database/migrations/006_staff_mobile.php');
ok('schema + migration add nullable users.mobile (legacy rows keep working)', strpos((string)file_get_contents(__DIR__ . '/../database/schema.sql'), "`full_name` VARCHAR(150) NOT NULL,\n  `mobile` VARCHAR(15) NULL,\n  `role`") !== false
    && strpos((string)$mig, 'ADD COLUMN `mobile` VARCHAR(15) NULL') !== false);
ok('e164 mobile', Sms::e164('09121234567') === '+989121234567');
ok('e164 line number', Sms::e164('3000505') === '+983000505');
$r = Sms::render('{name} عزیز، مانده {balance} در {club}. {unknown}', ['name' => 'علی', 'balance' => '120000 تومان']);
ok('render fills vars, Persian digits, strips unknown', $r === 'علی عزیز، مانده ۱۲۰۰۰۰ تومان در باشگاه تست.', $r);
ok('forced log driver via env', Sms::forcedLog() && Sms::driverName() === 'log');
ok('log driver sends nothing', (new LogSmsDriver())->send('09121234567', 'x')['ok'] === true);

echo "== SMS drivers (fake transport)\n";
$calls = [];
$reply = [200, ''];
SmsHttp::$transport = static function (string $m, string $url, array $h, string $body) use (&$calls, &$reply): array {
    $calls[] = compact('m', 'url', 'h', 'body');
    return $reply;
};
// Kavenegar
$reply = [200, json_encode(['return' => ['status' => 200, 'message' => 'تایید شد'], 'entries' => [['messageid' => 8792343, 'status' => 1]]])];
$res = (new KavenegarSmsDriver('KEY/../x', '10004346'))->send('09121234567', 'سلام');
$c = end($calls);
parse_str($c['body'], $form);
ok('kavenegar: POST to /v1/{key}/sms/send.json (key url-encoded)', $c['url'] === 'https://api.kavenegar.com/v1/KEY%2F..%2Fx/sms/send.json', $c['url']);
ok('kavenegar: form receptor/sender/message', $form === ['receptor' => '09121234567', 'sender' => '10004346', 'message' => 'سلام'], json_encode($form));
ok('kavenegar: success + messageid', $res['ok'] && $res['ref'] === '8792343', json_encode($res));
$reply = [401, json_encode(['return' => ['status' => 403, 'message' => 'کلید نامعتبر'], 'entries' => null])];
$res = (new KavenegarSmsDriver('bad', ''))->send('09121234567', 'x');
ok('kavenegar: error surfaced', !$res['ok'] && strpos((string)$res['error'], '403') !== false, json_encode($res));
// IPPanel Edge
$reply = [200, json_encode(['data' => ['message_outbox_ids' => [5551]], 'meta' => ['status' => true, 'message' => 'ok']])];
$res = (new IppanelSmsDriver('TOKEN', '3000505'))->send('09121234567', 'سلام');
$c = end($calls);
$j = json_decode($c['body'], true);
ok('ippanel: POST edge /v1/api/send', $c['url'] === 'https://edge.ippanel.com/v1/api/send');
ok('ippanel: Authorization header = token', in_array('Authorization: TOKEN', $c['h'], true));
ok('ippanel: webservice payload in E.164', $j['sending_type'] === 'webservice' && $j['from_number'] === '+983000505' && $j['params']['recipients'] === ['+989121234567'] && $j['message'] === 'سلام', $c['body']);
ok('ippanel: success + outbox id', $res['ok'] && $res['ref'] === '5551', json_encode($res));
$reply = [401, json_encode(['meta' => ['status' => false, 'message' => 'unauthorized'], 'data' => null])];
ok('ippanel: error surfaced', !(new IppanelSmsDriver('x', '1'))->send('09121234567', 'x')['ok']);
// MeliPayamak console
$reply = [200, json_encode(['recId' => 3741437414, 'status' => ''])];
$res = (new MelipayamakSmsDriver('TOK', '50001'))->send('09121234567', 'سلام');
$c = end($calls);
ok('melipayamak: POST console /api/send/simple/{token}', $c['url'] === 'https://console.melipayamak.com/api/send/simple/TOK');
ok('melipayamak: JSON from/to/text', json_decode($c['body'], true) === ['from' => '50001', 'to' => '09121234567', 'text' => 'سلام'], $c['body']);
ok('melipayamak: success + recId', $res['ok'] && $res['ref'] === '3741437414', json_encode($res));
$reply = [200, json_encode(['recId' => 0, 'status' => 'نام کاربری یا رمز عبور اشتباه'])];
ok('melipayamak: error code surfaced', !(new MelipayamakSmsDriver('x', '1'))->send('09121234567', 'x')['ok']);
SmsHttp::$transport = null;

echo "== Crypto\n";
$enc = Crypto::encrypt('my-secret-api-key');
ok('encrypt is not plaintext', $enc !== '' && strpos($enc, 'my-secret') === false);
ok('decrypt round-trip', Crypto::decrypt($enc) === 'my-secret-api-key');
$tampered = substr($enc, 0, -3) . (substr($enc, -3) === 'AAA' ? 'BBB' : 'AAA');
ok('tampered ciphertext -> null', Crypto::decrypt($tampered) === null);
ok('garbage -> null', Crypto::decrypt('zz:abc') === null);
ok('tag is stable and keyed', Crypto::tag('checkin|5') === Crypto::tag('checkin|5') && Crypto::tag('checkin|5') !== Crypto::tag('checkin|6'));

echo "== CSV import parsing\n";
$p = ImportController::parse("\xEF\xBB\xBFنام;نام خانوادگی;کد ملی;موبایل;ستون اضافه\nعلی;محمدی;0499370899;09121234567;x\n;;;;\nسارا;کریمی;;۰۹۱۲۰۰۰۰۰۰۱;\n");
ok('BOM + semicolon + Persian headers', count($p['rows']) === 2 && $p['rows'][0]['national_code'] === '0499370899' && $p['rows'][1]['mobile'] === '۰۹۱۲۰۰۰۰۰۰۱', json_encode($p['rows'], JSON_UNESCAPED_UNICODE));
ok('unknown columns reported as ignored', $p['ignored'] === ['ستون اضافه']);
$p = ImportController::parse("first_name,last_name,birth_date\r\nReza,P,1370/01/01\r\n");
ok('English headers + CRLF', $p['rows'][0]['first_name'] === 'Reza' && $p['rows'][0]['birth_date'] === '1370/01/01');
$p = ImportController::parse("نام\tنام\u{200C}خانوادگی\nمینا\tنوری\n");
ok('tab delimiter + ZWNJ header', $p['rows'][0]['last_name'] === 'نوری', json_encode($p, JSON_UNESCAPED_UNICODE));
$p = ImportController::parse("\"نام\",\"نام خانوادگی\",\"یادداشت\"\n\"علی\",\"رضایی\",\"خط اول، با ویرگول\"\n");
ok('quoted cell with comma', $p['rows'][0]['notes'] === 'خط اول، با ویرگول');
$win = @iconv('UTF-8', 'WINDOWS-1256', "نام,نام خانوادگی\nعلی,رضایی\n");
if ($win !== false) {
    $p = ImportController::parse($win);
    ok('Windows-1256 (Excel on Persian Windows) converted', $p['rows'][0]['first_name'] === 'علی', json_encode($p['rows'], JSON_UNESCAPED_UNICODE));
} else {
    echo "  skip Windows-1256 (iconv has no CP1256 here)\n";
}
foreach (['' => 'empty file', "کد ملی,موبایل\n1,2\n" => 'missing name columns', "نام,نام خانوادگی\n" => 'header only'] as $csv => $label) {
    try {
        ImportController::parse($csv);
        ok("rejects $label", false);
    } catch (RuntimeException $e) {
        ok("rejects $label", true);
    }
}
$big = "نام,نام خانوادگی\n" . str_repeat("الف,ب\n", ImportController::MAX_ROWS + 1);
try {
    ImportController::parse($big);
    ok('rejects more than MAX_ROWS', false);
} catch (RuntimeException $e) {
    ok('rejects more than MAX_ROWS', true);
}

echo "== Schedule lanes\n";
$mk = static fn(int $id, string $s, string $e) => ['id' => $id, 'start_time' => $s, 'end_time' => $e];
$l = ScheduleController::lanes([$mk(1, '17:00:00', '18:00:00'), $mk(2, '17:30:00', '19:00:00'), $mk(3, '19:00:00', '20:00:00'), $mk(4, '17:45:00', '18:15:00')]);
$by = [];
foreach ($l as $x) {
    $by[$x['class']['id']] = [$x['lane'], $x['lanes']];
}
ok('overlapping classes get distinct lanes', $by[1][0] !== $by[2][0] && $by[4][0] !== $by[1][0] && $by[4][0] !== $by[2][0], json_encode($by));
ok('lane count of the overlap group = 3', $by[1][1] === 3 && $by[2][1] === 3 && $by[4][1] === 3, json_encode($by));
ok('class after the group starts a new group (1 lane)', $by[3] === [0, 1], json_encode($by));

echo "== v4 payment gateways (fake transport)\n";
$calls = [];
$reply = [200, ''];
Http::$transport = static function (string $m, string $url, array $h, string $body) use (&$calls, &$reply): array {
    $calls[] = compact('m', 'url', 'h', 'body');
    return $reply;
};
$M = '11111111-2222-4333-8444-555555555555';
// ZarinPal request
$reply = [200, json_encode(['data' => ['code' => 100, 'message' => 'Success', 'authority' => 'A00000000000000000000000000000123456', 'fee' => 0], 'errors' => []])];
$zp = new ZarinpalGateway($M, false);
$r = $zp->request(150000, 'https://club.ir/index.php?r=pay/callback&t=1&k=x', 'شهریه', ['mobile' => '09121234567', 'order_id' => 'GYM1']);
$c = end($calls);
$j = json_decode($c['body'], true);
ok('zarinpal: POST payment.zarinpal.com/pg/v4/payment/request.json', $c['m'] === 'POST' && $c['url'] === 'https://payment.zarinpal.com/pg/v4/payment/request.json', $c['url']);
ok('zarinpal: JSON content type', in_array('Content-Type: application/json', $c['h'], true));
ok('zarinpal: merchant/amount(IRR)/callback/metadata', $j['merchant_id'] === $M && $j['amount'] === 150000 && $j['currency'] === 'IRR'
    && $j['callback_url'] === 'https://club.ir/index.php?r=pay/callback&t=1&k=x' && $j['metadata'] === ['mobile' => '09121234567', 'order_id' => 'GYM1'], $c['body']);
ok('zarinpal: code 100 -> authority', $r['ok'] && $r['authority'] === 'A00000000000000000000000000000123456', json_encode($r));
ok('zarinpal: StartPay URL (production host)', $zp->startUrl('A0001') === 'https://payment.zarinpal.com/pg/StartPay/A0001');
$zs = new ZarinpalGateway($M, true);
$zs->request(150000, 'https://x/cb', 'd', []);
ok('zarinpal sandbox: request goes to sandbox.zarinpal.com, empty metadata dropped', end($calls)['url'] === 'https://sandbox.zarinpal.com/pg/v4/payment/request.json'
    && json_decode(end($calls)['body'], true)['metadata'] === []);
ok('zarinpal sandbox: StartPay on sandbox host', $zs->startUrl('A0001') === 'https://sandbox.zarinpal.com/pg/StartPay/A0001');
$reply = [200, json_encode(['data' => ['code' => 100, 'authority' => 'bad authority!'], 'errors' => []])];
ok('zarinpal: malformed authority rejected', !$zp->request(150000, 'https://x/cb', 'd', [])['ok']);
$reply = [400, json_encode(['data' => [], 'errors' => ['code' => -9, 'message' => 'The input params invalid']])];
$r = $zp->request(1, 'https://x/cb', 'd', []);
ok('zarinpal: error code + message surfaced', !$r['ok'] && $r['code'] === -9 && strpos((string)$r['error'], '-9') !== false, json_encode($r, JSON_UNESCAPED_UNICODE));
$reply = [502, '<html>bad gateway</html>'];
$r = $zp->request(150000, 'https://x/cb', 'd', []);
ok('zarinpal: non-JSON reply -> not ok, HTTP status in error', !$r['ok'] && $r['code'] === null && strpos((string)$r['error'], '502') !== false, json_encode($r, JSON_UNESCAPED_UNICODE));
// callback parsing
ok('zarinpal callback: Status=OK', $zp->callback(['Authority' => 'A1', 'Status' => 'OK']) === ['authority' => 'A1', 'ok' => true]);
ok('zarinpal callback: Status=NOK', $zp->callback(['Authority' => 'A1', 'Status' => 'NOK'])['ok'] === false);
ok('zarinpal callback: array injection ignored', $zp->callback(['Authority' => ['x'], 'Status' => 'OK'])['authority'] === '');
// verify
$reply = [200, json_encode(['data' => ['code' => 100, 'ref_id' => 201, 'card_pan' => '502229******5995'], 'errors' => []])];
$r = $zp->verify('A1', 150000);
$j = json_decode(end($calls)['body'], true);
ok('zarinpal verify: sends merchant/amount/authority', end($calls)['url'] === 'https://payment.zarinpal.com/pg/v4/payment/verify.json' && $j === ['merchant_id' => $M, 'amount' => 150000, 'authority' => 'A1'], end($calls)['body']);
ok('zarinpal verify 100: ok, ref, masked card', $r['ok'] && !$r['already'] && $r['ref'] === '201' && $r['card'] === '502229******5995', json_encode($r));
$reply = [200, json_encode(['data' => ['code' => 101, 'ref_id' => 201], 'errors' => []])];
$r = $zp->verify('A1', 150000);
ok('zarinpal verify 101: already verified, still ok', $r['ok'] && $r['already'] && $r['ref'] === '201');
$reply = [200, json_encode(['data' => ['code' => 100], 'errors' => []])];
ok('zarinpal verify: success without ref_id -> not ok', !$zp->verify('A1', 150000)['ok']);
$reply = [200, json_encode(['data' => [], 'errors' => ['code' => -51, 'message' => 'Session is not valid']])];
$r = $zp->verify('A1', 150000);
ok('zarinpal verify -51: failed with code', !$r['ok'] && $r['code'] === -51);

// Zibal
$reply = [200, json_encode(['result' => 100, 'trackId' => 3714061657, 'message' => 'success'])];
$zb = new ZibalGateway('MERCH', false);
$r = $zb->request(150000, 'https://x/cb', 'شهریه', ['order_id' => 'GYM7', 'mobile' => null]);
$c = end($calls);
$j = json_decode($c['body'], true);
ok('zibal: POST gateway.zibal.ir/v1/request', $c['url'] === 'https://gateway.zibal.ir/v1/request', $c['url']);
ok('zibal: merchant/amount/callbackUrl/orderId, null mobile dropped', $j['merchant'] === 'MERCH' && $j['amount'] === 150000 && $j['callbackUrl'] === 'https://x/cb'
    && $j['orderId'] === 'GYM7' && !array_key_exists('mobile', $j), $c['body']);
ok('zibal: result 100 -> trackId as authority', $r['ok'] && $r['authority'] === '3714061657', json_encode($r));
ok('zibal: start URL', $zb->startUrl('3714061657') === 'https://gateway.zibal.ir/start/3714061657');
(new ZibalGateway('MERCH', true))->request(150000, 'https://x/cb', 'd', []);
ok('zibal sandbox: uses the test merchant "zibal"', json_decode(end($calls)['body'], true)['merchant'] === 'zibal');
$reply = [200, json_encode(['result' => 102, 'message' => 'merchant یافت نشد'])];
$r = $zb->request(150000, 'https://x/cb', 'd', []);
ok('zibal: error result surfaced', !$r['ok'] && $r['code'] === 102 && strpos((string)$r['error'], '102') !== false);
ok('zibal callback: success=1', $zb->callback(['trackId' => '37', 'success' => '1', 'status' => '2']) === ['authority' => '37', 'ok' => true]);
ok('zibal callback: success=0', $zb->callback(['trackId' => '37', 'success' => '0'])['ok'] === false);
$reply = [200, json_encode(['result' => 100, 'refNumber' => 88776655, 'cardNumber' => '62741****44', 'amount' => 150000, 'paidAt' => '2027-01-01T10:00:00'])];
$r = $zb->verify('37', 150000);
ok('zibal verify: POST /v1/verify with merchant + trackId', end($calls)['url'] === 'https://gateway.zibal.ir/v1/verify' && json_decode(end($calls)['body'], true) === ['merchant' => 'MERCH', 'trackId' => '37']);
ok('zibal verify 100: ok, ref, card, amount reported', $r['ok'] && !$r['already'] && $r['ref'] === '88776655' && $r['card'] === '62741****44' && $r['amount'] === 150000, json_encode($r));
$reply = [200, json_encode(['result' => 201, 'message' => 'already verified'])];
$r = $zb->verify('37', 150000);
ok('zibal verify 201: already, trackId used as reference', $r['ok'] && $r['already'] && $r['ref'] === '37' && $r['amount'] === null, json_encode($r));
$reply = [200, json_encode(['result' => 202, 'message' => 'سفارش پرداخت نشده یا ناموفق بوده است'])];
ok('zibal verify 202: failed', !$zb->verify('37', 150000)['ok']);
Http::$transport = null;

echo "== v4 payment quote (FIFO)\n";
$open = [
    ['id' => 11, 'title' => 'مهر', 'due_date' => '2026-09-23', 'remaining' => 500000, 'state' => 'partial'],
    ['id' => 12, 'title' => 'آبان', 'due_date' => '2026-10-23', 'remaining' => 800000, 'state' => 'unpaid'],
    ['id' => 13, 'title' => 'آذر', 'due_date' => '2026-11-22', 'remaining' => 800000, 'state' => 'unpaid'],
];
$q = Payment::pick($open, 2100000, []);
ok('whole balance: all open charges, amount = balance', $q['amount'] === 2100000 && $q['ids'] === [11, 12, 13], json_encode($q['ids']));
$q = Payment::pick($open, 2100000, [12]);
ok('choosing a later charge includes every earlier one (FIFO)', $q['amount'] === 1300000 && $q['ids'] === [11, 12], json_encode($q));
$q = Payment::pick($open, 2100000, [11]);
ok('oldest charge alone', $q['amount'] === 500000 && $q['ids'] === [11]);
$q = Payment::pick($open, 2100000, ['13', '11', 13]);
ok('ids as strings/duplicates: last chosen decides the prefix', $q['ids'] === [11, 12, 13] && $q['amount'] === 2100000);
$q = Payment::pick($open, 1700000, []);
ok('credit on the account caps the amount at the balance', $q['amount'] === 1700000);
$q = Payment::pick($open, 2100000, [99]);
ok('unknown / other athlete\'s charge id -> nothing to pay', $q['amount'] === 0 && $q['ids'] === []);
$q = Payment::pick($open, -50000, []);
ok('negative balance (prepaid) -> amount 0', $q['amount'] === 0);
ok('no open charges -> amount 0', Payment::pick([], 0, [])['amount'] === 0);
ok('minimum online amount is above zero', Payment::MIN_AMOUNT >= 1000);

echo "== v4 OTP reset\n";
$codes = [];
for ($i = 0; $i < 200; $i++) {
    $codes[] = PortalAuth::otpCode();
}
ok('otp codes are always 6 digits', count(array_filter($codes, static fn($c) => preg_match('/^\d{6}$/', $c) === 1)) === 200);
ok('otp codes vary', count(array_unique($codes)) > 150);
ok('typed code: Persian digits + spaces normalised', PortalAuth::otpNormalize(' ۱۲۳ ۴۵۶ ') === '123456');
ok('typed code: wrong length -> empty', PortalAuth::otpNormalize('12345') === '' && PortalAuth::otpNormalize('1234567') === '');
$h = PortalAuth::otpHash(7, '042195');
ok('otp hash is keyed HMAC-SHA256 (64 hex), bound to athlete', strlen($h) === 64 && $h !== hash('sha256', '042195') && $h !== PortalAuth::otpHash(8, '042195'));
$row = ['athlete_id' => 7, 'code_hash' => $h, 'used_at' => null, 'expires_at' => '2027-01-01 10:10:00', 'attempts' => 0];
ok('right code, in time -> match', PortalAuth::otpMatches($row, '۰۴۲۱۹۵', '2027-01-01 10:05:00'));
ok('wrong code -> no match', !PortalAuth::otpMatches($row, '042196', '2027-01-01 10:05:00'));
ok('expired -> no match', !PortalAuth::otpMatches($row, '042195', '2027-01-01 10:10:01'));
ok('used -> no match', !PortalAuth::otpMatches(['used_at' => '2027-01-01 10:06:00'] + $row, '042195', '2027-01-01 10:05:00'));
ok('after OTP_MAX_TRIES wrong codes the right one fails', !PortalAuth::otpMatches(['attempts' => PortalAuth::OTP_MAX_TRIES] + $row, '042195', '2027-01-01 10:05:00')
    && PortalAuth::otpMatches(['attempts' => PortalAuth::OTP_MAX_TRIES - 1] + $row, '042195', '2027-01-01 10:05:00'));
ok('another athlete\'s row never matches the code', !PortalAuth::otpMatches(['athlete_id' => 8] + $row, '042195', '2027-01-01 10:05:00'));
ok('no row -> no match', !PortalAuth::otpMatches(null, '042195', '2027-01-01 10:05:00'));
ok('limits: 10 min TTL, 5 tries, 3 codes/hour, 60s cooldown', PortalAuth::OTP_TTL_MIN === 10 && PortalAuth::OTP_MAX_TRIES === 5 && PortalAuth::OTP_PER_HOUR === 3 && PortalAuth::OTP_COOLDOWN_SEC === 60);
ok('login: national code kept, mobile normalised', PortalAuth::normalizeLogin('۰۴۹۹-۳۷۰-۸۹۹') === '0499370899' && PortalAuth::normalizeLogin('+98 912 123 4567') === '09121234567');
ok('login: junk -> empty', PortalAuth::normalizeLogin('admin') === '');
ok('new password strength', PortalAuth::strongEnough('Reset@2027') && !PortalAuth::strongEnough('short1') && !PortalAuth::strongEnough('12345678') && !PortalAuth::strongEnough('abcdefgh'));

echo "== v4 membership state\n";
$m = ['status' => 'active', 'kind' => 'sessions', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31', 'sessions_total' => 12, 'sessions_used' => 3];
ok('session pack active, 9 left', Membership::state($m, '2027-01-10') === 'active' && Membership::remaining($m) === 9 && !Membership::expiring($m, '2027-01-10'));
ok('upcoming / expired by date', Membership::state($m, '2026-12-31') === 'upcoming' && Membership::state($m, '2027-02-01') === 'expired');
ok('used up when no sessions left', Membership::state(['sessions_used' => 12] + $m, '2027-01-10') === 'used_up');
ok('expiring: <= 2 sessions left or <= 7 days', Membership::expiring(['sessions_used' => 10] + $m, '2027-01-10') && Membership::expiring($m, '2027-01-25'));
ok('time plan has no session count', Membership::remaining(['kind' => 'time'] + $m) === null && Membership::state(['kind' => 'time', 'sessions_used' => 99] + $m, '2027-01-10') === 'active');
ok('cancelled wins', Membership::state(['status' => 'cancelled'] + $m, '2027-01-10') === 'cancelled');

echo "== QR\n";
$svg = Qr::svg('https://example.ir/index.php?r=checkin&a=1&k=abc', 'QR');
ok('QR renders as inline SVG path', strpos($svg, '<svg class="qr"') === 0 && strpos($svg, '<path fill="#000" d="M') !== false);

echo "\n$pass passed, $fail failed (PHP " . PHP_VERSION . ")\n";
exit($fail ? 1 : 0);
