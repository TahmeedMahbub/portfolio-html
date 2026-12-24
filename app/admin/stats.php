<?php
/**
 * Dashboard analytics queries. Every query runs against real rows in
 * an_sessions / an_pageviews / an_events, scoped by a Filter.
 *
 * Definitions (documented in docs/ARCHITECTURE.md):
 *   visitors           distinct visitor ids with a session starting in range
 *   new visitors       distinct visitors with a first-ever session in range
 *   returning visitors distinct visitors with a repeat session in range
 *   bounce             session with 1 pageview, <10s active time, no interaction
 */

declare(strict_types=1);

final class Filter
{
    /** @var string Y-m-d */
    public $from;
    /** @var string Y-m-d */
    public $to;
    /** @var string */
    public $range;
    /** @var bool */
    public $bots = false;
    /** @var array<string,string> dimension filters */
    public $dims = [];

    /** Dimension filters that may come from the query string → SQL column. */
    public const DIMENSIONS = [
        'channel'  => 's.channel',
        'source'   => 's.source',
        'country'  => 's.country_code',
        'city'     => 's.city',
        'device'   => 's.device_type',
        'browser'  => 's.browser',
        'os'       => 's.os',
        'campaign' => 's.utm_campaign',
        'landing'  => 's.landing_path',
        'visitor_type' => 's.is_returning',
    ];

    public const RANGES = [
        'today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days',
        '90d' => 'Last 90 days', '12m' => 'Last 12 months', 'all' => 'All time', 'custom' => 'Custom',
    ];

    public static function fromRequest(array $q): self
    {
        $f = new self();
        $f->range = isset($q['range'], self::RANGES[$q['range']]) ? (string) $q['range'] : '30d';
        $today = date('Y-m-d');

        switch ($f->range) {
            case 'today':
                $f->from = $f->to = $today;
                break;
            case 'yesterday':
                $f->from = $f->to = date('Y-m-d', strtotime('-1 day'));
                break;
            case '7d':
                $f->from = date('Y-m-d', strtotime('-6 days'));
                $f->to = $today;
                break;
            case '90d':
                $f->from = date('Y-m-d', strtotime('-89 days'));
                $f->to = $today;
                break;
            case '12m':
                $f->from = date('Y-m-d', strtotime('-1 year +1 day'));
                $f->to = $today;
                break;
            case 'all':
                $first = db_value('SELECT DATE(MIN(started_at)) FROM an_sessions');
                $f->from = $first ? (string) $first : $today;
                $f->to = $today;
                break;
            case 'custom':
                $from = self::date($q['from'] ?? null) ?? date('Y-m-d', strtotime('-29 days'));
                $to = self::date($q['to'] ?? null) ?? $today;
                if ($from > $to) {
                    [$from, $to] = [$to, $from];
                }
                $f->from = $from;
                $f->to = $to;
                break;
            default:
                $f->from = date('Y-m-d', strtotime('-29 days'));
                $f->to = $today;
        }

        $f->bots = !empty($q['bots']);
        foreach (self::DIMENSIONS as $key => $col) {
            if (isset($q[$key]) && is_string($q[$key]) && $q[$key] !== '') {
                $f->dims[$key] = clip($q[$key], 191) ?? '';
            }
        }
        return $f;
    }

    private static function date($v): ?string
    {
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        $d = DateTime::createFromFormat('Y-m-d', $v);
        return ($d && $d->format('Y-m-d') === $v) ? $v : null;
    }

    public function days(): int
    {
        return (int) ((strtotime($this->to) - strtotime($this->from)) / 86400) + 1;
    }

    /** Same-length period immediately before this one. */
    public function previous(): self
    {
        $p = clone $this;
        $days = $this->days();
        $p->to = date('Y-m-d', strtotime($this->from . ' -1 day'));
        $p->from = date('Y-m-d', strtotime($p->to . ' -' . ($days - 1) . ' days'));
        $p->range = 'custom';
        return $p;
    }

