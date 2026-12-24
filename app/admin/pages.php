<?php
/**
 * Dashboard page handlers. Each gathers data via stats.php and renders a view.
 */

declare(strict_types=1);

require_once APP_DIR . '/lib/maintenance.php';

function query_page(): int
{
    return max(1, (int) ($_GET['page'] ?? 1));
}

function page_overview(Filter $f): void
{
    $prev = $f->previous();
    $kpi = stats_kpis($f);
    $kpiPrev = stats_kpis($prev);
    $g = stats_granularity($f, $_GET['g'] ?? null);
    admin_render('overview', [
        'kpi'       => $kpi,
        'kpiPrev'   => $kpiPrev,
        'prev'      => $prev,
        'g'         => $g,
        'series'    => stats_timeseries($f, $g),
        'channels'  => stats_breakdown($f, 'channel', 8),
        'sources'   => stats_breakdown($f, 'source', 8),
        'countries' => stats_breakdown($f, 'country', 8),
        'devices'   => stats_breakdown($f, 'device', 5),
        'browsers'  => stats_breakdown($f, 'browser', 6),
        'sections'  => stats_dwell($f, 'section', 10),
        'projects'  => stats_projects($f),
        'live'      => stats_live(5),
    ], 'Overview', 'overview');
}

function page_live(Filter $f): void
{
    admin_render('live', ['live' => stats_live(5)], 'Live', 'live');
}

function page_live_json(Filter $f): void
{
    $live = stats_live(5);
    $sessions = array_map(static function ($s) {
        return [
            'id' => (int) $s['id'], 'visitor_id' => (int) $s['visitor_id'], 'label' => $s['label'],
            'started' => $s['started_at'], 'last' => $s['last_activity_at'], 'path' => $s['exit_path'],
            'source' => $s['source'] ?: $s['channel'], 'place' => trim(($s['city'] ?? '') . ', ' . ($s['country'] ?? ''), ', '),
            'device' => $s['device_type'] . ' · ' . ($s['browser'] ?? '?') . ' · ' . ($s['os'] ?? '?'),
            'active' => fmt_dur($s['active_seconds']), 'pages' => (int) $s['pageview_count'], 'returning' => (int) $s['is_returning'],
        ];
    }, $live['sessions']);
    $events = array_map(static function ($e) {
        return [
            'session_id' => (int) $e['session_id'], 'time' => substr((string) $e['created_at'], 11),
            'type' => $e['type'], 'name' => $e['name'], 'value' => $e['value'],
            'seconds' => $e['duration_seconds'], 'place' => trim(($e['city'] ?? '') . ' ' . ($e['country_code'] ?? '')),
        ];
    }, $live['events']);
    json_response([
        'at' => $live['at'], 'active' => count($sessions), 'sessions' => $sessions, 'events' => $events,
        'today' => ['sessions' => (int) $live['today']['sessions'], 'visitors' => (int) $live['today']['visitors']],
        'base' => admin_url(),
    ]);
}

function page_sessions(Filter $f): void
{
    $search = clip($_GET['q'] ?? null, 100);
    admin_render('sessions', ['list' => stats_sessions_page($f, query_page(), $search), 'search' => $search], 'Sessions', 'sessions');
}

function page_session(Filter $f, ?string $id): void
{
    $s = stats_session((int) $id);
    if ($s === null) {
        http_response_code(404);
        admin_render('notfound', [], 'Not found');
        return;
    }
    admin_render('session', ['s' => $s], 'Session #' . (int) $id, 'sessions');
}

function action_session_delete(Filter $f, ?string $id): void
{
    $s = db_one('SELECT id, visitor_id FROM an_sessions WHERE id = ?', [(int) $id]);
    if ($s !== null) {
        db_exec('DELETE FROM an_sessions WHERE id = ?', [(int) $id]);
        visitor_recount((int) $s['visitor_id']);
        app_log('info', 'Session deleted by admin', ['session_id' => (int) $id]);
        flash('success', 'Session #' . (int) $id . ' deleted.');
        redirect(admin_url('visitors/' . (int) $s['visitor_id']));
    }
    redirect(admin_url('sessions'));
}

/** Recompute a visitor's cached counters from their remaining sessions. */
function visitor_recount(int $visitorId): void
{
    db_exec(
        'UPDATE an_visitors v SET
            session_count = (SELECT COUNT(*) FROM an_sessions WHERE visitor_id = v.id),
            pageview_count = (SELECT COALESCE(SUM(pageview_count), 0) FROM an_sessions WHERE visitor_id = v.id),
            total_active_seconds = (SELECT COALESCE(SUM(active_seconds), 0) FROM an_sessions WHERE visitor_id = v.id)
         WHERE v.id = ?',
        [$visitorId]
    );
}

function page_visitors(Filter $f): void
{
    $search = clip($_GET['q'] ?? null, 100);
    $sort = (string) ($_GET['sort'] ?? 'last');
    admin_render('visitors', [
        'list' => stats_visitors_page($f, query_page(), $search, $sort),
        'search' => $search,
        'sort' => $sort,
        'frequency' => stats_frequency($f),
    ], 'Visitors', 'visitors');
}

