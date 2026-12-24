<?php
/**
 * Tracking collector: POST /api/collect
 *
 * Body: JSON sent as text/plain (a "simple" CORS request, so no preflight and
 * sendBeacon works). Every message carries:
 *   a  action: "pv" | "ping" | "ev"
 *   v  visitor key  (random, localStorage)
 *   s  session key  (random, rotates after TRACKING_SESSION_TIMEOUT idle minutes)
 *   p  pageview key (random, one per page load)
 *
 *   pv   { url, path, title, hash, ref, utm{}, c{}, uad{}, consent }
 *   ping { dur, active, scroll, end, perf{ttfb,fcp,lcp,inp,cls,dom,load} }
 *   ev   { e: [ { q: seq, t: type, n: name, v: value, d: seconds }, ... ] }
 *
 * Every write is idempotent (unique pv_key per session, unique seq per
 * pageview, GREATEST() for counters), so retries never create duplicates.
 */

declare(strict_types=1);

const TRACK_KEY_RE = '/^[A-Za-z0-9]{12,64}$/';
const TRACK_MAX_BODY = 65536;
const TRACK_MAX_EVENTS_PER_REQUEST = 50;
const TRACK_MAX_EVENTS_PER_SESSION = 5000;
const TRACK_MAX_PAGEVIEWS_PER_SESSION = 500;
/** Event types that count as an interaction (session is "engaged", not a bounce). */
const TRACK_INTERACTION_TYPES = ['click', 'project_click', 'copy', 'custom', 'download', 'outbound'];

final class TrackError extends RuntimeException
{
    /** @var int */
    public $status;

    public function __construct(string $message, int $status = 400)
    {
        parent::__construct($message);
        $this->status = $status;
    }
}

function handle_collect(): void
{
    base_security_headers();
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');

    $origin = tracking_check_origin();
    if ($origin !== null) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Vary: Origin');
        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Max-Age: 86400');
    }

    if (request_method() === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    try {
        if (request_method() !== 'POST') {
            throw new TrackError('method not allowed', 405);
        }
        if (!config_bool('TRACKING_ENABLED', true)) {
            json_response(['ok' => true, 'skipped' => 'disabled'], 202);
        }
        if (!rate_limit_hit('collect', remote_ip(), max(10, config_int('TRACKING_RATE_LIMIT', 240)), 60)) {
            throw new TrackError('rate limited', 429);
        }

        $raw = (string) file_get_contents('php://input', false, null, 0, TRACK_MAX_BODY + 1);
        if ($raw === '' || strlen($raw) > TRACK_MAX_BODY) {
            throw new TrackError('empty or oversized body', 413);
        }
        $in = json_decode($raw, true);
        if (!is_array($in)) {
            throw new TrackError('invalid JSON');
        }

        // Respect Do Not Track / Global Privacy Control server-side as well.
        if (config_bool('TRACKING_RESPECT_DNT', true)
            && (($_SERVER['HTTP_DNT'] ?? '') === '1' || ($_SERVER['HTTP_SEC_GPC'] ?? '') === '1')) {
            json_response(['ok' => true, 'skipped' => 'dnt'], 202);
        }

        foreach (['v', 's', 'p'] as $k) {
            if (!is_string($in[$k] ?? null) || !preg_match(TRACK_KEY_RE, $in[$k])) {
                throw new TrackError('invalid key: ' . $k);
            }
        }

        $action = (string) ($in['a'] ?? '');
        if ($action === 'pv') {
            $result = track_pageview($in);
        } elseif ($action === 'ping') {
            $result = track_ping($in);
        } elseif ($action === 'ev') {
            $result = track_events($in);
        } else {
            throw new TrackError('unknown action');
        }

        $after = $result['after'] ?? null;
        unset($result['after']);
        tracking_send_and_continue(['ok' => true] + $result);
        if (is_callable($after)) {
            $after();
        }
        exit;
    } catch (TrackError $e) {
        // Client errors are logged (rate-limited ones only at debug level to avoid log floods).
        app_log($e->status === 429 ? 'debug' : 'warning', 'Tracking request rejected: ' . $e->getMessage(), [
            'status' => $e->status,
            'origin' => $_SERVER['HTTP_ORIGIN'] ?? null,
        ]);
        json_response(['ok' => false, 'error' => $e->getMessage()], $e->status);
    } catch (Throwable $e) {
        app_log('error', 'Tracking failure: ' . $e->getMessage(), ['file' => $e->getFile() . ':' . $e->getLine()]);
        json_response(['ok' => false, 'error' => config_bool('APP_DEBUG') ? $e->getMessage() : 'server error'], 500);
    }
}