    /**
     * WHERE clause over an_sessions aliased "s".
     * @return array{0:string,1:array}
     */
    public function where(string $alias = 's'): array
    {
        $sql = ["$alias.started_at >= ?", "$alias.started_at < ?"];
        $params = [$this->from . ' 00:00:00', date('Y-m-d', strtotime($this->to . ' +1 day')) . ' 00:00:00'];
        if (!$this->bots) {
            $sql[] = "$alias.is_bot = 0";
        }
        foreach ($this->dims as $key => $value) {
            $col = str_replace('s.', $alias . '.', self::DIMENSIONS[$key]);
            if ($key === 'visitor_type') {
                $sql[] = "$col = ?";
                $params[] = $value === 'returning' ? 1 : 0;
            } elseif ($value === '(none)') {
                $sql[] = "($col IS NULL OR $col = '')";
            } else {
                $sql[] = "$col = ?";
                $params[] = $value;
            }
        }
        return [implode(' AND ', $sql), $params];
    }

    /** Query-string parameters that reproduce this filter. */
    public function query(array $extra = []): array
    {
        $q = ['range' => $this->range];
        if ($this->range === 'custom') {
            $q['from'] = $this->from;
            $q['to'] = $this->to;
        }
        if ($this->bots) {
            $q['bots'] = '1';
        }
        return array_merge($q, $this->dims, $extra);
    }

    public function label(): string
    {
        if ($this->range !== 'custom') {
            return self::RANGES[$this->range];
        }
        return $this->from === $this->to ? $this->from : $this->from . ' → ' . $this->to;
    }
}

/* ------------------------------------------------------------------------- */
/* Headline numbers                                                          */
/* ------------------------------------------------------------------------- */

function stats_kpis(Filter $f): array
{
    [$w, $p] = $f->where();
    $row = db_one(
        "SELECT COUNT(*) sessions,
                COUNT(DISTINCT s.visitor_id) visitors,
                COUNT(DISTINCT CASE WHEN s.is_returning = 0 THEN s.visitor_id END) new_visitors,
                COUNT(DISTINCT CASE WHEN s.is_returning = 1 THEN s.visitor_id END) returning_visitors,
                COALESCE(SUM(s.pageview_count), 0) pageviews,
                COALESCE(SUM(s.event_count), 0) events,
                COALESCE(AVG(s.duration_seconds), 0) avg_duration,
                COALESCE(AVG(s.active_seconds), 0) avg_active,
                COALESCE(AVG(s.max_scroll), 0) avg_scroll,
                COALESCE(1 - AVG(s.engaged), 0) bounce_rate
           FROM an_sessions s WHERE $w",
        $p
    ) ?? [];
    $row['pages_per_session'] = ($row['sessions'] ?? 0) > 0 ? $row['pageviews'] / $row['sessions'] : 0;
    return array_map(static function ($v) {
        return is_numeric($v) ? $v + 0 : $v;
    }, $row);
}

/** Percentage change, or null when there is no baseline. */
function stats_delta($current, $previous): ?float
{
    $previous = (float) $previous;
    if ($previous == 0.0) {
        return null;
    }
    return ((float) $current - $previous) / $previous * 100;
}

/* ------------------------------------------------------------------------- */
/* Time series                                                               */
/* ------------------------------------------------------------------------- */

function stats_granularity(Filter $f, ?string $requested): string
{
    if (in_array($requested, ['day', 'week', 'month'], true)) {
        return $requested;
    }
    $days = $f->days();
    return $days <= 62 ? 'day' : ($days <= 200 ? 'week' : 'month');
}