function page_visitor(Filter $f, ?string $id): void
{
    $v = stats_visitor((int) $id);
    if ($v === null) {
        http_response_code(404);
        admin_render('notfound', [], 'Not found');
        return;
    }
    admin_render('visitor', ['v' => $v], 'Visitor #' . (int) $id, 'visitors');
}

function action_visitor_label(Filter $f, ?string $id): void
{
    db_exec('UPDATE an_visitors SET label = ? WHERE id = ?', [clip($_POST['label'] ?? null, 191), (int) $id]);
    flash('success', 'Label saved.');
    redirect(admin_url('visitors/' . (int) $id));
}

function action_visitor_delete(Filter $f, ?string $id): void
{
    $n = db_exec('DELETE FROM an_visitors WHERE id = ?', [(int) $id]);
    app_log('info', 'Visitor erased by admin', ['visitor_id' => (int) $id, 'deleted' => $n]);
    flash('success', $n ? 'Visitor #' . (int) $id . ' and all of their data were deleted.' : 'Visitor not found.');
    redirect(admin_url('visitors'));
}

function page_sources(Filter $f): void
{
    admin_render('sources', [
        'channels'  => stats_breakdown($f, 'channel', 10),
        'sources'   => stats_breakdown($f, 'source', 25),
        'referrers' => stats_breakdown($f, 'referrer', 25, true),
        'campaigns' => stats_breakdown($f, 'campaign', 25, true),
        'mediums'   => stats_breakdown($f, 'utm_medium', 15, true),
        'refs'      => stats_breakdown($f, 'ref_param', 15, true),
        'landing'   => stats_breakdown($f, 'landing', 15),
        'inapp'     => stats_breakdown($f, 'in_app', 10, true),
    ], 'Traffic sources', 'sources');
}

function page_audience(Filter $f): void
{
    admin_render('audience', [
        'countries' => stats_breakdown($f, 'country', 30),
        'regions'   => stats_breakdown($f, 'region', 20, true),
        'cities'    => stats_breakdown($f, 'city', 30, true),
        'isps'      => stats_breakdown($f, 'isp', 20, true),
        'languages' => stats_breakdown($f, 'language', 15, true),
        'timezones' => stats_breakdown($f, 'timezone', 15, true),
        'types'     => stats_breakdown($f, 'visitor_type', 2),
        'frequency' => stats_frequency($f),
    ], 'Audience & locations', 'audience');
}

function page_technology(Filter $f): void
{
    admin_render('technology', [
        'devices'   => stats_breakdown($f, 'device', 5),
        'browsers'  => stats_breakdown($f, 'browser', 15),
        'browserv'  => stats_breakdown($f, 'browser_ver', 15),
        'os'        => stats_breakdown($f, 'os', 15),
        'models'    => stats_breakdown($f, 'device_model', 15, true),
        'screens'   => stats_breakdown($f, 'screen', 15, true),
        'viewports' => stats_breakdown($f, 'viewport', 15, true),
        'conns'     => stats_breakdown($f, 'connection', 6, true),
        'schemes'   => stats_breakdown($f, 'color_scheme', 3, true),
        'bots'      => $f->bots ? stats_breakdown($f, 'bot_reason', 15, true) : [],
    ], 'Technology', 'technology');
}

function page_content(Filter $f): void
{
    [$w, $p] = $f->where();
    $sessions = (int) db_value("SELECT COUNT(*) FROM an_sessions s WHERE $w", $p);
    admin_render('content', [
        'sessions'  => $sessions,
        'pages'     => stats_pages($f),
        'sectionsD' => stats_dwell($f, 'section', 30),
        'projects'  => stats_projects($f),
        'clicks'    => stats_clicks($f, null, 30),
        'custom'    => stats_event_names($f, 'custom'),
        'copies'    => stats_clicks_copy($f),
        'errors'    => stats_event_names($f, 'error', 15),
        'exits'     => stats_breakdown($f, 'exit', 10),
    ], 'Content & engagement', 'content');
}

function stats_clicks_copy(Filter $f): array
{
    [$w, $p] = $f->where();
    return db_all(
        "SELECT e.value, COUNT(*) total FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE $w AND e.type = 'copy' GROUP BY e.value ORDER BY total DESC LIMIT 15",
        $p
    );
}

function page_engagement(Filter $f): void
{
    admin_render('engagement', [
        'kpi'       => stats_kpis($f),
        'activeTime' => stats_buckets($f, 's.active_seconds', [10, 30, 60, 180, 600], 's'),
        'scroll'    => stats_buckets($f, 's.max_scroll', [25, 50, 75, 90], '%'),
        'pages'     => stats_buckets($f, 's.pageview_count', [2, 3, 5], ''),
        'heatmap'   => stats_heatmap($f),
        'byChannel' => stats_breakdown($f, 'channel', 10),
        'byDevice'  => stats_breakdown($f, 'device', 5),
        'frequency' => stats_frequency($f),
    ], 'Engagement', 'engagement');
}

