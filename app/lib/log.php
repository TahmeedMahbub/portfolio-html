<?php
/**
 * File logger: storage/logs/app-YYYY-MM.log (one JSON object per line).
 * Falls back to PHP's error_log() when the directory is not writable.
 */

declare(strict_types=1);

function app_log(string $level, string $message, array $context = []): void
{
    static $minLevel = null;
    $levels = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];
    if ($minLevel === null) {
        $minLevel = $levels[strtolower((string) config('LOG_LEVEL', 'info'))] ?? 1;
    }
    if (($levels[$level] ?? 3) < $minLevel) {
        return;
    }

    $line = json_encode([
        'time'    => date('c'),
        'level'   => $level,
        'message' => $message,
        'context' => $context ?: null,
        'uri'     => $_SERVER['REQUEST_URI'] ?? (PHP_SAPI === 'cli' ? 'cli' : null),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";

    $dir = APP_ROOT . '/storage/logs';
    $file = $dir . '/app-' . date('Y-m') . '.log';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    if (@file_put_contents($file, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log('[portfolio] ' . trim($line));
    }
}