/**
 * Validates Origin (or Referer) against APP_URL + TRACKING_ALLOWED_ORIGINS.
 * Returns the origin to echo in CORS headers, null for same-origin requests.
 */
function tracking_check_origin(): ?string
{
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin === '' || $origin === 'null') {
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        if ($ref !== '' && ($p = parse_url($ref)) && isset($p['scheme'], $p['host'])) {
            $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        }
    }
    if ($origin === '') {
        if (request_method() === 'OPTIONS') {
            return null;
        }
        json_response(['ok' => false, 'error' => 'origin required'], 403);
    }

    $allowed = tracking_allowed_origins();
    if (!in_array(strtolower(rtrim($origin, '/')), $allowed, true)) {
        app_log('warning', 'Tracking request from disallowed origin', ['origin' => $origin]);
        json_response(['ok' => false, 'error' => 'origin not allowed'], 403);
    }

    $self = strtolower(rtrim(app_url(''), '/'));
    return strtolower($origin) === $self ? null : $origin;
}

/** @return string[] lower-cased origins */
function tracking_allowed_origins(): array
{
    $list = [strtolower(rtrim(app_url(''), '/'))];
    foreach (config_list('TRACKING_ALLOWED_ORIGINS') as $o) {
        $list[] = strtolower(rtrim($o, '/'));
    }
    // The host actually serving this request (covers www/non-www and local dev).
    if (!empty($_SERVER['HTTP_HOST'])) {
        $scheme = is_https() ? 'https' : 'http';
        $list[] = strtolower($scheme . '://' . $_SERVER['HTTP_HOST']);
    }
    return array_values(array_unique($list));
}

/** Send the response now; continue slow work (geo lookup) after the client is released. */
function tracking_send_and_continue(array $payload): void
{
    $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Length: ' . strlen((string) $body));
    header('Connection: close');
    echo $body;
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    } elseif (function_exists('litespeed_finish_request')) {
        litespeed_finish_request();
    } else {
        @ob_end_flush();
        @flush();
    }
    ignore_user_abort(true);
}

/* ========================================================================= */
/* Pageview (also creates the visitor and session on first contact)         */
/* ========================================================================= */

function track_pageview(array $in): array
{
    $consentMode = strtolower((string) config('TRACKING_CONSENT', 'off'));
    $consent = (string) ($in['consent'] ?? '');
    if ($consentMode === 'opt-in' && $consent !== 'granted') {
        throw new TrackError('consent required', 403);
    }

    $pdo = db();
    $now = now();
    $uaString = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $ua = parse_ua($uaString);
    $c = is_array($in['c'] ?? null) ? $in['c'] : [];
    $uad = is_array($in['uad'] ?? null) ? $in['uad'] : [];
    $utm = is_array($in['utm'] ?? null) ? $in['utm'] : [];

    apply_client_hints($ua, $uad);
    if (!empty($c['webdriver'])) {
        $ua['is_bot'] = 1;
        $ua['bot_reason'] = 'navigator.webdriver';
    }
    if ($ua['is_bot'] && !config_bool('TRACKING_STORE_BOTS', true)) {
        return ['skipped' => 'bot'];
    }

    $pageUrl = clip($in['url'] ?? null, 1000);
    $path = tracking_path($in['path'] ?? null, $pageUrl);

    $session = tracking_find_session((string) $in['s'], (string) $in['v']);
    $newSession = false;
    if ($session === null) {
        $session = tracking_create_session($in, $ua, $uaString, $c, $utm, $path, $consentMode, $now);
        $newSession = (bool) $session['__created'];
    }
    if ((int) $session['pageview_count'] >= TRACK_MAX_PAGEVIEWS_PER_SESSION) {
        throw new TrackError('pageview limit reached for session', 429);
    }

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO an_pageviews
            (session_id, visitor_id, pv_key, path, url, title, hash, started_at, last_activity_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $session['id'], $session['visitor_id'], (string) $in['p'], $path, $pageUrl,
        clip($in['title'] ?? null, 255), clip($in['hash'] ?? null, 191), $now, $now,
    ]);

    if ($stmt->rowCount() === 1) {
        db_exec(
            'UPDATE an_sessions SET pageview_count = pageview_count + 1, last_activity_at = ?, exit_path = ?,
                    engaged = IF(pageview_count >= 2, 1, engaged)
             WHERE id = ?',
            [$now, $path, $session['id']]
        );
        db_exec('UPDATE an_visitors SET pageview_count = pageview_count + 1, last_seen = ? WHERE id = ?', [$now, $session['visitor_id']]);
    }

    $result = ['new_session' => $newSession];
    if ($newSession) {
        $ip = client_ip();
        $sessionId = (int) $session['id'];
        $visitorId = (int) $session['visitor_id'];
        $result['after'] = static function () use ($ip, $sessionId, $visitorId): void {
            tracking_apply_geo($sessionId, $visitorId, $ip);
        };
    }
    return $result;
}