/** @return array<int,array{bucket:string,visitors:int,sessions:int,pageviews:int}> gap-filled */
function stats_timeseries(Filter $f, string $g): array
{
    $bucket = [
        'day'   => 'DATE(s.started_at)',
        'week'  => 'DATE(DATE_SUB(s.started_at, INTERVAL WEEKDAY(s.started_at) DAY))',
        'month' => "DATE_FORMAT(s.started_at, '%Y-%m-01')",
    ][$g];
    [$w, $p] = $f->where();
    $rows = db_all(
        "SELECT $bucket b, COUNT(DISTINCT s.visitor_id) visitors, COUNT(*) sessions, SUM(s.pageview_count) pageviews
           FROM an_sessions s WHERE $w GROUP BY b ORDER BY b",
        $p
    );
    $byBucket = [];
    foreach ($rows as $r) {
        $byBucket[(string) $r['b']] = $r;
    }

    $out = [];
    $cursor = strtotime($f->from);
    if ($g === 'week') {
        $cursor = strtotime('monday this week', $cursor);
    } elseif ($g === 'month') {
        $cursor = strtotime(date('Y-m-01', $cursor));
    }
    $end = strtotime($f->to);
    $guard = 0;
    while ($cursor <= $end && $guard++ < 1000) {
        $key = date('Y-m-d', $cursor);
        $r = $byBucket[$key] ?? null;
        $out[] = [
            'bucket'    => $key,
            'visitors'  => (int) ($r['visitors'] ?? 0),
            'sessions'  => (int) ($r['sessions'] ?? 0),
            'pageviews' => (int) ($r['pageviews'] ?? 0),
        ];
        $cursor = strtotime($g === 'day' ? '+1 day' : ($g === 'week' ? '+1 week' : '+1 month'), $cursor);
    }
    return $out;
}

/** Sessions by weekday (0 = Monday) × hour, for the activity heatmap. */
function stats_heatmap(Filter $f): array
{
    [$w, $p] = $f->where();
    $grid = array_fill(0, 7, array_fill(0, 24, 0));
    foreach (db_all("SELECT WEEKDAY(s.started_at) d, HOUR(s.started_at) h, COUNT(*) n FROM an_sessions s WHERE $w GROUP BY d, h", $p) as $r) {
        $grid[(int) $r['d']][(int) $r['h']] = (int) $r['n'];
    }
    return $grid;
}

/* ------------------------------------------------------------------------- */
/* Breakdowns by a session dimension                                         */
/* ------------------------------------------------------------------------- */

const STATS_BREAKDOWNS = [
    'channel'      => ['s.channel', 'Channel'],
    'source'       => ["COALESCE(s.source, '(direct)')", 'Source'],
    'referrer'     => ["COALESCE(s.referrer_host, '(none)')", 'Referrer'],
    'campaign'     => ['s.utm_campaign', 'Campaign'],
    'utm_source'   => ['s.utm_source', 'UTM source'],
    'utm_medium'   => ['s.utm_medium', 'UTM medium'],
    'ref_param'    => ['s.ref_param', '?ref= tag'],
    'landing'      => ['s.landing_path', 'Landing page'],
    'exit'         => ['s.exit_path', 'Exit page'],
    'country'      => ["COALESCE(s.country, '(unknown)')", 'Country'],
    'country_code' => ["COALESCE(s.country_code, '')", 'Country code'],
    'region'       => ["CONCAT_WS(', ', s.region, s.country_code)", 'Region'],
    'city'         => ["CONCAT_WS(', ', s.city, s.country_code)", 'City'],
    'isp'          => ['s.isp', 'Network / ISP'],
    'timezone'     => ['s.timezone', 'Time zone'],
    'language'     => ['s.language', 'Language'],
    'device'       => ['s.device_type', 'Device type'],
    'device_model' => ['s.device_model', 'Device model'],
    'browser'      => ['s.browser', 'Browser'],
    'browser_ver'  => ["CONCAT_WS(' ', s.browser, SUBSTRING_INDEX(s.browser_version, '.', 1))", 'Browser version'],
    'os'           => ["CONCAT_WS(' ', s.os, s.os_version)", 'Operating system'],
    'os_family'    => ['s.os', 'OS family'],
    'screen'       => ["CONCAT(s.screen_w, '×', s.screen_h)", 'Screen'],
    'viewport'     => ["CONCAT(s.viewport_w, '×', s.viewport_h)", 'Viewport'],
    'in_app'       => ['s.in_app', 'In-app browser'],
    'connection'   => ['s.connection_type', 'Connection'],
    'color_scheme' => ["CASE s.dark_mode WHEN 1 THEN 'Dark' WHEN 0 THEN 'Light' END", 'Colour scheme'],
    'visitor_type' => ["IF(s.is_returning = 1, 'Returning', 'New')", 'Visitor type'],
    'bot_reason'   => ['s.bot_reason', 'Bot signal'],
];

