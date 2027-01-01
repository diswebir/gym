<?php
declare(strict_types=1);

/**
 * Minimal outbound HTTPS client for provider APIs (SMS, payment gateways).
 *
 * - cURL when available, PHP streams otherwise (both verify TLS certificates, no redirects).
 * - Only https:// URLs to hosts hard-coded in the drivers are ever called (no SSRF surface:
 *   nothing user-supplied reaches the URL).
 * - Tests never touch the network: either a closure replaces the transport (`Http::$transport`,
 *   unit tests), or the environment variable GYM_HTTP_FAKE_BASE (e.g. http://127.0.0.1:8766)
 *   rewrites every provider URL to a local fake server as {base}/{host}{path}. It is read from the
 *   server environment only and can never be set from the web UI.
 */
final class Http
{
    /** @var null|Closure(string,string,array,string):array{0:int,1:string} */
    public static ?Closure $transport = null;

    public static function fakeBase(): string
    {
        $v = getenv('GYM_HTTP_FAKE_BASE');
        return is_string($v) && preg_match('~^http://(127\.0\.0\.1|localhost)(:\d+)?$~', rtrim($v, '/')) ? rtrim($v, '/') : '';
    }

    /** Provider URL as actually used: unchanged, or rewritten to the local fake server in tests. */
    public static function target(string $url): string
    {
        $fake = self::fakeBase();
        if ($fake === '') {
            return $url;
        }
        $p = parse_url($url);
        return $fake . '/' . ($p['host'] ?? '') . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    /** @return array{0:int,1:string} [http status, body] */
    public static function post(string $url, array $headers, string $body, int $timeout = 10): array
    {
        if (self::$transport !== null) {
            return (self::$transport)('POST', $url, $headers, $body);
        }
        $target = self::target($url);
        $fake = $target !== $url;
        if (!$fake && strpos($url, 'https://') !== 0) {
            throw new RuntimeException('Only HTTPS endpoints are allowed.');
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($target);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS => $fake ? CURLPROTO_HTTP : CURLPROTO_HTTPS,
            ]);
            $res = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($res === false) {
                throw new RuntimeException('ارتباط با سرویس برقرار نشد: ' . mb_substr($err, 0, 120));
            }
            return [$code, (string)$res];
        }
        $ctx = stream_context_create([
            'http' => ['method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => $timeout,
                'ignore_errors' => true, 'follow_location' => 0, 'max_redirects' => 0],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $res = @file_get_contents($target, false, $ctx);
        if ($res === false) {
            throw new RuntimeException('ارتباط با سرویس برقرار نشد (cURL روی هاست فعال نیست و اتصال مستقیم هم ناموفق بود).');
        }
        $code = 0;
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('~^HTTP/\S+\s+(\d{3})~', $h, $m)) {
                $code = (int)$m[1];
            }
        }
        return [$code, (string)$res];
    }

    /** POST JSON, decode JSON. @return array{0:int,1:?array} */
    public static function postJson(string $url, array $payload, int $timeout = 10): array
    {
        [$code, $body] = self::post($url, ['Content-Type: application/json', 'Accept: application/json'],
            (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $timeout);
        $j = json_decode($body, true);
        return [$code, is_array($j) ? $j : null];
    }
}