/** UA Client Hints (Chromium) are more precise than the frozen UA string. */
function apply_client_hints(array &$ua, array $uad): void
{
    if (!empty($uad['model']) && is_string($uad['model'])) {
        $ua['device_model'] = clip($uad['model'], 100);
    }
    if (!empty($uad['platformVersion']) && !empty($uad['platform'])) {
        $platform = (string) $uad['platform'];
        $pv = (string) $uad['platformVersion'];
        if ($platform === 'Windows') {
            $ua['os_version'] = ((int) $pv >= 13) ? '11' : '10';
        } elseif (in_array($platform, ['Android', 'macOS', 'Chrome OS', 'ChromeOS'], true)) {
            $ua['os_version'] = clip($pv, 32);
        }
    }
    if (!empty($uad['mobile']) && $ua['device_type'] === 'desktop') {
        $ua['device_type'] = 'mobile';
    }
}

/** Path only (no query, no fragment), always starting with "/". */
function tracking_path($path, ?string $url): string
{
    $p = is_string($path) ? $path : (string) parse_url((string) $url, PHP_URL_PATH);
    $p = '/' . ltrim((string) parse_url($p, PHP_URL_PATH), '/');
    return (string) clip($p, 500);
}

/** @return array<string,mixed>|null */
function tracking_find_session(string $sessionKey, string $visitorKey): ?array
{
    $row = db_one(
        'SELECT s.id, s.visitor_id, s.pageview_count, s.event_count, v.visitor_key
           FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id
          WHERE s.session_key = ?',
        [$sessionKey]
    );
    if ($row === null) {
        return null;
    }
    if (!hash_equals((string) $row['visitor_key'], $visitorKey)) {
        throw new TrackError('session does not belong to visitor', 403);
    }
    return $row;
}

