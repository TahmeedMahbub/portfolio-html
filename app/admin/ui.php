<?php
/**
 * Small view helpers for dashboard templates.
 */

declare(strict_types=1);

/** URL for the current page with the active filter plus overrides. */
function filter_url(string $path, Filter $f, array $extra = []): string
{
    return admin_url($path, $f->query($extra));
}

/** Link that drills into sessions filtered by a dimension value. */
function drill(Filter $f, string $dim, $value, ?string $label = null, string $path = 'sessions'): string
{
    $label = $label ?? (string) $value;
    if ($value === null || $value === '' || $value === '(not set)') {
        return h($label === '' ? '(not set)' : $label);
    }
    return '<a href="' . h(filter_url($path, $f, [$dim => (string) $value, 'page' => null])) . '">' . h($label) . '</a>';
}

function pagination(array $list, Filter $f, string $path, array $extra = []): string
{
    if ($list['pages'] <= 1) {
        return '<p class="muted small">' . fmt_int($list['total']) . ' result' . ($list['total'] === 1 ? '' : 's') . '</p>';
    }
    $page = $list['page'];
    $html = '<nav class="pager" aria-label="Pagination"><span class="muted small">' . fmt_int($list['total']) . ' results · page ' . $page . ' of ' . $list['pages'] . '</span>';
    $link = static function (int $p, string $text, bool $current = false) use ($f, $path, $extra): string {
        if ($current) {
            return '<span class="current" aria-current="page">' . $text . '</span>';
        }
        return '<a href="' . h(filter_url($path, $f, array_merge($extra, ['page' => $p]))) . '">' . $text . '</a>';
    };
    if ($page > 1) {
        $html .= $link($page - 1, '← Prev');
    }
    $window = array_unique(array_filter([1, $page - 2, $page - 1, $page, $page + 1, $page + 2, $list['pages']], static function ($p) use ($list) {
        return $p >= 1 && $p <= $list['pages'];
    }));
    sort($window);
    $last = 0;
    foreach ($window as $p) {
        if ($p - $last > 1) {
            $html .= '<span class="gap">…</span>';
        }
        $html .= $link($p, (string) $p, $p === $page);
        $last = $p;
    }
    if ($page < $list['pages']) {
        $html .= $link($page + 1, 'Next →');
    }
    return $html . '</nav>';
}

function flag_emoji(?string $cc): string
{
    $cc = strtoupper((string) $cc);
    if (!preg_match('/^[A-Z]{2}$/', $cc) || !function_exists('mb_chr')) {
        return '';
    }
    return mb_chr(0x1F1E6 + ord($cc[0]) - 65, 'UTF-8') . mb_chr(0x1F1E6 + ord($cc[1]) - 65, 'UTF-8');
}

function place(array $r): string
{
    $parts = array_filter([$r['city'] ?? null, $r['country'] ?? ($r['country_code'] ?? null)]);
    $text = $parts ? implode(', ', $parts) : '—';
    return trim(flag_emoji($r['country_code'] ?? null) . ' ' . $text);
}

function rel_time(?string $dt): string
{
    if (!$dt) {
        return '—';
    }
    $d = time() - (int) strtotime($dt);
    if ($d < 60) {
        return 'just now';
    }
    if ($d < 3600) {
        return intdiv($d, 60) . ' min ago';
    }
    if ($d < 86400) {
        return intdiv($d, 3600) . ' h ago';
    }
    if ($d < 86400 * 30) {
        return intdiv($d, 86400) . ' d ago';
    }
    return date('j M Y', (int) strtotime($dt));
}

function channel_label(?string $c): string
{
    return [
        'direct' => 'Direct', 'organic' => 'Organic search', 'social' => 'Social', 'referral' => 'Referral',
        'email' => 'Email', 'paid' => 'Paid', 'campaign' => 'Campaign',
    ][(string) $c] ?? ucfirst((string) $c);
}

function event_badge(string $type): string
{
    $cls = [
        'section' => 'b-blue', 'project' => 'b-aqua', 'project_click' => 'b-orange', 'click' => 'b-violet',
        'copy' => 'b-yellow', 'error' => 'b-red', 'custom' => 'b-magenta', 'hash' => 'b-grey',
    ][$type] ?? 'b-grey';
    return '<span class="badge ' . $cls . '">' . h($type) . '</span>';
}

/** Human description of one event row. */
function event_text(array $e): string
{
    $type = (string) $e['type'];
    $name = (string) ($e['name'] ?? '');
    $value = (string) ($e['value'] ?? '');
    if ($type === 'section') {
        return 'Viewed section <b>' . h($name) . '</b> for ' . h(fmt_dur($e['duration_seconds'])) . '';
    }
    if ($type === 'project') {
        return 'Viewed project <b>' . h($name) . '</b> for ' . h(fmt_dur($e['duration_seconds']));
    }
    if ($type === 'project_click') {
        $parts = explode(' | ', $value);
        return 'Clicked <b>' . h($parts[0] ?? '') . '</b> on project <b>' . h($name) . '</b>' . (isset($parts[1]) ? ' <span class="muted">' . h($parts[1]) . '</span>' : '');
    }
    if ($type === 'click') {
        return 'Clicked ' . h($name) . ' link: <span class="mono">' . h($value) . '</span>';
    }
    if ($type === 'copy') {
        return 'Copied text: <span class="mono">“' . h($value) . '”</span>';
    }
    if ($type === 'error') {
        return 'JS error: <span class="mono">' . h($name) . '</span> <span class="muted">' . h($value) . '</span>';
    }
    if ($type === 'hash') {
        return 'Navigated to <span class="mono">' . h($name) . '</span>';
    }
    return h($type) . ': <b>' . h($name) . '</b>' . ($value !== '' ? ' <span class="mono">' . h($value) . '</span>' : '');
}

function yesno($v): string
{
    if ($v === null) {
        return '—';
    }
    return (int) $v === 1 ? 'Yes' : 'No';
}

/** Card wrapper. */
function card_open(string $title, ?string $sub = null, string $class = ''): string
{
    return '<section class="card ' . h($class) . '"><header class="card-h"><h2>' . h($title) . '</h2>' . ($sub ? '<p class="muted small">' . $sub . '</p>' : '') . '</header>';
}

function card_close(): string
{
    return '</section>';
}

/** Standard breakdown rows → chart_bars() rows, with drill-down links. */
function breakdown_bars(array $rows, Filter $f, ?string $dim, string $metric = 'sessions', ?callable $labelFn = null): string
{
    $data = array_map(static function ($r) use ($metric, $labelFn) {
        return ['label' => $labelFn ? $labelFn($r['label']) : $r['label'], 'raw' => $r['label'], 'value' => $r[$metric], 'r' => $r];
    }, $rows);
    $href = $dim === null ? null : static function ($row) use ($f, $dim) {
        if ($row['raw'] === '(not set)') {
            return null;
        }
        return filter_url('sessions', $f, [$dim => $row['raw'], 'page' => null]);
    };
    return chart_bars($data, ucfirst($metric), 'fmt_int', $href, static function ($row) {
        return $row === null ? 'Bounce' : fmt_pct($row['r']['bounce_rate'], 0);
    });
}
