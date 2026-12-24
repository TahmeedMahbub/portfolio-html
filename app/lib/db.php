<?php
/**
 * Database access (PDO / MySQL or MariaDB). Always use prepared statements.
 *
 * Timestamps are stored as DATETIME in APP_TIMEZONE so that DATE(col)
 * groups by the owner's local day without needing MySQL time-zone tables.
 */

declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $name = (string) config('DB_NAME', '');
    if ($name === '') {
        throw new RuntimeException('Database is not configured (DB_NAME missing in .env).');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        (string) config('DB_HOST', '127.0.0.1'),
        config_int('DB_PORT', 3306),
        $name
    );

    $pdo = new PDO($dsn, (string) config('DB_USER', ''), (string) config('DB_PASS', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::ATTR_STRINGIFY_FETCHES  => false,
    ]);
    // Match the connection's NOW() to PHP's timezone (fixed offset at connect time).
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

function now(): string
{
    return date('Y-m-d H:i:s');
}

/** Run a query and return all rows. */
function db_all(string $sql, array $params = []): array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** @return array<string,mixed>|null */
function db_one(string $sql, array $params = []): ?array
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/** @return mixed */
function db_value(string $sql, array $params = [])
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $v = $stmt->fetchColumn();
    return $v === false ? null : $v;
}

function db_exec(string $sql, array $params = []): int
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->rowCount();
}

/* ---------------------------------------------------------------------------
 * Input normalisation helpers (shared by the collector and the dashboard)
 * ------------------------------------------------------------------------ */

/** Trim + cut to a max length; empty / non-scalar → null. */
function clip($value, int $max): ?string
{
    if ($value === null || is_array($value) || is_object($value) || is_bool($value)) {
        return null;
    }
    $value = trim((string) $value);
    // Drop control characters (keeps tabs/newlines out of reports too).
    $value = (string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    if ($value === '') {
        return null;
    }
    return function_exists('mb_substr') ? mb_substr($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
}

/**
 * Number clamped to a range, or null when not numeric.
 *
 * @return int|float|null
 */
function num($value, float $min, float $max, bool $float = false)
{
    if (is_bool($value) || !is_numeric($value)) {
        return null;
    }
    $n = max($min, min($max, (float) $value));
    return $float ? round($n, 3) : (int) round($n);
}

/** Boolean-ish → 1 / 0 / null. */
function flag($value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    return ($value === true || $value === 1 || $value === '1' || $value === 'true') ? 1 : 0;
}