/**
 * @return array<int,array{label:string,sessions:int,visitors:int,bounce_rate:float,avg_active:float}>
 */
function stats_breakdown(Filter $f, string $dim, int $limit = 10, bool $skipNull = false): array
{
    if (!isset(STATS_BREAKDOWNS[$dim])) {
        throw new InvalidArgumentException('Unknown breakdown');
    }
    $expr = STATS_BREAKDOWNS[$dim][0];
    [$w, $p] = $f->where();
    if ($skipNull) {
        $w .= " AND ($expr) IS NOT NULL AND ($expr) <> ''";
    }
    $rows = db_all(
        "SELECT $expr label, COUNT(*) sessions, COUNT(DISTINCT s.visitor_id) visitors,
                1 - AVG(s.engaged) bounce_rate, AVG(s.active_seconds) avg_active
           FROM an_sessions s WHERE $w
          GROUP BY label ORDER BY sessions DESC, label LIMIT " . max(1, min(500, $limit)),
        $p
    );
    foreach ($rows as &$r) {
        $r['label'] = ($r['label'] === null || $r['label'] === '') ? '(not set)' : (string) $r['label'];
        $r['sessions'] = (int) $r['sessions'];
        $r['visitors'] = (int) $r['visitors'];
        $r['bounce_rate'] = (float) $r['bounce_rate'];
        $r['avg_active'] = (float) $r['avg_active'];
    }
    return $rows;
}

/* ------------------------------------------------------------------------- */
/* Content: pages, sections, projects, clicks                                */
/* ------------------------------------------------------------------------- */

function stats_pages(Filter $f, int $limit = 20): array
{
    [$w, $p] = $f->where();
    return db_all(
        "SELECT pv.path,
                COUNT(*) views,
                COUNT(DISTINCT pv.session_id) sessions,
                AVG(pv.active_seconds) avg_active,
                AVG(pv.max_scroll) avg_scroll,
                SUM(pv.path = s.landing_path AND pv.id = (SELECT MIN(id) FROM an_pageviews WHERE session_id = s.id)) entrances
           FROM an_pageviews pv JOIN an_sessions s ON s.id = pv.session_id
          WHERE $w GROUP BY pv.path ORDER BY views DESC LIMIT " . max(1, min(200, $limit)),
        $p
    );
}

/**
 * Dwell time per section / project (from 'section' / 'project' events).
 * @return array<int,array{name:string,seconds:int,sessions:int,avg_seconds:float}>
 */
function stats_dwell(Filter $f, string $type, int $limit = 30): array
{
    [$w, $p] = $f->where();
    $rows = db_all(
        "SELECT e.name, SUM(e.duration_seconds) seconds, COUNT(DISTINCT e.session_id) sessions,
                COUNT(DISTINCT e.visitor_id) visitors
           FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE $w AND e.type = ? AND e.name IS NOT NULL
          GROUP BY e.name ORDER BY seconds DESC LIMIT " . max(1, min(200, $limit)),
        array_merge($p, [$type])
    );
    foreach ($rows as &$r) {
        $r['seconds'] = (int) $r['seconds'];
        $r['sessions'] = (int) $r['sessions'];
        $r['visitors'] = (int) $r['visitors'];
        $r['avg_seconds'] = $r['sessions'] > 0 ? $r['seconds'] / $r['sessions'] : 0;
    }
    return $rows;
}

