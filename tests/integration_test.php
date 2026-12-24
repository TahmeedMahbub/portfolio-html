<?php
/**
 * End-to-end tests against a running instance and its database.
 *
 *   php -S 127.0.0.1:8092 -t public public/index.php     (with the env below)
 *   TEST_BASE_URL=http://127.0.0.1:8092 php tests/integration_test.php
 *
 * Requires an EMPTY test database (it is wiped first) and SETUP_TOKEN set.
 * Never point this at production.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$BASE = rtrim((string) (getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8092'), '/');
$ORIGIN = $BASE;
$JAR = tempnam(sys_get_temp_dir(), 'jar');
$passed = 0;
$failed = 0;

if (getenv('I_UNDERSTAND_THIS_WIPES_THE_DB') !== '1') {
    fwrite(STDERR, "Refusing to run: set I_UNDERSTAND_THIS_WIPES_THE_DB=1 (database " . config('DB_NAME') . " will be wiped).\n");
    exit(2);
}

function ok(bool $cond, string $name, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  \033[32m✔\033[0m $name\n";
    } else {
        $failed++;
        echo "  \033[31m✘ $name\033[0m" . ($detail !== '' ? "  → $detail" : '') . "\n";
    }
}

function section(string $t): void
{
    echo "\n\033[1m$t\033[0m\n";
}

/** @return array{status:int,body:string,headers:string,location:?string} */
function req(string $method, string $path, $body = null, array $headers = [], bool $cookies = true): array
{
    global $BASE, $JAR;
    $ch = curl_init($BASE . $path);
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
    ];
    if ($cookies) {
        $opts[CURLOPT_COOKIEJAR] = $JAR;
        $opts[CURLOPT_COOKIEFILE] = $JAR;
    }
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = is_array($body) ? http_build_query($body) : $body;
    }
    curl_setopt_array($ch, $opts);
    $raw = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hsize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headersRaw = substr($raw, 0, $hsize);
    $location = preg_match('/^Location:\s*(\S+)/mi', $headersRaw, $m) ? $m[1] : null;
    return ['status' => $status, 'body' => substr($raw, $hsize), 'headers' => $headersRaw, 'location' => $location];
}

function track(array $payload, array $extraHeaders = []): array
{
    global $ORIGIN;
    $r = req('POST', '/api/collect', json_encode($payload), array_merge(['Content-Type: text/plain;charset=UTF-8', 'Origin: ' . $ORIGIN], $extraHeaders), false);
    $r['json'] = json_decode($r['body'], true);
    return $r;
}

function csrf_from(string $html): string
{
    return preg_match('/name="_csrf" value="([a-f0-9]+)"/', $html, $m) ? $m[1] : '';
}

function key_(string $prefix): string
{
    return substr($prefix . bin2hex(random_bytes(16)), 0, 32);
}

function pv(string $v, string $s, string $p, array $extra = []): array
{
    return array_merge([
        'a' => 'pv', 'v' => $v, 's' => $s, 'p' => $p, 'url' => 'https://owner.hishabiz.com/?utm_source=linkedin&utm_medium=social&utm_campaign=cv',
        'path' => '/', 'title' => 'Tahmeed Mahbub', 'ref' => 'https://www.linkedin.com/feed/',
        'utm' => ['source' => 'linkedin', 'medium' => 'social', 'campaign' => 'cv'],
        'c' => ['language' => 'en-US', 'timezone' => 'Asia/Dhaka', 'screen_w' => 1920, 'screen_h' => 1080, 'viewport_w' => 1280, 'viewport_h' => 900, 'dpr' => 1.5, 'dark_mode' => 1],
        'consent' => 'not-required',
    ], $extra);
}

