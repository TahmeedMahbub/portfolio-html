<?php
/**
 * Admin authentication, session hardening and CSRF protection.
 *
 *  - Passwords: password_hash() (bcrypt by default, rehashed when PHP's default changes)
 *  - Session cookie: HttpOnly, SameSite=Strict, Secure on HTTPS, scoped to ADMIN_PATH
 *  - Idle timeout ADMIN_SESSION_IDLE (min), absolute lifetime ADMIN_SESSION_MAX (min)
 *  - Session id regenerated on login; session bound to the User-Agent
 *  - Login throttling per IP and per username (an_rate_limits)
 *  - CSRF token required on every POST
 */

declare(strict_types=1);

const LOGIN_MAX_PER_IP = 5;          // failed attempts per 15 minutes
const LOGIN_MAX_PER_USER = 10;       // failed attempts per hour
const PASSWORD_MIN_LENGTH = 12;

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.gc_maxlifetime', (string) (config_int('ADMIN_SESSION_MAX', 720) * 60));
    session_name(is_https() ? '__Host-an_admin' : 'an_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        // __Host- cookies must use path "/" (they are still HttpOnly + Strict).
        'path'     => is_https() ? '/' : admin_base(),
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    $dir = APP_ROOT . '/storage/sessions';
    if (is_dir($dir) || @mkdir($dir, 0700, true)) {
        session_save_path($dir);
    }
    session_start();
}

/** @return array<string,mixed>|null the logged-in admin row */
function admin_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    admin_session_start();
    if (empty($_SESSION['uid'])) {
        return null;
    }

    $now = time();
    $idle = config_int('ADMIN_SESSION_IDLE', 30) * 60;
    $max = config_int('ADMIN_SESSION_MAX', 720) * 60;
    $expired = ($now - (int) ($_SESSION['last_seen'] ?? 0)) > $idle
        || ($now - (int) ($_SESSION['login_at'] ?? 0)) > $max
        || !hash_equals((string) ($_SESSION['ua'] ?? ''), admin_ua_hash());
    if ($expired) {
        admin_logout();
        $_SESSION['flash'] = ['type' => 'info', 'message' => 'Your session expired. Please sign in again.'];
        return null;
    }

    $row = db_one('SELECT id, username, password_changed_at, last_login_at, last_login_ip FROM an_admins WHERE id = ?', [(int) $_SESSION['uid']]);
    // Invalidate sessions created before the last password change.
    if ($row === null || strtotime((string) $row['password_changed_at']) > (int) $_SESSION['login_at']) {
        admin_logout();
        return null;
    }
    $_SESSION['last_seen'] = $now;
    $user = $row;
    return $user;
}

function admin_ua_hash(): string
{
    return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/** @return string|null error message, or null on success */
function admin_attempt_login(string $username, string $password): ?string
{
    $ip = remote_ip();
    $username = strtolower(trim($username));

    if (rate_limit_count('login_ip', $ip, 900) >= LOGIN_MAX_PER_IP
        || rate_limit_count('login_user', $username, 3600) >= LOGIN_MAX_PER_USER) {
        app_log('warning', 'Admin login throttled', ['ip' => $ip, 'username' => $username]);
        return 'Too many failed attempts. Try again later.';
    }

    $row = db_one('SELECT id, password_hash FROM an_admins WHERE username = ?', [$username]);
    // Verify against a dummy hash when the user doesn't exist (uniform timing).
    $hash = $row['password_hash'] ?? password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT); // hex: bcrypt rejects NUL bytes
    $ok = password_verify($password, $hash) && $row !== null;

    if (!$ok) {
        rate_limit_hit('login_ip', $ip, PHP_INT_MAX, 900);
        rate_limit_hit('login_user', $username, PHP_INT_MAX, 3600);
        app_log('warning', 'Admin login failed', ['ip' => $ip, 'username' => $username]);
        usleep(random_int(200000, 400000));
        return 'Invalid username or password.';
    }

    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        db_exec('UPDATE an_admins SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $row['id']]);
    }
    rate_limit_clear('login_ip', $ip);
    rate_limit_clear('login_user', $username);

    admin_session_start();
    session_regenerate_id(true);
    $_SESSION = [
        'uid'       => (int) $row['id'],
        'login_at'  => time(),
        'last_seen' => time(),
        'ua'        => admin_ua_hash(),
        'csrf'      => bin2hex(random_bytes(32)),
    ];
    db_exec('UPDATE an_admins SET last_login_at = ?, last_login_ip = ? WHERE id = ?', [now(), $ip, $row['id']]);
    app_log('info', 'Admin login', ['username' => $username, 'ip' => $ip]);
    return null;
}

function admin_logout(): void
{
    admin_session_start();
    $_SESSION = [];
    session_regenerate_id(true);
}

function csrf_token(): string
{
    admin_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . h(csrf_token()) . '">';
}

/** Rejects the request unless it carries the session's CSRF token and a same-origin Origin. */
function csrf_verify(): void
{
    $token = (string) ($_POST['_csrf'] ?? '');
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $originOk = $origin === '' || strtolower((string) parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '')) === strtolower($host);
    if ($token === '' || !hash_equals(csrf_token(), $token) || !$originOk) {
        app_log('warning', 'CSRF check failed', ['path' => request_path()]);
        http_response_code(419);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'The form expired. Go back, reload the page and try again.';
        exit;
    }
}

function flash(string $type, string $message): void
{
    admin_session_start();
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/** @return array{type:string,message:string}|null */
function flash_take(): ?array
{
    admin_session_start();
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

function admin_password_problem(string $password, string $confirm, string $username = ''): ?string
{
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    }
    if ($password !== $confirm) {
        return 'Passwords do not match.';
    }
    if ($username !== '' && stripos($password, $username) !== false) {
        return 'Password must not contain the username.';
    }
    return null;
}

function admin_create(string $username, string $password): void
{
    $username = strtolower(trim($username));
    if (!preg_match('/^[a-z0-9._-]{3,64}$/', $username)) {
        throw new InvalidArgumentException('Username must be 3–64 characters: letters, digits, dot, dash or underscore.');
    }
    db_exec(
        'INSERT INTO an_admins (username, password_hash, created_at, password_changed_at) VALUES (?, ?, ?, ?)',
        [$username, password_hash($password, PASSWORD_DEFAULT), now(), now()]
    );
}
