<?php
/**
 * Verifies in the database what tests/browser_test.mjs produced.
 *   php tests/browser_check.php <visitor_key>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || empty($argv[1])) {
    fwrite(STDERR, "usage: php tests/browser_check.php <visitor_key>\n");
    exit(2);
}
require dirname(__DIR__) . '/app/bootstrap.php';

$fail = 0;
function check(bool $c, string $name, $detail = ''): void
{
    global $fail;
    echo ($c ? "  \033[32m✔\033[0m " : "  \033[31m✘ ") . $name . ($c ? '' : "\033[0m  → " . (is_string($detail) ? $detail : json_encode($detail))) . "\n";
    $fail += $c ? 0 : 1;
}

$v = db_one('SELECT * FROM an_visitors WHERE visitor_key = ?', [$argv[1]]);
check($v !== null, 'visitor created from the real browser');
if ($v === null) {
    exit(1);
}
$sessions = db_all('SELECT * FROM an_sessions WHERE visitor_id = ?', [$v['id']]);
check(count($sessions) === 1, 'exactly one session (reload kept the session)', count($sessions));
$s = $sessions[0];
check((int) $s['pageview_count'] === 2, 'two pageviews (initial + reload)', $s['pageview_count']);
check($s['channel'] === 'email' && $s['utm_campaign'] === 'qa' && $s['ref_param'] === 'cv', 'UTM medium=email → channel email, campaign + ref tag stored', [$s['channel'], $s['utm_campaign'], $s['ref_param']]);
check((int) $s['engaged'] === 1, 'session engaged (clicks + 2 pages)');
check((int) $s['active_seconds'] >= 15, 'active time recorded', $s['active_seconds']);
check((int) $s['max_scroll'] >= 90, 'scroll depth reached the bottom', $s['max_scroll']);
check($s['ended_at'] !== null, 'leaving the page closed the session (beacon)');
check((int) $s['screen_w'] > 0 && $s['timezone'] !== null && $s['language'] !== null, 'browser environment captured', [$s['screen_w'], $s['timezone'], $s['language']]);
check($s['browser'] === 'Chrome', 'browser detected', $s['browser']);
check((int) $s['is_bot'] === 1, 'headless Chrome flagged as bot (navigator.webdriver / HeadlessChrome UA)', [$s['is_bot'], $s['bot_reason']]);

$types = array_column(db_all('SELECT type, COUNT(*) n FROM an_events WHERE session_id = ? GROUP BY type', [$s['id']]), 'n', 'type');
check(isset($types['section']), 'section dwell events', $types);
check(isset($types['project']), 'project dwell events', $types);
$pc = db_one("SELECT name, value FROM an_events WHERE session_id = ? AND type = 'project_click'", [$s['id']]);
check($pc !== null && $pc['name'] === 'Hishabiz' && strpos($pc['value'], 'outbound | https://hishabiz.com') === 0, 'project button click attributed to its project', $pc);
check((int) db_value("SELECT COUNT(*) FROM an_events WHERE session_id = ? AND type = 'click' AND name = 'email'", [$s['id']]) === 1, 'email link click');
check((int) db_value("SELECT COUNT(*) FROM an_events WHERE session_id = ? AND type = 'click' AND name = 'nav'", [$s['id']]) >= 1, 'sidebar navigation click');
check((int) db_value("SELECT COUNT(*) FROM an_events WHERE session_id = ? AND type = 'custom' AND name = 'qa_custom'", [$s['id']]) === 1, 'custom event via Analytics.event()');
check((int) db_value('SELECT COUNT(*) FROM (SELECT pageview_id, seq FROM an_events GROUP BY pageview_id, seq HAVING COUNT(*) > 1) d') === 0, 'no duplicate events');
$pv = db_one('SELECT * FROM an_pageviews WHERE session_id = ? ORDER BY id LIMIT 1', [$s['id']]);
check($pv['ttfb_ms'] !== null && $pv['fcp_ms'] !== null && $pv['load_ms'] !== null, 'Web Vitals / timings captured (TTFB, FCP, load)', [$pv['ttfb_ms'], $pv['fcp_ms'], $pv['lcp_ms'], $pv['cls'], $pv['load_ms']]);
check($pv['title'] !== null && $pv['path'] === '/', 'pageview path + title stored', [$pv['path'], $pv['title']]);
check((int) db_value('SELECT COUNT(*) FROM an_sessions WHERE started_at > NOW() - INTERVAL 1 MINUTE AND visitor_id = ?', [$v['id']]) <= 1, 'the ?notrack visit stored nothing new');

echo $fail === 0 ? "\033[32mbrowser checks passed\033[0m\n" : "\033[31m$fail browser check(s) failed\033[0m\n";
exit($fail === 0 ? 0 : 1);