function tracking_create_session(array $in, array $ua, string $uaString, array $c, array $utm, string $path, string $consentMode, string $now): array
{
    $pdo = db();
    $visitorKey = (string) $in['v'];
    $sessionKey = (string) $in['s'];

    $referrer = clip($in['ref'] ?? null, 1000);
    $refHost = null;
    if ($referrer !== null) {
        $refHost = clip(parse_url($referrer, PHP_URL_HOST), 191);
        $refHost = $refHost !== null ? strtolower((string) preg_replace('/^www\./i', '', $refHost)) : null;
    }
    $ownHost = (string) parse_url(app_url(''), PHP_URL_HOST);
    $utmClean = [
        'source'   => clip($utm['source'] ?? null, 191),
        'medium'   => clip($utm['medium'] ?? null, 191),
        'campaign' => clip($utm['campaign'] ?? null, 191),
        'term'     => clip($utm['term'] ?? null, 191),
        'content'  => clip($utm['content'] ?? null, 191),
        'ref'      => clip($utm['ref'] ?? null, 191),
    ];
    $src = classify_source($refHost, $utmClean, $ua['in_app'], $ownHost);
    if ($refHost !== null && $src['channel'] === 'direct') {
        $referrer = null; // internal referrer
        $refHost = null;
    }

    $pdo->beginTransaction();
    try {
        // Visitor upsert. session_count is bumped only when the session row is new (below).
        $pdo->prepare(
            'INSERT INTO an_visitors (visitor_key, first_seen, last_seen, first_channel, first_source, first_referrer, is_bot)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)'
        )->execute([$visitorKey, $now, $now, $src['channel'], clip($src['source'], 191), $referrer, $ua['is_bot']]);

        $visitor = db_one('SELECT id, session_count FROM an_visitors WHERE visitor_key = ? FOR UPDATE', [$visitorKey]);
        if ($visitor === null) {
            throw new RuntimeException('visitor upsert failed');
        }
        $visitorId = (int) $visitor['id'];
        $visitNumber = (int) $visitor['session_count'] + 1;

        $row = [
            'session_key'      => $sessionKey,
            'visitor_id'       => $visitorId,
            'visit_number'     => $visitNumber,
            'is_returning'     => $visitNumber > 1 ? 1 : 0,
            'started_at'       => $now,
            'last_activity_at' => $now,
            'landing_path'     => $path,
            'exit_path'        => $path,
            'referrer'         => $referrer,
            'referrer_host'    => $refHost,
            'channel'          => $src['channel'],
            'source'           => clip($src['source'], 191),
            'utm_source'       => $utmClean['source'],
            'utm_medium'       => $utmClean['medium'],
            'utm_campaign'     => $utmClean['campaign'],
            'utm_term'         => $utmClean['term'],
            'utm_content'      => $utmClean['content'],
            'ref_param'        => $utmClean['ref'],
            'ip'               => ip_for_storage(client_ip()),
            'geo_status'       => strtolower((string) config('GEO_PROVIDER', 'ip-api')) === 'none' ? 'skipped' : 'pending',
            'user_agent'       => clip($uaString, 1000),
            'browser'          => $ua['browser'],
            'browser_version'  => $ua['browser_version'],
            'os'               => $ua['os'],
            'os_version'       => $ua['os_version'],
            'device_type'      => $ua['device_type'],
            'device_model'     => $ua['device_model'],
            'in_app'           => $ua['in_app'],
            'is_bot'           => $ua['is_bot'],
            'bot_reason'       => clip($ua['bot_reason'], 100),
            'language'         => clip($c['language'] ?? null, 35),
            'languages'        => clip($c['languages'] ?? null, 255),
            'accept_language'  => clip($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? null, 255),
            'timezone'         => clip($c['timezone'] ?? null, 64),
            'tz_offset'        => num($c['tz_offset'] ?? null, -840, 840),
            'screen_w'         => num($c['screen_w'] ?? null, 0, 65535),
            'screen_h'         => num($c['screen_h'] ?? null, 0, 65535),
            'viewport_w'       => num($c['viewport_w'] ?? null, 0, 65535),
            'viewport_h'       => num($c['viewport_h'] ?? null, 0, 65535),
            'dpr'              => num($c['dpr'] ?? null, 0, 99, true),
            'color_depth'      => num($c['color_depth'] ?? null, 0, 255),
            'touch_points'     => num($c['touch_points'] ?? null, 0, 255),
            'cpu_cores'        => num($c['cpu_cores'] ?? null, 0, 65535),
            'device_memory'    => num($c['device_memory'] ?? null, 0, 999, true),
            'connection_type'  => clip($c['connection_type'] ?? null, 16),
            'downlink'         => num($c['downlink'] ?? null, 0, 99999, true),
            'rtt'              => num($c['rtt'] ?? null, 0, 1000000),
            'save_data'        => flag($c['save_data'] ?? null),
            'dark_mode'        => flag($c['dark_mode'] ?? null),
            'reduced_motion'   => flag($c['reduced_motion'] ?? null),
            'do_not_track'     => flag($c['do_not_track'] ?? null),
            'consent'          => $consentMode === 'off' ? 'not-required' : (clip($in['consent'] ?? null, 16) ?? 'implied'),
        ];

        $cols = array_keys($row);
        $stmt = $pdo->prepare(
            'INSERT IGNORE INTO an_sessions (' . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($cols)), ',') . ')'
        );
        $stmt->execute(array_values($row));
        $created = $stmt->rowCount() === 1;

        if ($created) {
            $pdo->prepare(
                'UPDATE an_visitors SET session_count = session_count + 1, last_seen = ?,
                        last_device_type = ?, last_browser = ?, last_os = ?, is_bot = GREATEST(is_bot, ?)
                 WHERE id = ?'
            )->execute([$now, $ua['device_type'], $ua['browser'], $ua['os'], $ua['is_bot'], $visitorId]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    // Re-read (also covers a concurrent request that created the same session first).
    $session = tracking_find_session($sessionKey, $visitorKey);
    if ($session === null) {
        throw new RuntimeException('session create failed');
    }
    $session['__created'] = $created;
    return $session;
}

function tracking_apply_geo(int $sessionId, int $visitorId, string $ip): void
{
    try {
        $geo = geo_lookup($ip);
    } catch (Throwable $e) {
        app_log('error', 'Geo lookup crashed: ' . $e->getMessage());
        $geo = null;
    }
    if ($geo === null) {
        $status = (strtolower((string) config('GEO_PROVIDER', 'ip-api')) === 'none' || !is_public_ip($ip)) ? 'skipped' : 'failed';
        db_exec("UPDATE an_sessions SET geo_status = ? WHERE id = ? AND geo_status = 'pending'", [$status, $sessionId]);
        return;
    }
    db_exec(
        "UPDATE an_sessions SET
            hostname = ?, country_code = ?, country = ?, region = ?, city = ?, zip = ?, lat = ?, lon = ?,
            geo_timezone = ?, isp = ?, org = ?, asn = ?, is_mobile_network = ?, is_proxy = ?, is_hosting = ?,
            geo_status = 'ok'
         WHERE id = ?",
        [
            $geo['hostname'], $geo['country_code'], $geo['country'], $geo['region'], $geo['city'], $geo['zip'],
            $geo['lat'], $geo['lon'], $geo['timezone'], $geo['isp'], $geo['org'], $geo['asn'],
            $geo['is_mobile'], $geo['is_proxy'], $geo['is_hosting'], $sessionId,
        ]
    );
    db_exec(
        'UPDATE an_visitors SET last_country_code = ?, last_country = ?, last_city = ? WHERE id = ?',
        [$geo['country_code'], $geo['country'], $geo['city'], $visitorId]
    );
}

/* ========================================================================= */
/* Ping: time on page, scroll depth, Web Vitals, page exit                   */
/* ========================================================================= */

function track_ping(array $in): array
{
    $session = tracking_find_session((string) $in['s'], (string) $in['v']);
    if ($session === null) {
        throw new TrackError('unknown session', 404);
    }
    $pv = db_one('SELECT id, path FROM an_pageviews WHERE session_id = ? AND pv_key = ?', [$session['id'], (string) $in['p']]);
    if ($pv === null) {
        throw new TrackError('unknown pageview', 404);
    }

    $now = now();
    $perf = is_array($in['perf'] ?? null) ? $in['perf'] : [];
    $active = (int) num($in['active'] ?? 0, 0, 86400);
    $dur = (int) num($in['dur'] ?? 0, 0, 86400);
    $scroll = (int) num($in['scroll'] ?? 0, 0, 100);

    db_exec(
        'UPDATE an_pageviews SET
            last_activity_at = ?,
            duration_seconds = GREATEST(duration_seconds, ?),
            active_seconds   = GREATEST(active_seconds, ?),
            max_scroll       = GREATEST(max_scroll, ?),
            ttfb_ms = COALESCE(?, ttfb_ms), fcp_ms = COALESCE(?, fcp_ms), lcp_ms = COALESCE(?, lcp_ms),
            inp_ms  = COALESCE(?, inp_ms),  cls    = COALESCE(?, cls),    dom_ms = COALESCE(?, dom_ms),
            load_ms = COALESCE(?, load_ms)
         WHERE id = ?',
        [
            $now, $dur, $active, $scroll,
            num($perf['ttfb'] ?? null, 0, 600000), num($perf['fcp'] ?? null, 0, 600000),
            num($perf['lcp'] ?? null, 0, 600000), num($perf['inp'] ?? null, 0, 600000),
            num($perf['cls'] ?? null, 0, 100, true), num($perf['dom'] ?? null, 0, 600000),
            num($perf['load'] ?? null, 0, 600000), $pv['id'],
        ]
    );

    $end = !empty($in['end']);
    db_exec(
        'UPDATE an_sessions s
            JOIN (SELECT session_id, SUM(active_seconds) act, MAX(max_scroll) scr
                    FROM an_pageviews WHERE session_id = ? GROUP BY session_id) p ON p.session_id = s.id
            SET s.last_activity_at = ?,
                s.active_seconds   = p.act,
                s.max_scroll       = GREATEST(s.max_scroll, p.scr),
                s.duration_seconds = GREATEST(s.duration_seconds, TIMESTAMPDIFF(SECOND, s.started_at, ?)),
                s.exit_path        = ?,
                s.engaged          = IF(p.act >= 10, 1, s.engaged),
                s.ended_at         = IF(?, ?, NULL)
          WHERE s.id = ?',
        [$session['id'], $now, $now, $pv['path'], $end ? 1 : 0, $now, $session['id']]
    );
    db_exec(
        'UPDATE an_visitors SET last_seen = ?,
                total_active_seconds = (SELECT COALESCE(SUM(active_seconds), 0) FROM an_sessions WHERE visitor_id = ?)
         WHERE id = ?',
        [$now, $session['visitor_id'], $session['visitor_id']]
    );
    return [];
}

/* ========================================================================= */
/* Events                                                                    */
/* ========================================================================= */

function track_events(array $in): array
{
    $session = tracking_find_session((string) $in['s'], (string) $in['v']);
    if ($session === null) {
        throw new TrackError('unknown session', 404);
    }
    $pv = db_one('SELECT id FROM an_pageviews WHERE session_id = ? AND pv_key = ?', [$session['id'], (string) $in['p']]);
    if ($pv === null) {
        throw new TrackError('unknown pageview', 404);
    }
    if ((int) $session['event_count'] >= TRACK_MAX_EVENTS_PER_SESSION) {
        throw new TrackError('event limit reached for session', 429);
    }

    $events = is_array($in['e'] ?? null) ? array_slice($in['e'], 0, TRACK_MAX_EVENTS_PER_REQUEST) : [];
    $now = now();
    $insert = db()->prepare(
        'INSERT IGNORE INTO an_events (session_id, pageview_id, visitor_id, seq, type, name, value, duration_seconds, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $inserted = 0;
    $rejected = 0;
    $interaction = false;
    foreach ($events as $e) {
        $type = is_array($e) ? (string) ($e['t'] ?? '') : '';
        $seq = is_array($e) ? num($e['q'] ?? null, 0, 4294967295) : null;
        if ($seq === null || !preg_match('/^[a-z_]{1,32}$/', $type)) {
            $rejected++;
            continue;
        }
        $insert->execute([
            $session['id'], $pv['id'], $session['visitor_id'], $seq, $type,
            clip($e['n'] ?? null, 191), clip($e['v'] ?? null, 1000),
            num($e['d'] ?? null, 0, 86400), $now,
        ]);
        if ($insert->rowCount() === 1) {
            $inserted++;
            if (in_array($type, TRACK_INTERACTION_TYPES, true)) {
                $interaction = true;
            }
        }
    }

    if ($rejected > 0) {
        app_log('warning', 'Dropped malformed tracking events', ['count' => $rejected]);
    }
    if ($inserted > 0) {
        db_exec(
            'UPDATE an_sessions SET event_count = event_count + ?, last_activity_at = ?, engaged = IF(?, 1, engaged) WHERE id = ?',
            [$inserted, $now, $interaction ? 1 : 0, $session['id']]
        );
    }
    return ['stored' => $inserted, 'rejected' => $rejected];
}
