<?php
/**
 * Housekeeping shared by the dashboard and bin/ scripts.
 */

declare(strict_types=1);

require_once APP_DIR . '/lib/tracking.php';

/** Delete analytics older than $days. Returns the number of sessions removed. */
function analytics_prune(int $days): int
{
    $days = max(1, $days);
    $cutoff = date('Y-m-d H:i:s', strtotime('-' . $days . ' days'));
    $total = 0;
    do {
        // Batches keep lock times short; cascades remove pageviews and events.
        $ids = array_column(db_all('SELECT id FROM an_sessions WHERE started_at < ? ORDER BY id LIMIT 500', [$cutoff]), 'id');
        if ($ids) {
            $in = implode(',', array_map('intval', $ids));
            db_exec("DELETE FROM an_sessions WHERE id IN ($in)");
            $total += count($ids);
        }
    } while (count($ids) === 500);

    db_exec('DELETE FROM an_visitors WHERE last_seen < ? AND NOT EXISTS (SELECT 1 FROM an_sessions s WHERE s.visitor_id = an_visitors.id)', [$cutoff]);
    db_exec(
        'UPDATE an_visitors v SET session_count = (SELECT COUNT(*) FROM an_sessions WHERE visitor_id = v.id),
                pageview_count = (SELECT COALESCE(SUM(pageview_count), 0) FROM an_sessions WHERE visitor_id = v.id),
                total_active_seconds = (SELECT COALESCE(SUM(active_seconds), 0) FROM an_sessions WHERE visitor_id = v.id)
          WHERE v.first_seen < ?',
        [$cutoff]
    );
    db_exec('DELETE FROM an_ip_cache WHERE fetched_at < ?', [date('Y-m-d H:i:s', strtotime('-' . max(1, config_int('GEO_CACHE_DAYS', 30)) . ' days'))]);
    db_exec('DELETE FROM an_rate_limits WHERE window_start < ?', [time() - 86400]);
    app_log('info', 'Analytics pruned', ['days' => $days, 'sessions' => $total]);
    return $total;
}

/**
 * Retry geolocation for sessions whose lookup failed or never completed.
 * Only possible when full IPs are stored (TRACKING_IP_MODE=full).
 * @return array{tried:int,ok:int}
 */
function analytics_geo_retry(int $limit): array
{
    $rows = db_all(
        "SELECT id, visitor_id, ip FROM an_sessions
          WHERE ip IS NOT NULL AND (geo_status = 'failed' OR (geo_status = 'pending' AND started_at < ?))
          ORDER BY id DESC LIMIT " . max(1, min(200, $limit)),
        [date('Y-m-d H:i:s', time() - 600)]
    );
    $ok = 0;
    foreach ($rows as $r) {
        $ip = (string) $r['ip'];
        if (!is_public_ip($ip) || preg_match('/\.0$|::$/', $ip)) {
            db_exec("UPDATE an_sessions SET geo_status = 'skipped' WHERE id = ?", [$r['id']]);
            continue;
        }
        // Forget a cached failure so the provider is asked again.
        db_exec('DELETE FROM an_ip_cache WHERE ip_hash = ? AND ok = 0', [hash_hmac('sha256', 'geo|' . $ip, app_secret())]);
        db_exec("UPDATE an_sessions SET geo_status = 'pending' WHERE id = ?", [$r['id']]);
        tracking_apply_geo((int) $r['id'], (int) $r['visitor_id'], $ip);
        if (db_value('SELECT geo_status FROM an_sessions WHERE id = ?', [$r['id']]) === 'ok') {
            $ok++;
        }
        usleep(250000); // stay well under free-tier provider limits
    }
    return ['tried' => count($rows), 'ok' => $ok];
}
