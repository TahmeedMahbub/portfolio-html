<?php
/**
 * Front controller for owner.hishabiz.com
 *
 *   /                 public portfolio
 *   /privacy          analytics privacy notice
 *   /robots.txt       generated from APP_URL
 *   /sitemap.xml      generated from APP_URL
 *   /api/collect      tracking endpoint (POST)
 *   /admin/...        analytics dashboard (ADMIN_PATH, login required)
 *
 * Static files under public/ are served directly by the web server.
 */

declare(strict_types=1);

// Built-in dev server: let it serve existing static files itself.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($file !== __DIR__ . '/' && is_file($file) && substr($file, -4) !== '.php') {
        return false;
    }
}

require dirname(__DIR__) . '/app/bootstrap.php';

$path = request_path();
$admin = admin_base();

if ($path === '/api/collect') {
    require APP_DIR . '/lib/tracking.php';
    handle_collect();
    exit;
}

if ($path === $admin || strpos($path, $admin . '/') === 0) {
    require APP_DIR . '/admin/router.php';
    admin_dispatch(substr($path, strlen($admin)) ?: '/');
    exit;
}

require APP_DIR . '/portfolio.php';
portfolio_dispatch($path);
