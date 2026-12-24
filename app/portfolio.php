<?php
/**
 * Public site routes: portfolio, privacy notice, robots.txt, sitemap.xml.
 */

declare(strict_types=1);

require_once APP_DIR . '/views/portfolio/components.php';

function portfolio_content(): array
{
    static $content = null;
    if ($content === null) {
        $content = require APP_DIR . '/content/portfolio.php';
    }
    return $content;
}

function portfolio_dispatch(string $path): void
{
    base_security_headers();

    if (!in_array(request_method(), ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }

    switch ($path) {
        case '/':
        case '/index.php':
        case '/index.html':
            if ($path !== '/') {
                redirect('/' . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']), 301);
            }
            portfolio_home();
            return;
        case '/privacy':
            portfolio_privacy();
            return;
        case '/robots.txt':
            header('Content-Type: text/plain; charset=utf-8');
            echo "# robots.txt — " . app_url('/') . "\nUser-agent: *\nAllow: /\nDisallow: " . admin_base() . "/\nDisallow: /api/\n\nSitemap: " . app_url('/sitemap.xml') . "\n";
            return;
        case '/sitemap.xml':
            header('Content-Type: application/xml; charset=utf-8');
            $lastmod = date('Y-m-d', (int) filemtime(APP_DIR . '/content/portfolio.php'));
            echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
                . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
                . '  <url>' . "\n"
                . '    <loc>' . h(app_url('/')) . '</loc>' . "\n"
                . '    <lastmod>' . $lastmod . '</lastmod>' . "\n"
                . '    <changefreq>monthly</changefreq>' . "\n"
                . '    <priority>1.0</priority>' . "\n"
                . '  </url>' . "\n"
                . '</urlset>' . "\n";
            return;
        default:
            portfolio_not_found();
    }
}

/** Settings handed to analytics.js through data attributes. */
function tracking_settings(): array
{
    return [
        'enabled'     => config_bool('TRACKING_ENABLED', true),
        'endpoint'    => '/api/collect',
        'consent'     => in_array(config('TRACKING_CONSENT', 'off'), ['off', 'opt-in', 'opt-out'], true) ? (string) config('TRACKING_CONSENT', 'off') : 'off',
        'respect_dnt' => config_bool('TRACKING_RESPECT_DNT', true),
        'timeout'     => max(1, config_int('TRACKING_SESSION_TIMEOUT', 30)),
    ];
}

function portfolio_home(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: SAMEORIGIN');
    header('Cache-Control: public, max-age=300');
    $content = portfolio_content();
    $tracking = tracking_settings();
    require APP_DIR . '/views/portfolio/page.php';
}

function portfolio_privacy(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: SAMEORIGIN');
    $content = portfolio_content();
    $tracking = tracking_settings();
    require APP_DIR . '/views/portfolio/privacy.php';
}

function portfolio_not_found(): void
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $content = portfolio_content();
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
        . '<title>Not found — ' . h($content['site']['name']) . '</title><meta name="robots" content="noindex">'
        . '<link rel="stylesheet" href="' . h(asset('assets/css/style.css')) . '"></head><body>'
        . '<main id="main" style="margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center;text-align:center">'
        . '<div><p class="section-label">404</p><h1 class="section-title">Page not found</h1>'
        . '<p class="section-desc" style="margin:0 auto 1.5rem">The page you are looking for does not exist.</p>'
        . '<a class="sidebar-cta" href="/" style="display:inline-block">Back to the portfolio</a></div></main></body></html>';
}
