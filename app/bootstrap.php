<?php
/**
 * Application bootstrap: loads configuration, helpers and error handling.
 * Everything under app/ lives outside the web root (public/).
 *
 * PHP 7.4+ compatible, no Composer dependencies.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('APP_DIR', __DIR__);

require APP_DIR . '/lib/config.php';
require APP_DIR . '/lib/log.php';
require APP_DIR . '/lib/db.php';
require APP_DIR . '/lib/http.php';
require APP_DIR . '/lib/useragent.php';
require APP_DIR . '/lib/source.php';
require APP_DIR . '/lib/geo.php';
require APP_DIR . '/lib/ratelimit.php';

config_load(APP_ROOT . '/.env');
date_default_timezone_set((string) config('APP_TIMEZONE', 'UTC'));

error_reporting(E_ALL);
ini_set('display_errors', config_bool('APP_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

set_exception_handler(static function (Throwable $e): void {
    app_log('error', 'Uncaught ' . get_class($e) . ': ' . $e->getMessage(), [
        'file' => $e->getFile() . ':' . $e->getLine(),
    ]);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo config_bool('APP_DEBUG') ? (string) $e : 'Internal server error.';
});
