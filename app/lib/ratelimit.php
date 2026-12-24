<?php
/**
 * Fixed-window rate limiter stored in MySQL (an_rate_limits).
 * Works on shared hosting without APCu/Redis. Subjects are HMAC-hashed.
 */

declare(strict_types=1);

/**
 * Count one hit and report whether the subject is still within the limit.
 *
 * @param string $scope   e.g. "collect", "login"
 * @param string $subject e.g. an IP address or username
 */
function rate_limit_hit(string $scope, string $subject, int $limit, int $windowSeconds): bool
{
    $window = (int) (floor(time() / $windowSeconds) * $windowSeconds);
    $hash = hash_hmac('sha256', $scope . '|' . $subject, app_secret());

    db_exec(
        'INSERT INTO an_rate_limits (scope, subject_hash, window_start, hits) VALUES (?, ?, ?, 1)
         ON DUPLICATE KEY UPDATE hits = hits + 1',
        [$scope, $hash, $window]
    );
    $hits = (int) db_value(
        'SELECT hits FROM an_rate_limits WHERE scope = ? AND subject_hash = ? AND window_start = ?',
        [$scope, $hash, $window]
    );

    // Opportunistic cleanup (~1% of calls) of windows older than a day.
    if (mt_rand(1, 100) === 1) {
        db_exec('DELETE FROM an_rate_limits WHERE window_start < ?', [time() - 86400]);
    }

    return $hits <= $limit;
}

/** Current hit count without incrementing. */
function rate_limit_count(string $scope, string $subject, int $windowSeconds): int
{
    $window = (int) (floor(time() / $windowSeconds) * $windowSeconds);
    $hash = hash_hmac('sha256', $scope . '|' . $subject, app_secret());
    return (int) db_value(
        'SELECT hits FROM an_rate_limits WHERE scope = ? AND subject_hash = ? AND window_start = ?',
        [$scope, $hash, $window]
    );
}

function rate_limit_clear(string $scope, string $subject): void
{
    $hash = hash_hmac('sha256', $scope . '|' . $subject, app_secret());
    db_exec('DELETE FROM an_rate_limits WHERE scope = ? AND subject_hash = ?', [$scope, $hash]);
}
