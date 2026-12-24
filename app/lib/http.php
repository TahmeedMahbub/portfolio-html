<?php
/**
 * HTTP helpers: request info, client IP, output escaping, responses, headers.
 */

declare(strict_types=1);

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Versioned asset URL (cache-busting by file modification time). */
function asset(string $path): string
{
    $file = APP_ROOT . '/public/' . ltrim($path, '/');
    $v = is_file($file) ? (string) filemtime($file) : '1';
    return '/' . ltrim($path, '/') . '?v=' . $v;
}

function request_method(): string
{
    return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

/** Normalised request path without query string, e.g. "/admin/sessions". */
function request_path(): string
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = '/' . trim(rawurldecode($path), '/');
    return $path === '' ? '/' : $path;
}

function redirect(string $url, int $code = 303): void
{
    header('Location: ' . $url, true, $code);
    exit;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** Headers sent on every response. */
function base_security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    // Only trust the forwarded proto behind a configured proxy setup.
    if (config('IP_HEADER', 'auto') !== 'remote' && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/* ---------------------------------------------------------------------------
 * Client IP
 * ------------------------------------------------------------------------ */

/** The address of the TCP peer. Cannot be spoofed; used for rate limiting. */
function remote_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function is_public_ip(string $ip): bool
{
    return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
}

/**
 * Best estimate of the visitor's real IP, for analytics only.
 * IP_HEADER: auto (default) | remote | cloudflare | x-real-ip | x-forwarded-for
 */
function client_ip(): string
{
    $mode = strtolower((string) config('IP_HEADER', 'auto'));
    $map = [
        'cloudflare'      => ['HTTP_CF_CONNECTING_IP'],
        'x-real-ip'       => ['HTTP_X_REAL_IP'],
        'x-forwarded-for' => ['HTTP_X_FORWARDED_FOR'],
        'remote'          => [],
        'auto'            => ['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'],
    ];
    foreach ($map[$mode] ?? $map['auto'] as $key) {
        if (empty($_SERVER[$key])) {
            continue;
        }
        foreach (explode(',', (string) $_SERVER[$key]) as $candidate) {
            $ip = trim($candidate);
            if (is_public_ip($ip)) {
                return $ip;
            }
        }
    }
    return remote_ip();
}

/** Apply TRACKING_IP_MODE before storage: full | masked | none. */
function ip_for_storage(string $ip): ?string
{
    $mode = strtolower((string) config('TRACKING_IP_MODE', 'full'));
    if ($mode === 'none') {
        return null;
    }
    if ($mode === 'masked') {
        return mask_ip($ip);
    }
    return $ip;
}

/** 203.0.113.77 → 203.0.113.0 ; 2001:db8:1:2:3::4 → 2001:db8:1:2:: (keeps /64). */
function mask_ip(string $ip): string
{
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return (string) preg_replace('/\.\d+$/', '.0', $ip);
    }
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return $ip;
    }
    return (string) inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8));
}