/** Project engagement: dwell time + clicks on demo/download buttons. */
function stats_projects(Filter $f): array
{
    $out = [];
    foreach (stats_dwell($f, 'project', 50) as $r) {
        $out[$r['name']] = $r + ['clicks' => 0, 'click_sessions' => 0, 'actions' => []];
    }
    [$w, $p] = $f->where();
    $clicks = db_all(
        "SELECT e.name, SUBSTRING_INDEX(e.value, ' | ', 1) action, COUNT(*) clicks, COUNT(DISTINCT e.session_id) sessions
           FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE $w AND e.type = 'project_click' AND e.name IS NOT NULL
          GROUP BY e.name, action",
        $p
    );
    foreach ($clicks as $c) {
        $name = (string) $c['name'];
        if (!isset($out[$name])) {
            $out[$name] = ['name' => $name, 'seconds' => 0, 'sessions' => 0, 'visitors' => 0, 'avg_seconds' => 0, 'clicks' => 0, 'click_sessions' => 0, 'actions' => []];
        }
        $out[$name]['clicks'] += (int) $c['clicks'];
        $out[$name]['click_sessions'] += (int) $c['sessions'];
        $out[$name]['actions'][(string) $c['action']] = (int) $c['clicks'];
    }
    return array_values($out);
}

/** Clicks grouped by kind + target. */
function stats_clicks(Filter $f, ?string $kind = null, int $limit = 25): array
{
    [$w, $p] = $f->where();
    $sql = "SELECT e.name kind, SUBSTRING_INDEX(e.value, ' | ', 1) target, COUNT(*) clicks, COUNT(DISTINCT e.session_id) sessions
              FROM an_events e JOIN an_sessions s ON s.id = e.session_id
             WHERE $w AND e.type = 'click'";
    if ($kind !== null) {
        $sql .= ' AND e.name = ?';
        $p[] = $kind;
    }
    $sql .= ' GROUP BY kind, target ORDER BY clicks DESC LIMIT ' . max(1, min(200, $limit));
    return db_all($sql, $p);
}

/** Generic count by event type/name (custom events, copies, errors). */
function stats_event_names(Filter $f, string $type, int $limit = 25): array
{
    [$w, $p] = $f->where();
    return db_all(
        "SELECT e.name, COUNT(*) total, COUNT(DISTINCT e.session_id) sessions, MAX(e.created_at) last_at
           FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE $w AND e.type = ? GROUP BY e.name ORDER BY total DESC LIMIT " . max(1, min(200, $limit)),
        array_merge($p, [$type])
    );
}

function stats_event_types(Filter $f): array
{
    [$w, $p] = $f->where();
    return db_all(
        "SELECT e.type, COUNT(*) total FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE $w GROUP BY e.type ORDER BY total DESC",
        $p
    );
}

/* ------------------------------------------------------------------------- */
/* Engagement distributions                                                  */
/* ------------------------------------------------------------------------- */

function stats_buckets(Filter $f, string $column, array $edges, string $unit): array
{
    $allowed = ['s.active_seconds', 's.duration_seconds', 's.max_scroll', 's.pageview_count'];
    if (!in_array($column, $allowed, true)) {
        throw new InvalidArgumentException('column');
    }
    $cases = [];
    $labels = [];
    $prev = null;
    foreach ($edges as $i => $edge) {
        $label = $prev === null ? "< {$edge}{$unit}" : "{$prev}–{$edge}{$unit}";
        $cases[] = "WHEN $column < $edge THEN $i";
        $labels[$i] = $label;
        $prev = $edge;
    }
    $last = count($edges);
    $labels[$last] = "≥ {$prev}{$unit}";
    [$w, $p] = $f->where();
    $rows = db_all("SELECT CASE " . implode(' ', $cases) . " ELSE $last END b, COUNT(*) n FROM an_sessions s WHERE $w GROUP BY b", $p);
    $counts = array_fill(0, $last + 1, 0);
    foreach ($rows as $r) {
        $counts[(int) $r['b']] = (int) $r['n'];
    }
    $out = [];
    foreach ($labels as $i => $label) {
        $out[] = ['label' => $label, 'sessions' => $counts[$i]];
    }
    return $out;
}