/* ========================================================================= */
section('0. Fresh database');
$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (db_all("SELECT table_name t FROM information_schema.tables WHERE table_schema = DATABASE()") as $t) {
    $pdo->exec('DROP TABLE `' . $t['t'] . '`');
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
ok(true, 'test database wiped');

/* ========================================================================= */
section('1. First-run setup (/admin/setup)');
$r = req('GET', '/admin');
ok($r['status'] === 303 && strpos((string) $r['location'], '/admin/login') !== false, 'unauthenticated /admin redirects to login', (string) $r['location']);
$r = req('GET', '/admin/login');
ok($r['status'] === 303 && strpos((string) $r['location'], '/admin/setup') !== false, 'login redirects to setup while the schema/admin is missing');
$r = req('GET', '/admin/setup');
ok($r['status'] === 200 && strpos($r['body'], 'First-time setup') !== false, 'setup page renders');
$csrf = csrf_from($r['body']);
$r = req('POST', '/admin/setup', ['_csrf' => $csrf, 'token' => 'wrong-token', 'username' => 'owner', 'password' => 'a-long-password-1', 'password_confirm' => 'a-long-password-1']);
ok(strpos($r['body'], 'Invalid setup token') !== false, 'wrong setup token is rejected');
$r = req('POST', '/admin/setup', ['token' => config('SETUP_TOKEN'), 'username' => 'owner', 'password' => 'x', 'password_confirm' => 'x']);
ok($r['status'] === 419, 'setup POST without CSRF token is rejected (419)');
$r = req('POST', '/admin/setup', ['_csrf' => $csrf, 'token' => config('SETUP_TOKEN'), 'username' => 'owner', 'password' => 'short', 'password_confirm' => 'short']);
ok(strpos($r['body'], 'at least 12') !== false, 'weak password is rejected');
$r = req('POST', '/admin/setup', ['_csrf' => $csrf, 'token' => config('SETUP_TOKEN'), 'username' => 'Owner', 'password' => 'correct horse battery', 'password_confirm' => 'correct horse battery']);
ok($r['status'] === 303 && strpos((string) $r['location'], '/admin/login') !== false, 'valid setup creates the account and redirects to login');
$admin = db_one('SELECT * FROM an_admins');
ok($admin !== null && $admin['username'] === 'owner', 'admin stored with normalised username');
ok($admin !== null && strpos($admin['password_hash'], '$2y$') === 0 && password_verify('correct horse battery', $admin['password_hash']), 'password stored as bcrypt hash');
ok((int) db_value("SELECT COUNT(*) FROM an_migrations") === count(glob(APP_ROOT . '/database/migrations/*.sql')), 'all migrations recorded');
$r = req('GET', '/admin/setup', null, [], false);
ok($r['status'] === 404, 'setup is closed (404) once an admin exists');

/* ========================================================================= */
section('2. Authentication & access control');
foreach (['/admin', '/admin/sessions', '/admin/visitors/1', '/admin/export/sessions.csv'] as $p) {
    $r = req('GET', $p, null, [], false);
    ok($r['status'] === 303 && strpos((string) $r['location'], '/admin/login') !== false, "anonymous GET $p → login");
}
$r = req('GET', '/admin/live.json', null, [], false);
ok($r['status'] === 401, 'anonymous live.json → 401 JSON');
$r = req('GET', '/admin/login');
$csrf = csrf_from($r['body']);
ok($csrf !== '', 'login form carries a CSRF token');
ok(strpos($r['headers'], "Content-Security-Policy: default-src 'self'") !== false, 'admin sends a strict CSP');
ok(stripos($r['headers'], 'X-Frame-Options: DENY') !== false, 'admin forbids framing');
$fresh = req('GET', '/admin/login', null, [], false);
ok(preg_match('/Set-Cookie: (__Host-)?an_admin=[^;]+;.*HttpOnly/i', $fresh['headers']) === 1 && stripos($fresh['headers'], 'SameSite=Strict') !== false, 'session cookie is HttpOnly + SameSite=Strict');
// && stripos($r['headers'], 'SameSite=Strict') !== false, 'session cookie is HttpOnly + SameSite=Strict');
$r = req('POST', '/admin/login', ['_csrf' => $csrf, 'username' => 'owner', 'password' => 'wrong password!!']);
ok($r['status'] === 200 && strpos($r['body'], 'Invalid username or password') !== false, 'wrong password rejected with a generic message');
$r = req('POST', '/admin/login', ['_csrf' => $csrf, 'username' => 'nobody', 'password' => 'wrong password!!']);
ok(strpos($r['body'], 'Invalid username or password') !== false, 'unknown user gets the same message');
$r = req('POST', '/admin/login', ['_csrf' => 'bad', 'username' => 'owner', 'password' => 'correct horse battery']);
ok($r['status'] === 419, 'login with a bad CSRF token is rejected');
$r = req('POST', '/admin/login', ['_csrf' => $csrf, 'username' => 'owner', 'password' => 'correct horse battery', 'next' => 'https://evil.example/']);
ok($r['status'] === 303 && $r['location'] === '/admin', 'login succeeds and ignores an off-site "next" redirect', (string) $r['location']);
$r = req('GET', '/admin');
ok($r['status'] === 200 && strpos($r['body'], 'Overview') !== false, 'dashboard loads after login');
$r = req('GET', '/admin/no-such-page');
ok($r['status'] === 404, 'unknown admin route → 404');
$r = req('GET', '/admin/maintenance/prune');
ok($r['status'] === 405, 'state-changing route refuses GET');
$r = req('POST', '/admin/maintenance/prune', ['_csrf' => 'nope']);
ok($r['status'] === 419, 'state-changing POST without valid CSRF → 419');

/* ========================================================================= */
section('3. Tracking endpoint: validation, origin, CORS');
$r = req('POST', '/api/collect', '{}', ['Content-Type: text/plain'], false);
ok($r['status'] === 403, 'request without Origin/Referer → 403');
$r = req('POST', '/api/collect', '{}', ['Content-Type: text/plain', 'Origin: https://evil.example'], false);
ok($r['status'] === 403, 'request from a foreign origin → 403');
$r = req('OPTIONS', '/api/collect', null, ['Origin: ' . $ORIGIN, 'Access-Control-Request-Method: POST'], false);
ok($r['status'] === 204, 'CORS preflight → 204');
$r = req('GET', '/api/collect', null, ['Origin: ' . $ORIGIN], false);
ok($r['status'] === 405, 'GET on the collector → 405');
ok(track(['a' => 'pv', 'v' => 'short', 's' => key_('s'), 'p' => key_('p')])['status'] === 400, 'malformed visitor key → 400');
$r = req('POST', '/api/collect', 'not json', ['Origin: ' . $ORIGIN], false);
ok($r['status'] === 400, 'invalid JSON → 400');
ok(track(['a' => 'zzz', 'v' => key_('v'), 's' => key_('s'), 'p' => key_('p')])['status'] === 400, 'unknown action → 400');
$r = req('POST', '/api/collect', str_repeat('x', 70000), ['Origin: ' . $ORIGIN], false);
ok($r['status'] === 413, 'oversized body → 413');
$r = track(pv(key_('v'), key_('s'), key_('p')), ['DNT: 1']);
ok($r['status'] === 202 && ($r['json']['skipped'] ?? '') === 'dnt', 'Do Not Track is honoured server-side');
ok((int) db_value('SELECT COUNT(*) FROM an_sessions') === 0, 'nothing stored for the DNT request');

/* ========================================================================= */
section('4. Visitor registration, sessions, pageviews (idempotent)');
$V = key_('vis');
$S1 = key_('ses');
$P1 = key_('pgv');
$r = track(pv($V, $S1, $P1));
ok($r['status'] === 200 && ($r['json']['new_session'] ?? null) === true, 'first pageview creates a session', $r['body']);
$visitor = db_one('SELECT * FROM an_visitors WHERE visitor_key = ?', [$V]);
ok($visitor !== null && (int) $visitor['session_count'] === 1 && (int) $visitor['pageview_count'] === 1, 'visitor registered with 1 session / 1 pageview');
ok($visitor !== null && $visitor['first_channel'] === 'social' && $visitor['first_source'] === 'LinkedIn', 'first-touch source recorded (social / LinkedIn)');
$s = db_one('SELECT * FROM an_sessions WHERE session_key = ?', [$S1]);
ok($s !== null && (int) $s['visit_number'] === 1 && (int) $s['is_returning'] === 0, 'session is visit #1, not returning');
ok($s !== null && $s['utm_campaign'] === 'cv' && $s['referrer_host'] === 'linkedin.com' && $s['landing_path'] === '/', 'UTM, referrer host and landing page stored');
ok($s !== null && $s['browser'] === 'Chrome' && $s['os'] === 'Windows' && $s['device_type'] === 'desktop', 'UA parsed (Chrome / Windows / desktop)');
ok($s !== null && (int) $s['screen_w'] === 1920 && $s['timezone'] === 'Asia/Dhaka' && (int) $s['dark_mode'] === 1, 'client environment stored');
ok($s !== null && (int) $s['engaged'] === 0, 'single pageview starts as a bounce');

$r = track(pv($V, $S1, $P1));
ok($r['status'] === 200 && ($r['json']['new_session'] ?? null) === false, 'retrying the same pageview is accepted');
ok((int) db_value('SELECT COUNT(*) FROM an_pageviews WHERE session_id = ?', [$s['id']]) === 1, 'retry did not duplicate the pageview');
ok((int) db_value('SELECT pageview_count FROM an_sessions WHERE id = ?', [$s['id']]) === 1, 'retry did not inflate counters');

$P2 = key_('pgv');
track(pv($V, $S1, $P2, ['path' => '/privacy', 'url' => 'https://owner.hishabiz.com/privacy', 'ref' => 'https://owner.hishabiz.com/']));
$s = db_one('SELECT * FROM an_sessions WHERE id = ?', [$s['id']]);
ok((int) $s['pageview_count'] === 2 && (int) $s['engaged'] === 1 && $s['exit_path'] === '/privacy', 'second page joins the same session; now engaged; exit page updated');
ok((int) db_value('SELECT session_count FROM an_visitors WHERE visitor_key = ?', [$V]) === 1, 'navigation within a visit is not a new session');

$r = track(pv(key_('oth'), $S1, key_('p')));
ok($r['status'] === 403, 'another visitor cannot write into this session');

/* ========================================================================= */
section('5. Pings, scroll, active time, Web Vitals, session end');
$r = track(['a' => 'ping', 'v' => $V, 's' => $S1, 'p' => $P1, 'dur' => 42, 'active' => 30, 'scroll' => 64, 'perf' => ['ttfb' => 120, 'fcp' => 800, 'lcp' => 1400, 'cls' => 0.02, 'inp' => 80, 'dom' => 900, 'load' => 1300]]);
ok($r['status'] === 200, 'ping accepted');
$pvRow = db_one('SELECT * FROM an_pageviews WHERE pv_key = ?', [$P1]);
ok((int) $pvRow['active_seconds'] === 30 && (int) $pvRow['max_scroll'] === 64 && (int) $pvRow['lcp_ms'] === 1400 && (float) $pvRow['cls'] === 0.02, 'pageview timing, scroll and vitals stored');
track(['a' => 'ping', 'v' => $V, 's' => $S1, 'p' => $P1, 'dur' => 10, 'active' => 5, 'scroll' => 10]);
$pvRow = db_one('SELECT * FROM an_pageviews WHERE pv_key = ?', [$P1]);
ok((int) $pvRow['active_seconds'] === 30 && (int) $pvRow['max_scroll'] === 64, 'stale/out-of-order ping never lowers values');
track(['a' => 'ping', 'v' => $V, 's' => $S1, 'p' => $P2, 'dur' => 20, 'active' => 12, 'scroll' => 90, 'end' => 1]);
$s = db_one('SELECT * FROM an_sessions WHERE session_key = ?', [$S1]);
ok((int) $s['active_seconds'] === 42 && (int) $s['max_scroll'] === 90, 'session active time = sum of pageviews (30+12), max scroll 90');
ok($s['ended_at'] !== null, 'end ping closes the session');
ok((int) db_value('SELECT total_active_seconds FROM an_visitors WHERE visitor_key = ?', [$V]) === 42, 'visitor lifetime active time updated');
ok(track(['a' => 'ping', 'v' => $V, 's' => key_('nos'), 'p' => $P1])['status'] === 404, 'ping for an unknown session → 404 (client retries later)');

/* ========================================================================= */
section('6. Events (dedup, validation, engagement)');
$events = [
    ['q' => 1, 't' => 'section', 'n' => 'projects', 'd' => 12],
    ['q' => 2, 't' => 'project', 'n' => 'Hishabiz', 'd' => 8],
    ['q' => 3, 't' => 'project_click', 'n' => 'Hishabiz', 'v' => 'outbound | https://hishabiz.com | Live demo of Hishabiz'],
    ['q' => 4, 't' => 'click', 'n' => 'email', 'v' => 'mailto:tahmeedmahbub@gmail.com | Email'],
    ['q' => 5, 't' => 'copy', 'n' => 'text', 'v' => '=HYPERLINK("http://x")'],
    ['q' => 6, 't' => 'BAD TYPE!', 'n' => 'x'],
    ['q' => 7, 't' => 'custom', 'n' => '<script>alert(1)</script>', 'v' => '<img src=x onerror=alert(1)>'],
];
$r = track(['a' => 'ev', 'v' => $V, 's' => $S1, 'p' => $P1, 'e' => $events]);
ok($r['status'] === 200 && ($r['json']['stored'] ?? 0) === 6 && ($r['json']['rejected'] ?? 0) === 1, '6 valid events stored, 1 malformed rejected', $r['body']);
$r = track(['a' => 'ev', 'v' => $V, 's' => $S1, 'p' => $P1, 'e' => $events]);
ok(($r['json']['stored'] ?? -1) === 0, 'resending the same batch stores nothing (dedup by seq)');
ok((int) db_value('SELECT COUNT(*) FROM an_events WHERE session_id = ?', [$s['id']]) === 6, 'exactly 6 events in the database');
ok((int) db_value('SELECT event_count FROM an_sessions WHERE id = ?', [$s['id']]) === 6, 'session event counter matches');
$r = track(['a' => 'ev', 'v' => $V, 's' => $S1, 'p' => key_('missing'), 'e' => [['q' => 1, 't' => 'click', 'n' => 'x']]]);
ok($r['status'] === 404, 'events for an unknown pageview → 404 (queued client-side until the pageview lands)');

/* ========================================================================= */
section('7. Returning visitor & new sessions');
$S2 = key_('ses');
track(pv($V, $S2, key_('pgv'), ['ref' => null, 'utm' => [], 'url' => 'https://owner.hishabiz.com/']));
$s2 = db_one('SELECT * FROM an_sessions WHERE session_key = ?', [$S2]);
ok($s2 !== null && (int) $s2['visit_number'] === 2 && (int) $s2['is_returning'] === 1, 'second session is visit #2 and returning');
ok($s2 !== null && $s2['channel'] === 'direct', 'no referrer/UTM → direct');
$visitor = db_one('SELECT * FROM an_visitors WHERE visitor_key = ?', [$V]);
ok((int) $visitor['session_count'] === 2 && $visitor['first_source'] === 'LinkedIn', 'visitor now has 2 sessions; first-touch source kept');
$r = track(pv(key_('bot'), key_('ses'), key_('pgv')), ['User-Agent: Googlebot/2.1 (+http://www.google.com/bot.html)']);
$bot = db_one('SELECT is_bot, bot_reason FROM an_sessions ORDER BY id DESC LIMIT 1');
ok((int) $bot['is_bot'] === 1 && strpos((string) $bot['bot_reason'], 'bot') !== false, 'crawler flagged as bot', json_encode($bot));
$r = track(pv(key_('wd'), key_('ses'), key_('pgv'), ['c' => ['webdriver' => 1]]));
ok((int) db_value('SELECT is_bot FROM an_sessions ORDER BY id DESC LIMIT 1') === 1, 'navigator.webdriver flagged as bot');

/* ========================================================================= */
section('8. Geolocation & cache');
$GV = key_('geo');
$GS = key_('ses');
$r = track(pv($GV, $GS, key_('pgv')), ['X-Forwarded-For: 8.8.8.8']);
usleep(300000);
$g = db_one('SELECT ip, geo_status, country_code, country, isp, asn FROM an_sessions WHERE session_key = ?', [$GS]);
if (($g['geo_status'] ?? '') === 'ok') {
    ok($g['country_code'] === 'US' && $g['isp'] !== null, 'public IP geolocated (8.8.8.8 → US, ISP set)', json_encode($g));
    $cache = db_one('SELECT ok, fetched_at FROM an_ip_cache WHERE ip_hash = ?', [hash_hmac('sha256', 'geo|8.8.8.8', app_secret())]);
    ok($cache !== null && (int) $cache['ok'] === 1, 'result cached (keyed by HMAC, no raw IP)');
    ok((int) db_value("SELECT COUNT(*) FROM an_ip_cache WHERE data LIKE '%8.8.8.8%'") === 0, 'cache rows hold no raw IP');
    $GS2 = key_('ses');
    track(pv($GV, $GS2, key_('pgv')), ['X-Forwarded-For: 8.8.8.8']);
    usleep(200000);
    $cache2 = db_one('SELECT fetched_at FROM an_ip_cache WHERE ip_hash = ?', [hash_hmac('sha256', 'geo|8.8.8.8', app_secret())]);
    ok($cache2['fetched_at'] === $cache['fetched_at'] && db_value('SELECT geo_status FROM an_sessions WHERE session_key = ?', [$GS2]) === 'ok', 'second visit served from cache');
} else {
    ok(false, 'public IP geolocated', 'geo_status=' . ($g['geo_status'] ?? 'null') . ' (is ip-api.com reachable from here?)');
}
// Failure path: a cached recent failure must short-circuit and mark the session failed.
db_exec('REPLACE INTO an_ip_cache (ip_hash, ok, data, fetched_at) VALUES (?, 0, NULL, ?)', [hash_hmac('sha256', 'geo|1.1.1.1', app_secret()), now()]);
$FS = key_('ses');
track(pv(key_('fail'), $FS, key_('pgv')), ['X-Forwarded-For: 1.1.1.1']);
usleep(200000);
ok(db_value('SELECT geo_status FROM an_sessions WHERE session_key = ?', [$FS]) === 'failed', 'provider failure is cached and the session marked failed (no crash, data still stored)');
$LS = key_('ses');
track(pv(key_('loc'), $LS, key_('pgv')));
usleep(200000);
ok(db_value('SELECT geo_status FROM an_sessions WHERE session_key = ?', [$LS]) === 'skipped', 'private/loopback IP is skipped');

/* ========================================================================= */
section('9. Dashboard numbers match the database');
$sqlKpi = db_one("SELECT COUNT(*) sessions, COUNT(DISTINCT visitor_id) visitors, SUM(pageview_count) pageviews,
                         COUNT(DISTINCT CASE WHEN is_returning = 1 THEN visitor_id END) returning_v
                    FROM an_sessions WHERE is_bot = 0 AND DATE(started_at) = CURDATE()");
$r = req('GET', '/admin?range=today');
preg_match_all('/<p class="tile-label">([^<]+?)(?: <span|<\/p>).*?<p class="tile-value">([^<]+)<\/p>/s', $r['body'], $m, PREG_SET_ORDER);
$tiles = [];
foreach ($m as $t) {
    $tiles[trim($t[1])] = trim($t[2]);
}
ok(($tiles['Visitors'] ?? null) === (string) $sqlKpi['visitors'], 'Visitors tile = SQL (' . $sqlKpi['visitors'] . ')', json_encode($tiles));
ok(($tiles['Sessions'] ?? null) === (string) $sqlKpi['sessions'], 'Sessions tile = SQL (' . $sqlKpi['sessions'] . ')');
ok(($tiles['Pageviews'] ?? null) === (string) $sqlKpi['pageviews'], 'Pageviews tile = SQL (' . $sqlKpi['pageviews'] . ')');
ok(($tiles['Returning visitors'] ?? null) === (string) $sqlKpi['returning_v'], 'Returning visitors tile = SQL (' . $sqlKpi['returning_v'] . ')');
$r = req('GET', '/admin/sessions?range=today');
$total = preg_match('/(\d+) results?/', $r['body'], $mm) ? (int) $mm[1] : -1;
ok($total === (int) $sqlKpi['sessions'], 'session list total = SQL', (string) $total);
$r = req('GET', '/admin/sessions?range=today&bots=1');
$botsTotal = preg_match('/(\d+) results?/', $r['body'], $mm) ? (int) $mm[1] : -1;
ok($botsTotal === (int) db_value('SELECT COUNT(*) FROM an_sessions WHERE DATE(started_at) = CURDATE()'), 'including bots shows all sessions');

/* ========================================================================= */
section('10. Date filters, comparisons & pagination');
// 30 extra sessions today + one 10 days ago + one 40 days ago.
for ($i = 0; $i < 30; $i++) {
    track(pv(key_('pag'), key_('ses'), key_('pgv'), ['ref' => 'https://www.google.com/', 'utm' => []]));
}
$old = key_('old');
track(pv($old, $oldS = key_('ses'), key_('pgv')));
db_exec('UPDATE an_sessions SET started_at = NOW() - INTERVAL 10 DAY, last_activity_at = NOW() - INTERVAL 10 DAY WHERE session_key = ?', [$oldS]);
track(pv(key_('old'), $olderS = key_('ses'), key_('pgv')));
db_exec('UPDATE an_sessions SET started_at = NOW() - INTERVAL 40 DAY, last_activity_at = NOW() - INTERVAL 40 DAY WHERE session_key = ?', [$olderS]);

$count = static function (string $qs): int {
    $r = req('GET', '/admin/sessions?' . $qs);
    return preg_match('/(\d+) results?/', $r['body'], $m) ? (int) $m[1] : -1;
};
$today = (int) db_value('SELECT COUNT(*) FROM an_sessions WHERE is_bot = 0 AND DATE(started_at) = CURDATE()');
ok($count('range=today') === $today, "range=today → $today sessions");
ok($count('range=7d') === $today, '7-day range excludes the 10-day-old session');
ok($count('range=30d') === $today + 1, '30-day range includes it');
ok($count('range=90d') === $today + 2, '90-day range includes the 40-day-old session');
$from = date('Y-m-d', strtotime('-11 days'));
$to = date('Y-m-d', strtotime('-9 days'));
ok($count("range=custom&from=$from&to=$to") === 1, 'custom range isolates exactly that session');
ok($count("range=custom&from=$to&to=$from") === 1, 'reversed custom dates are swapped');
ok($count('range=custom&from=2026-02-31&to=nonsense') >= 0, 'invalid custom dates fall back safely');
ok($count('range=today&channel=organic') === 30, 'dimension filter: channel=organic → 30 (google referrals)');
$r = req('GET', '/admin/sessions?range=today&page=2');
ok($r['status'] === 200 && strpos($r['body'], 'page 2 of') !== false, 'page 2 of the session list renders');
preg_match_all('#href="/admin/sessions/(\d+)"#', req('GET', '/admin/sessions?range=today&page=1')['body'], $p1);
preg_match_all('#href="/admin/sessions/(\d+)"#', $r['body'], $p2);
ok($p1[1] && $p2[1] && !array_intersect($p1[1], $p2[1]), 'pages do not overlap');
$r = req('GET', '/admin/sessions?range=today&page=999');
ok($r['status'] === 200, 'out-of-range page is clamped');
$r = req('GET', '/admin?range=today');
ok(strpos($r['body'], 'class="delta') !== false, 'overview shows period-over-period deltas');
foreach (['week', 'month'] as $g) {
    ok(req('GET', "/admin?range=90d&g=$g")['status'] === 200, "traffic chart by $g renders");
}

/* ========================================================================= */
section('11. All dashboard pages render with real data');
$sid = (int) db_value('SELECT id FROM an_sessions WHERE session_key = ?', [$S1]);
$vid = (int) db_value('SELECT id FROM an_visitors WHERE visitor_key = ?', [$V]);
foreach (['/admin', '/admin/live', '/admin/live.json', '/admin/visitors', '/admin/sessions', '/admin/sources', '/admin/audience', '/admin/technology',
          '/admin/content', '/admin/engagement', '/admin/performance', '/admin/events', '/admin/account', "/admin/sessions/$sid", "/admin/visitors/$vid",
          '/admin/events?type=project_click', '/admin/visitors?sort=sessions', '/admin/technology?bots=1&range=today'] as $p) {
    $r = req('GET', $p . (strpos($p, '?') === false ? '?range=90d' : '&range=90d'));
    ok($r['status'] === 200 && stripos($r['body'], 'Fatal') === false && stripos($r['body'], 'Warning:') === false, "GET $p → 200", 'status ' . $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 200));
}
$detail = req('GET', "/admin/sessions/$sid")['body'];
ok(strpos($detail, 'Hishabiz') !== false && strpos($detail, 'projects') !== false, 'session timeline lists the tracked events');
$vpage = req('GET', "/admin/visitors/$vid")['body'];
ok(strpos($vpage, 'Visit 2') !== false && strpos($vpage, 'Visit 1') !== false, 'visitor page shows the multi-session history');
$live = json_decode(req('GET', '/admin/live.json')['body'], true);
ok(is_array($live) && isset($live['active'], $live['sessions']), 'live.json returns structured data');
$content = req('GET', '/admin/content?range=today')['body'];
ok(strpos($content, 'Hishabiz') !== false && strpos($content, '#projects') !== false, 'content page shows section + project engagement');

/* ========================================================================= */
section('12. XSS & injection hardening');
$evts = req('GET', '/admin/events?range=today')['body'];
ok(strpos($evts, '<script>alert(1)</script>') === false && strpos($evts, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'event names are HTML-escaped');
ok(strpos($evts, '<img src=x onerror') === false, 'event values are HTML-escaped');
$r = req('GET', "/admin/sessions?range=today&country=" . rawurlencode("' OR 1=1 -- "));
ok($r['status'] === 200 && strpos($r['body'], '0 results') !== false, 'SQL injection in a filter value matches nothing');
$r = req('GET', '/admin/sessions?range=today&q=' . rawurlencode("%' OR '1'='1"));
ok($r['status'] === 200, 'SQL injection in search is harmless');
$r = req('GET', '/admin/sessions/' . rawurlencode('1 OR 1=1'));
ok($r['status'] === 404, 'non-numeric id → 404');
$csv = req('GET', '/admin/export/events.csv?range=today');
ok(strpos($csv['headers'], 'text/csv') !== false && strpos($csv['body'], "'=HYPERLINK") !== false, 'CSV export neutralises formula injection');
$csv = req('GET', '/admin/export/sessions.csv?range=today');
ok(substr_count($csv['body'], "\n") === $today + 1, 'session CSV has one row per session (+ header)');

/* ========================================================================= */
section('13. Admin actions (label, delete cascade)');
$page = req('GET', "/admin/visitors/$vid")['body'];
$csrf = csrf_from($page);
req('POST', "/admin/visitors/$vid/label", ['_csrf' => $csrf, 'label' => 'Recruiter <b>X</b>']);
ok(db_value('SELECT label FROM an_visitors WHERE id = ?', [$vid]) === 'Recruiter <b>X</b>', 'label saved');
ok(strpos(req('GET', "/admin/visitors/$vid")['body'], 'Recruiter &lt;b&gt;X&lt;/b&gt;') !== false, 'label escaped on output');
$before = (int) db_value('SELECT COUNT(*) FROM an_events WHERE visitor_id = ?', [$vid]);
$r = req('POST', "/admin/visitors/$vid/delete", ['_csrf' => $csrf]);
ok($r['status'] === 303, 'visitor delete redirects');
ok((int) db_value('SELECT COUNT(*) FROM an_visitors WHERE id = ?', [$vid]) === 0
   && (int) db_value('SELECT COUNT(*) FROM an_sessions WHERE visitor_id = ?', [$vid]) === 0
   && (int) db_value('SELECT COUNT(*) FROM an_pageviews WHERE visitor_id = ?', [$vid]) === 0
   && (int) db_value('SELECT COUNT(*) FROM an_events WHERE visitor_id = ?', [$vid]) === 0 && $before > 0,
   'deleting a visitor cascades to sessions, pageviews and events');

/* ========================================================================= */
section('14. Consistency checks');
ok((int) db_value('SELECT COUNT(*) FROM an_sessions s WHERE s.pageview_count <> (SELECT COUNT(*) FROM an_pageviews p WHERE p.session_id = s.id)') === 0, 'every session pageview_count matches its pageview rows');
ok((int) db_value('SELECT COUNT(*) FROM an_sessions s WHERE s.event_count <> (SELECT COUNT(*) FROM an_events e WHERE e.session_id = s.id)') === 0, 'every session event_count matches its event rows');
ok((int) db_value('SELECT COUNT(*) FROM an_visitors v WHERE v.session_count <> (SELECT COUNT(*) FROM an_sessions s WHERE s.visitor_id = v.id)') === 0, 'every visitor session_count matches its sessions');
ok((int) db_value('SELECT COUNT(*) FROM (SELECT session_id, pv_key FROM an_pageviews GROUP BY session_id, pv_key HAVING COUNT(*) > 1) d') === 0, 'no duplicate pageviews');
ok((int) db_value('SELECT COUNT(*) FROM (SELECT pageview_id, seq FROM an_events GROUP BY pageview_id, seq HAVING COUNT(*) > 1) d') === 0, 'no duplicate events');

/* ========================================================================= */
section('15. Rate limiting');
$limit = config_int('TRACKING_RATE_LIMIT', 240);
$statuses = [];
// The limiter uses fixed one-minute windows; start the burst at a window's beginning
// so it cannot straddle a boundary (which legitimately resets the count).
if (time() % 60 > 30) {
    sleep(60 - time() % 60);
}
for ($i = 0; $i <= $limit + 5; $i++) {
    $statuses[] = req('POST', '/api/collect', '{}', ['Origin: ' . $ORIGIN, 'Content-Type: text/plain'], false)['status'];
}
ok(in_array(429, $statuses, true), "collector returns 429 after $limit requests/minute", implode(',', array_slice(array_count_values(array_map('strval', $statuses)), 0, 5, true)));
for ($i = 0; $i < 6; $i++) {
    $r = req('GET', '/admin/login', null, [], false);
    $c = csrf_from($r['body']);
}
// Use a fresh cookie jar for brute-force simulation.
$jarBackup = $JAR;
$JAR = tempnam(sys_get_temp_dir(), 'jar');
$c = csrf_from(req('GET', '/admin/login')['body']);
$last = '';
for ($i = 0; $i < 6; $i++) {
    $last = req('POST', '/admin/login', ['_csrf' => $c, 'username' => 'owner', 'password' => 'guess-' . $i . '-xxxxxxxx'])['body'];
}
ok(strpos($last, 'Too many failed attempts') !== false, 'login is throttled after 5 failures');
$r = req('POST', '/admin/login', ['_csrf' => $c, 'username' => 'owner', 'password' => 'correct horse battery']);
ok($r['status'] === 200 && strpos($r['body'], 'Too many failed attempts') !== false, 'even the right password is refused while throttled');
db_exec("DELETE FROM an_rate_limits WHERE scope IN ('login_ip', 'login_user', 'collect')");
$JAR = $jarBackup;

/* ========================================================================= */
section('16. Logout');
$csrf = csrf_from(req('GET', '/admin/account')['body']);
$r = req('POST', '/admin/logout', ['_csrf' => $csrf]);
ok($r['status'] === 303, 'logout redirects');
$r = req('GET', '/admin');
ok($r['status'] === 303 && strpos((string) $r['location'], '/admin/login') !== false, 'session is gone after logout');

/* ========================================================================= */
echo "\n" . ($failed === 0 ? "\033[32m" : "\033[31m") . "$passed passed, $failed failed\033[0m\n";
@unlink($JAR);
exit($failed === 0 ? 0 : 1);
