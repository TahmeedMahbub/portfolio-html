<?php
/**
 * Admin dashboard routes (mounted at ADMIN_PATH, default /admin).
 */

declare(strict_types=1);

require_once APP_DIR . '/admin/auth.php';
require_once APP_DIR . '/admin/stats.php';
require_once APP_DIR . '/admin/charts.php';
require_once APP_DIR . '/admin/ui.php';
require_once APP_DIR . '/lib/migrate.php';

function admin_headers(): void
{
    base_security_headers();
    header('X-Frame-Options: DENY');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Cache-Control: no-store, private');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; font-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'");
}

function admin_dispatch(string $sub): void
{
    admin_headers();
    $sub = '/' . trim($sub, '/');
    $method = request_method();

    // Public admin routes -------------------------------------------------
    if ($sub === '/setup') {
        admin_setup();
        return;
    }
    if ($sub === '/login') {
        admin_login_page();
        return;
    }
    if ($sub === '/logout') {
        if ($method === 'POST') {
            csrf_verify();
            admin_logout();
            flash('info', 'You have been signed out.');
        }
        redirect(admin_url('login'));
    }

    // Everything else requires a signed-in admin -------------------------
    try {
        $user = admin_user();
    } catch (PDOException $e) {
        app_log('error', 'Admin DB error: ' . $e->getMessage());
        admin_fatal('The database is not reachable or not set up yet. Check .env and run the setup (' . admin_url('setup') . ').');
        return;
    }
    if ($user === null) {
        if (substr($sub, -5) === '.json') {
            json_response(['error' => 'unauthenticated'], 401);
        }
        redirect(admin_url('login', ['next' => $_SERVER['REQUEST_URI'] ?? '']));
    }
    if ($method === 'POST') {
        csrf_verify();
    }

    $f = Filter::fromRequest($_GET);
    $GLOBALS['admin_filter'] = $f;

    $routes = [
        '#^/$#'                          => 'page_overview',
        '#^/live$#'                      => 'page_live',
        '#^/live\.json$#'                => 'page_live_json',
        '#^/sessions$#'                  => 'page_sessions',
        '#^/sessions/(\d+)$#'            => 'page_session',
        '#^/sessions/(\d+)/delete$#'     => 'action_session_delete',
        '#^/visitors$#'                  => 'page_visitors',
        '#^/visitors/(\d+)$#'            => 'page_visitor',
        '#^/visitors/(\d+)/label$#'      => 'action_visitor_label',
        '#^/visitors/(\d+)/delete$#'     => 'action_visitor_delete',
        '#^/sources$#'                   => 'page_sources',
        '#^/audience$#'                  => 'page_audience',
        '#^/technology$#'                => 'page_technology',
        '#^/content$#'                   => 'page_content',
        '#^/engagement$#'                => 'page_engagement',
        '#^/performance$#'               => 'page_performance',
        '#^/events$#'                    => 'page_events',
        '#^/export/(sessions|events)\.csv$#' => 'page_export',
        '#^/account$#'                   => 'page_account',
        '#^/maintenance/(prune|geo)$#'   => 'action_maintenance',
    ];
    foreach ($routes as $re => $handler) {
        if (preg_match($re, $sub, $m)) {
            $isAction = strpos($handler, 'action_') === 0;
            if ($isAction && $method !== 'POST') {
                http_response_code(405);
                header('Allow: POST');
                return;
            }
            require_once APP_DIR . '/admin/pages.php';
            $handler($f, $m[1] ?? null);
            return;
        }
    }
    http_response_code(404);
    admin_render('notfound', [], 'Not found');
}

/** Render a view inside the dashboard layout. */
function admin_render(string $view, array $vars, string $title, string $active = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    $f = $GLOBALS['admin_filter'] ?? null;
    $user = admin_user();
    extract($vars, EXTR_SKIP);
    ob_start();
    require APP_DIR . '/admin/views/' . $view . '.php';
    $body = (string) ob_get_clean();
    require APP_DIR . '/admin/views/layout.php';
}

function admin_fatal(string $message): void
{
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    $title = 'Unavailable';
    $body = '<div class="card narrow"><h1>Dashboard unavailable</h1><p>' . h($message) . '</p></div>';
    $user = null;
    $f = null;
    $active = '';
    require APP_DIR . '/admin/views/layout.php';
}

/* ------------------------------------------------------------------------- */
/* Login                                                                     */
/* ------------------------------------------------------------------------- */

