<?php
declare(strict_types=1);

/**
 * HTTP bridge between PHP 8.2 pages and the local Node.js backend (127.0.0.1:3001).
 */
function node_api_base(): string
{
    $base = getenv('NODE_API_URL') ?: 'http://127.0.0.1:3001';
    return rtrim($base, '/');
}

function request_is_https(): bool
{
    $proto = strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
    if ($proto !== '') {
        return str_contains($proto, 'https');
    }
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function forward_set_cookies(array $rawCookies): void
{
    $isHttps = request_is_https();
    foreach ($rawCookies as $cookieLine) {
        $line = trim($cookieLine);
        if ($line === '') {
            continue;
        }
        // Preserve ; Secure on HTTPS (production); strip only on plain local HTTP testing
        if (!$isHttps) {
            $line = preg_replace('/;\s*Secure\b/i', '', $line) ?? $line;
        }
        header('Set-Cookie: ' . $line, false);
    }
}

function parse_cookie_values(array $rawCookies): array
{
    $parsed = [];
    foreach ($rawCookies as $line) {
        $semi = strpos($line, ';');
        $pair = $semi === false ? $line : substr($line, 0, $semi);
        $eq = strpos($pair, '=');
        if ($eq !== false) {
            $name = trim(substr($pair, 0, $eq));
            $val = trim(substr($pair, $eq + 1));
            $parsed[$name] = $val;
        }
    }
    return $parsed;
}

function api_request(
    string $method,
    string $path,
    ?array $body = null,
    bool $forwardCookies = false,
    int $timeout = 12
): array {
    $url = node_api_base() . $path;
    $ch = curl_init($url);
    $setCookies = [];

    $headers = [
        'Accept: application/json',
        'Host: ' . ($_SERVER['HTTP_HOST'] ?? '127.0.0.1:3001'),
    ];

    if (!empty($_SERVER['HTTP_USER_AGENT'])) {
        $headers[] = 'User-Agent: ' . $_SERVER['HTTP_USER_AGENT'];
    }

    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $headers[] = 'X-Forwarded-For: ' . $xff;
    $headers[] = 'X-Forwarded-Proto: ' . ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? (request_is_https() ? 'https' : 'http'));

    $cookieParts = [];
    if (!empty($_COOKIE['auth_token'])) {
        $cookieParts[] = 'auth_token=' . rawurlencode((string)$_COOKIE['auth_token']);
    }
    if (!empty($_COOKIE['csrf_token'])) {
        $cookieParts[] = 'csrf_token=' . rawurlencode((string)$_COOKIE['csrf_token']);
    }
    if ($cookieParts) {
        $headers[] = 'Cookie: ' . implode('; ', $cookieParts);
    }

    $upper = strtoupper($method);
    if (!in_array($upper, ['GET', 'HEAD', 'OPTIONS'], true) && !empty($_COOKIE['csrf_token'])) {
        $headers[] = 'X-CSRF-Token: ' . (string)$_COOKIE['csrf_token'];
    }

    if ($body !== null) {
        $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $upper,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$setCookies): int {
            if (stripos($headerLine, 'Set-Cookie:') === 0) {
                $setCookies[] = trim(substr($headerLine, 11));
            }
            return strlen($headerLine);
        },
    ]);

    $raw = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($forwardCookies && $setCookies) {
        forward_set_cookies($setCookies);
    }

    $decoded = null;
    if (is_string($raw) && $raw !== '') {
        $try = json_decode($raw, true);
        if (is_array($try)) {
            $decoded = $try;
        }
    }

    $ok = $raw !== false && $httpCode >= 200 && $httpCode < 300;
    if (is_array($decoded) && array_key_exists('ok', $decoded)) {
        $ok = (bool)$decoded['ok'];
    }

    $err = $curlErr !== '' ? $curlErr : ($decoded['message'] ?? $decoded['error'] ?? null);

    return [
        'status' => $httpCode,
        'ok' => $ok,
        'data' => $decoded ?? [],
        'raw' => is_string($raw) ? $raw : '',
        'cookies' => $setCookies,
        'parsedCookies' => parse_cookie_values($setCookies),
        'error' => $err,
    ];
}