/** How many sessions visitors (active in range) have had in total. */
function stats_frequency(Filter $f): array
{
    [$w, $p] = $f->where();
    $labels = [1 => '1 visit', 2 => '2 visits', 3 => '3–5 visits', 4 => '6–10 visits', 5 => '11+ visits'];
    $rows = db_all(
        "SELECT b, COUNT(*) visitors FROM (
            SELECT CASE WHEN v.session_count <= 1 THEN 1 WHEN v.session_count = 2 THEN 2
                        WHEN v.session_count <= 5 THEN 3 WHEN v.session_count <= 10 THEN 4 ELSE 5 END b
              FROM an_visitors v
             WHERE v.id IN (SELECT DISTINCT s.visitor_id FROM an_sessions s WHERE $w)
         ) x GROUP BY b ORDER BY b",
        $p
    );
    return array_map(static function ($r) use ($labels) {
        return ['label' => $labels[(int) $r['b']], 'visitors' => (int) $r['visitors']];
    }, $rows);
}

/* ------------------------------------------------------------------------- */
/* Performance (Web Vitals)                                                  */
/* ------------------------------------------------------------------------- */

function stats_performance(Filter $f, ?string $device = null): array
{
    [$w, $p] = $f->where();
    $metrics = ['ttfb_ms', 'fcp_ms', 'lcp_ms', 'inp_ms', 'cls', 'dom_ms', 'load_ms'];
    $out = [];
    foreach ($metrics as $m) {
        $sql = "SELECT pv.$m v FROM an_pageviews pv JOIN an_sessions s ON s.id = pv.session_id
                 WHERE $w AND pv.$m IS NOT NULL";
        $params = $p;
        if ($device !== null) {
            $sql .= ' AND s.device_type = ?';
            $params[] = $device;
        }
        $values = array_map('floatval', array_column(db_all($sql . ' ORDER BY pv.id DESC LIMIT 20000', $params), 'v'));
        sort($values);
        $out[$m] = [
            'n'   => count($values),
            'p50' => stats_percentile($values, 0.50),
            'p75' => stats_percentile($values, 0.75),
            'p95' => stats_percentile($values, 0.95),
        ];
    }
    return $out;
}

/** @param float[] $sorted ascending */
function stats_percentile(array $sorted, float $q): ?float
{
    $n = count($sorted);
    if ($n === 0) {
        return null;
    }
    $pos = ($n - 1) * $q;
    $lo = (int) floor($pos);
    $hi = (int) ceil($pos);
    return $sorted[$lo] + ($sorted[$hi] - $sorted[$lo]) * ($pos - $lo);
}

/** Web Vitals thresholds (good, needs improvement). */
const VITALS = [
    'lcp_ms'  => ['Largest Contentful Paint', 2500, 4000, 'ms'],
    'inp_ms'  => ['Interaction to Next Paint', 200, 500, 'ms'],
    'cls'     => ['Cumulative Layout Shift', 0.1, 0.25, ''],
    'fcp_ms'  => ['First Contentful Paint', 1800, 3000, 'ms'],
    'ttfb_ms' => ['Time to First Byte', 800, 1800, 'ms'],
    'dom_ms'  => ['DOM Content Loaded', 2000, 4000, 'ms'],
    'load_ms' => ['Page load', 3000, 6000, 'ms'],
];

/* ------------------------------------------------------------------------- */
/* Live                                                                      */
/* ------------------------------------------------------------------------- */