function admin_login_page(): void
{
    $error = null;
    $next = (string) ($_GET['next'] ?? $_POST['next'] ?? '');
    // Only allow redirects back into the admin area.
    if ($next === '' || strpos($next, admin_base()) !== 0 || strpos($next, '//') !== false) {
        $next = admin_url();
    }

    try {
        if (!db_value("SELECT COUNT(*) FROM an_admins")) {
            redirect(admin_url('setup'));
        }
        if (admin_user() !== null) {
            redirect($next);
        }
        if (request_method() === 'POST') {
            csrf_verify();
            $error = admin_attempt_login((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''));
            if ($error === null) {
                redirect($next);
            }
        }
    } catch (PDOException $e) {
        app_log('error', 'Login DB error: ' . $e->getMessage());
        redirect(admin_url('setup'));
    }

    $GLOBALS['admin_filter'] = null;
    header('Content-Type: text/html; charset=utf-8');
    $title = 'Sign in';
    $user = null;
    $f = null;
    $active = '';
    $flash = flash_take();
    ob_start();
    require APP_DIR . '/admin/views/login.php';
    $body = (string) ob_get_clean();
    require APP_DIR . '/admin/views/layout.php';
}

/* ------------------------------------------------------------------------- */
/* First-run setup: migrations + first admin (needs SETUP_TOKEN)             */
/* ------------------------------------------------------------------------- */

/** Throttle setup attempts; before the schema exists, fall back to a fixed delay. */
function setup_rate_ok(): bool
{
    try {
        return rate_limit_hit('setup', remote_ip(), 10, 900);
    } catch (PDOException $e) {
        usleep(500000);
        return true;
    }
}

function admin_setup(): void
{
    $token = (string) config('SETUP_TOKEN', '');
    $error = null;
    $done = null;

    try {
        $hasAdmins = false;
        try {
            $hasAdmins = (int) db_value('SELECT COUNT(*) FROM an_admins') > 0;
        } catch (PDOException $e) {
            if (strpos($e->getMessage(), '1146') === false && stripos($e->getMessage(), "doesn't exist") === false) {
                throw $e; // a connection error, not a missing table
            }
        }
        $pending = migrate_pending();

        // Once an admin exists, setup can only apply new migrations (for a signed-in admin).
        if ($hasAdmins && (admin_user() === null)) {
            http_response_code(404);
            admin_render('notfound', [], 'Not found');
            return;
        }

        if (request_method() === 'POST') {
            csrf_verify();
            if (!$hasAdmins) {
                if (strlen($token) < 16) {
                    $error = 'Set SETUP_TOKEN (at least 16 characters) in .env first.';
                } elseif (!setup_rate_ok()) {
                    $error = 'Too many attempts. Try again later.';
                } elseif (!hash_equals($token, (string) ($_POST['token'] ?? ''))) {
                    $error = 'Invalid setup token.';
                    app_log('warning', 'Invalid setup token', ['ip' => remote_ip()]);
                }
            }
            if ($error === null) {
                $applied = migrate_run();
                if (!$hasAdmins) {
                    $username = (string) ($_POST['username'] ?? '');
                    $password = (string) ($_POST['password'] ?? '');
                    $error = admin_password_problem($password, (string) ($_POST['password_confirm'] ?? ''), $username);
                    if ($error === null) {
                        try {
                            admin_create($username, $password);
                            app_log('info', 'First admin created via setup', ['username' => $username]);
                            flash('success', 'Setup complete. Sign in with your new account.');
                            redirect(admin_url('login'));
                        } catch (InvalidArgumentException $e) {
                            $error = $e->getMessage();
                        }
                    }
                } else {
                    $done = $applied ? 'Applied: ' . implode(', ', $applied) : 'The database is already up to date.';
                    $pending = migrate_pending();
                }
            }
        }
    } catch (PDOException $e) {
        app_log('error', 'Setup DB error: ' . $e->getMessage());
        admin_fatal('Cannot connect to the database. Check DB_HOST, DB_NAME, DB_USER and DB_PASS in .env.');
        return;
    }

    header('Content-Type: text/html; charset=utf-8');
    $title = 'Setup';
    $user = $hasAdmins ? admin_user() : null;
    $f = null;
    $active = '';
    $tokenConfigured = strlen($token) >= 16;
    ob_start();
    require APP_DIR . '/admin/views/setup.php';
    $body = (string) ob_get_clean();
    require APP_DIR . '/admin/views/layout.php';
}