function page_performance(Filter $f): void
{
    admin_render('performance', [
        'all'     => stats_performance($f),
        'mobile'  => stats_performance($f, 'mobile'),
        'desktop' => stats_performance($f, 'desktop'),
    ], 'Performance', 'performance');
}

function page_events(Filter $f): void
{
    $type = clip($_GET['type'] ?? null, 32);
    $name = clip($_GET['name'] ?? null, 191);
    admin_render('events', [
        'types' => stats_event_types($f),
        'list'  => stats_events_page($f, query_page(), $type, $name),
        'type'  => $type,
        'name'  => $name,
    ], 'Event explorer', 'events');
}

function page_export(Filter $f, ?string $what): void
{
    [$w, $p] = $f->where();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $what . '-' . $f->from . '_' . $f->to . '.csv"');
    $out = fopen('php://output', 'w');
    if ($what === 'sessions') {
        $stmt = db()->prepare(
            "SELECT s.id, v.visitor_key, v.label, s.visit_number, s.started_at, s.ended_at, s.duration_seconds, s.active_seconds,
                    s.pageview_count, s.event_count, s.engaged, s.max_scroll, s.landing_path, s.exit_path, s.channel, s.source,
                    s.referrer, s.utm_source, s.utm_medium, s.utm_campaign, s.utm_term, s.utm_content, s.ref_param, s.ip,
                    s.country, s.region, s.city, s.isp, s.device_type, s.device_model, s.browser, s.browser_version, s.os,
                    s.os_version, s.screen_w, s.screen_h, s.language, s.timezone, s.is_bot
               FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id WHERE $w ORDER BY s.started_at"
        );
    } else {
        $stmt = db()->prepare(
            "SELECT e.id, e.session_id, e.visitor_id, e.created_at, pv.path, e.type, e.name, e.value, e.duration_seconds
               FROM an_events e JOIN an_sessions s ON s.id = e.session_id JOIN an_pageviews pv ON pv.id = e.pageview_id
              WHERE $w ORDER BY e.id"
        );
    }
    $stmt->execute($p);
    $first = true;
    while ($row = $stmt->fetch()) {
        if ($first) {
            fputcsv($out, array_keys($row), ',', '"', '\\');
            $first = false;
        }
        // Neutralise spreadsheet formula injection.
        $row = array_map(static function ($v) {
            return (is_string($v) && $v !== '' && strpos('=+-@', $v[0]) !== false) ? "'" . $v : $v;
        }, $row);
        fputcsv($out, $row, ',', '"', '\\');
    }
    fclose($out);
    app_log('info', 'CSV export', ['what' => $what, 'from' => $f->from, 'to' => $f->to]);
}

function page_account(Filter $f): void
{
    $user = admin_user();
    $error = null;
    if (request_method() === 'POST') {
        $current = (string) ($_POST['current'] ?? '');
        $hash = (string) db_value('SELECT password_hash FROM an_admins WHERE id = ?', [$user['id']]);
        if (!password_verify($current, $hash)) {
            $error = 'Current password is incorrect.';
        } else {
            $error = admin_password_problem((string) ($_POST['password'] ?? ''), (string) ($_POST['password_confirm'] ?? ''), (string) $user['username']);
        }
        if ($error === null) {
            db_exec('UPDATE an_admins SET password_hash = ?, password_changed_at = ? WHERE id = ?', [
                password_hash((string) $_POST['password'], PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 1), $user['id'],
            ]);
            app_log('info', 'Admin password changed', ['username' => $user['username']]);
            admin_logout();
            flash('success', 'Password changed. Sign in with the new password.');
            redirect(admin_url('login'));
        }
    }
    $counts = db_one(
        "SELECT (SELECT COUNT(*) FROM an_visitors) visitors, (SELECT COUNT(*) FROM an_sessions) sessions,
                (SELECT COUNT(*) FROM an_pageviews) pageviews, (SELECT COUNT(*) FROM an_events) events,
                (SELECT MIN(started_at) FROM an_sessions) first_at,
                (SELECT COUNT(*) FROM an_sessions WHERE geo_status = 'failed') geo_failed,
                (SELECT COUNT(*) FROM an_sessions WHERE geo_status = 'pending' AND started_at < NOW() - INTERVAL 10 MINUTE) geo_pending"
    );
    admin_render('account', [
        'error' => $error,
        'counts' => $counts,
        'pending' => migrate_pending(),
        'retention' => config_int('DATA_RETENTION_DAYS', 730),
    ], 'Settings', 'account');
}

function action_maintenance(Filter $f, ?string $what): void
{
    if ($what === 'prune') {
        $n = analytics_prune(config_int('DATA_RETENTION_DAYS', 730));
        flash('success', 'Removed ' . fmt_int($n) . ' sessions older than the retention period, plus expired cache rows.');
    } else {
        $n = analytics_geo_retry(20);
        flash('success', 'Retried geolocation for ' . fmt_int($n['tried']) . ' sessions (' . fmt_int($n['ok']) . ' resolved).');
    }
    redirect(admin_url('account'));
}