function stats_live(int $minutes = 5): array
{
    $since = date('Y-m-d H:i:s', time() - $minutes * 60);
    $sessions = db_all(
        "SELECT s.id, s.visitor_id, s.started_at, s.last_activity_at, s.exit_path, s.channel, s.source,
                s.country, s.country_code, s.city, s.device_type, s.browser, s.os, s.active_seconds,
                s.pageview_count, s.is_returning, v.label
           FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id
          WHERE s.last_activity_at >= ? AND s.ended_at IS NULL AND s.is_bot = 0
          ORDER BY s.last_activity_at DESC LIMIT 100",
        [$since]
    );
    $events = db_all(
        "SELECT e.id, e.session_id, e.type, e.name, e.value, e.duration_seconds, e.created_at, s.country_code, s.city
           FROM an_events e JOIN an_sessions s ON s.id = e.session_id
          WHERE e.created_at >= ? AND s.is_bot = 0
          ORDER BY e.id DESC LIMIT 40",
        [date('Y-m-d H:i:s', time() - 1800)]
    );
    $today = db_one(
        "SELECT COUNT(*) sessions, COUNT(DISTINCT visitor_id) visitors FROM an_sessions
          WHERE started_at >= ? AND is_bot = 0",
        [date('Y-m-d') . ' 00:00:00']
    );
    return ['sessions' => $sessions, 'events' => $events, 'today' => $today, 'minutes' => $minutes, 'at' => now()];
}

/* ------------------------------------------------------------------------- */
/* Lists with pagination                                                     */
/* ------------------------------------------------------------------------- */

const PER_PAGE = 25;

function stats_sessions_page(Filter $f, int $page, ?string $search = null): array
{
    [$w, $p] = $f->where();
    if ($search !== null && $search !== '') {
        $w .= ' AND (s.ip LIKE ? OR s.session_key = ? OR v.visitor_key = ? OR v.label LIKE ? OR s.city LIKE ? OR s.isp LIKE ?)';
        $like = '%' . addcslashes($search, '%_\\') . '%';
        array_push($p, $like, $search, $search, $like, $like, $like);
    }
    $total = (int) db_value("SELECT COUNT(*) FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id WHERE $w", $p);
    $page = max(1, min($page, max(1, (int) ceil($total / PER_PAGE))));
    $rows = db_all(
        "SELECT s.id, s.visitor_id, s.visit_number, s.is_returning, s.started_at, s.duration_seconds, s.active_seconds,
                s.pageview_count, s.event_count, s.engaged, s.max_scroll, s.landing_path, s.channel, s.source,
                s.ip, s.country, s.country_code, s.city, s.device_type, s.browser, s.os, s.is_bot, s.ended_at,
                s.last_activity_at, v.label
           FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id
          WHERE $w ORDER BY s.started_at DESC, s.id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE),
        $p
    );
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / PER_PAGE))];
}

function stats_visitors_page(Filter $f, int $page, ?string $search = null, string $sort = 'last'): array
{
    [$w, $p] = $f->where();
    $vw = '1 = 1';
    $vp = [];
    if ($search !== null && $search !== '') {
        $vw = '(v.visitor_key = ? OR v.label LIKE ? OR v.last_city LIKE ? OR v.last_country LIKE ?)';
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $vp = [$search, $like, $like, $like];
    }
    $order = [
        'last'     => 'last_in_range DESC',
        'sessions' => 'sessions DESC, last_in_range DESC',
        'active'   => 'active DESC, last_in_range DESC',
        'first'    => 'v.first_seen DESC',
    ][$sort] ?? 'last_in_range DESC';

    $base = "FROM an_visitors v
             JOIN (SELECT s.visitor_id, COUNT(*) sessions, SUM(s.pageview_count) pageviews, SUM(s.active_seconds) active,
                          MAX(s.started_at) last_in_range
                     FROM an_sessions s WHERE $w GROUP BY s.visitor_id) r ON r.visitor_id = v.id
            WHERE $vw";
    $params = array_merge($p, $vp);
    $total = (int) db_value("SELECT COUNT(*) $base", $params);
    $page = max(1, min($page, max(1, (int) ceil($total / PER_PAGE))));
    $rows = db_all(
        "SELECT v.*, r.sessions, r.pageviews, r.active, r.last_in_range $base ORDER BY $order LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE),
        $params
    );
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / PER_PAGE))];
}

