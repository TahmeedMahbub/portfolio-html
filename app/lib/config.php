<?php
/**
 * Configuration: a minimal .env loader. Real environment variables win over
 * the .env file, so the same code works with cPanel, Docker or a VPS.
 */

declare(strict_types=1);

/** @var array<string,string> */
$GLOBALS['__config'] = [];

function config_load(string $file): void
{
    if (!is_file($file) || !is_readable($file)) {
        return;
    }
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        // Strip an inline comment that follows whitespace (unquoted values only).
        if ($value !== '' && $value[0] !== '"' && $value[0] !== "'") {
            $value = trim((string) preg_replace('/\s+#.*$/', '', $value));
        }
        $len = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        if ($key !== '') {
            $GLOBALS['__config'][$key] = $value;
        }
    }
}

/**
 * Read a setting: real environment first, then .env, then the default.
 *
 * @param mixed $default
 * @return mixed
 */
function config(string $key, $default = null)
{
    $env = getenv($key);
    if ($env !== false && $env !== '') {
        return $env;
    }
    if (isset($GLOBALS['__config'][$key]) && $GLOBALS['__config'][$key] !== '') {
        return $GLOBALS['__config'][$key];
    }
    return $default;
}

function config_bool(string $key, bool $default = false): bool
{
    $v = config($key);
    if ($v === null) {
        return $default;
    }
    return in_array(strtolower((string) $v), ['1', 'true', 'yes', 'on'], true);
}

function config_int(string $key, int $default): int
{
    $v = config($key);
    return is_numeric($v) ? (int) $v : $default;
}

/** @return string[] */
function config_list(string $key): array
{
    $v = (string) config($key, '');
    return array_values(array_filter(array_map('trim', explode(',', $v)), 'strlen'));
}

/** Public base URL without a trailing slash, e.g. https://owner.hishabiz.com */
function app_url(string $path = ''): string
{
    $base = rtrim((string) config('APP_URL', ''), '/');
    if ($base === '') {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $base = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }
    return $base . '/' . ltrim($path, '/');
}

/** URL path of the admin area, e.g. /admin */
function admin_base(): string
{
    $p = trim((string) config('ADMIN_PATH', 'admin'), '/');
    return '/' . ($p === '' ? 'admin' : $p);
}

function admin_url(string $path = '', array $query = []): string
{
    $url = admin_base() . ($path === '' ? '' : '/' . ltrim($path, '/'));
    $query = array_filter($query, static function ($v) {
        return $v !== null && $v !== '';
    });
    return $url . ($query ? '?' . http_build_query($query) : '');
}

/** Secret used for HMACs (rate-limit keys, IP hashing). */
function app_secret(): string
{
    $s = (string) config('APP_SECRET', '');
    if (strlen($s) < 32) {
        app_log('warning', 'APP_SECRET is missing or shorter than 32 characters.');
        $s = hash('sha256', APP_ROOT . php_uname());
    }
    return $s;
}