function stats_events_page(Filter $f, int $page, ?string $type, ?string $name): array
{
    [$w, $p] = $f->where();
    if ($type !== null && $type !== '') {
        $w .= ' AND e.type = ?';
        $p[] = $type;
    }
    if ($name !== null && $name !== '') {
        $w .= ' AND e.name = ?';
        $p[] = $name;
    }
    $total = (int) db_value("SELECT COUNT(*) FROM an_events e JOIN an_sessions s ON s.id = e.session_id WHERE $w", $p);
    $page = max(1, min($page, max(1, (int) ceil($total / PER_PAGE))));
    $rows = db_all(
        "SELECT e.*, s.country_code, s.city, s.device_type, pv.path
           FROM an_events e JOIN an_sessions s ON s.id = e.session_id JOIN an_pageviews pv ON pv.id = e.pageview_id
          WHERE $w ORDER BY e.id DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE),
        $p
    );
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / PER_PAGE))];
}

/* ------------------------------------------------------------------------- */
/* Detail views                                                              */
/* ------------------------------------------------------------------------- */

function stats_session(int $id): ?array
{
    $s = db_one(
        'SELECT s.*, v.visitor_key, v.session_count AS visitor_sessions, v.first_seen AS visitor_first_seen, v.label
           FROM an_sessions s JOIN an_visitors v ON v.id = s.visitor_id WHERE s.id = ?',
        [$id]
    );
    if ($s === null) {
        return null;
    }
    $s['pageviews'] = db_all('SELECT * FROM an_pageviews WHERE session_id = ? ORDER BY started_at, id', [$id]);
    $s['events'] = db_all(
        'SELECT e.*, pv.path FROM an_events e JOIN an_pageviews pv ON pv.id = e.pageview_id WHERE e.session_id = ? ORDER BY e.id',
        [$id]
    );
    $s['dwell'] = db_all(
        "SELECT type, name, SUM(duration_seconds) seconds FROM an_events
          WHERE session_id = ? AND type IN ('section', 'project') GROUP BY type, name ORDER BY seconds DESC",
        [$id]
    );
    $s['siblings'] = db_one(
        'SELECT (SELECT id FROM an_sessions WHERE visitor_id = ? AND started_at < ? ORDER BY started_at DESC LIMIT 1) prev_id,
                (SELECT id FROM an_sessions WHERE visitor_id = ? AND started_at > ? ORDER BY started_at ASC LIMIT 1) next_id',
        [$s['visitor_id'], $s['started_at'], $s['visitor_id'], $s['started_at']]
    );
    return $s;
}

function stats_visitor(int $id): ?array
{
    $v = db_one('SELECT * FROM an_visitors WHERE id = ?', [$id]);
    if ($v === null) {
        return null;
    }
    $v['sessions'] = db_all(
        'SELECT id, visit_number, started_at, duration_seconds, active_seconds, pageview_count, event_count, engaged,
                max_scroll, landing_path, channel, source, referrer_host, utm_campaign, ip, country, country_code, city,
                isp, device_type, device_model, browser, browser_version, os, os_version, is_bot
           FROM an_sessions WHERE visitor_id = ? ORDER BY started_at DESC LIMIT 500',
        [$id]
    );
    $v['dwell'] = db_all(
        "SELECT type, name, SUM(duration_seconds) seconds, COUNT(DISTINCT session_id) sessions FROM an_events
          WHERE visitor_id = ? AND type IN ('section', 'project') GROUP BY type, name ORDER BY seconds DESC",
        [$id]
    );
    // Cross-session journey: interactions only (dwell time is summarised above).
    $v['journey'] = db_all(
        "SELECT e.session_id, e.type, e.name, e.value, e.created_at, pv.path
           FROM an_events e JOIN an_pageviews pv ON pv.id = e.pageview_id
          WHERE e.visitor_id = ? AND e.type NOT IN ('section', 'project')
          ORDER BY e.id DESC LIMIT 300",
        [$id]
    );
    $v['ips'] = db_all(
        'SELECT ip, country, city, isp, COUNT(*) sessions, MAX(started_at) last_at FROM an_sessions
          WHERE visitor_id = ? AND ip IS NOT NULL GROUP BY ip, country, city, isp ORDER BY last_at DESC LIMIT 50',
        [$id]
    );
    return $v;
}
