<?php
/**
 * Dependency-free chart helpers rendering inline SVG / HTML on the server.
 * Hover tooltips are added by public/assets/admin/admin.js using the
 * data-tip attributes emitted here. Colours are CSS custom properties
 * (validated categorical dark palette, see admin.css).
 */

declare(strict_types=1);

function fmt_int($n): string
{
    return number_format((float) $n);
}

function fmt_pct($ratio, int $decimals = 1): string
{
    return number_format((float) $ratio * 100, $decimals) . '%';
}

function fmt_dur($seconds): string
{
    $s = (int) round((float) $seconds);
    if ($s < 60) {
        return $s . 's';
    }
    if ($s < 3600) {
        return intdiv($s, 60) . 'm ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's';
    }
    return intdiv($s, 3600) . 'h ' . str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT) . 'm';
}

function fmt_ms($ms): string
{
    if ($ms === null) {
        return '—';
    }
    return $ms >= 1000 ? number_format($ms / 1000, 2) . ' s' : number_format((float) $ms) . ' ms';
}

/** A clean tick step so that `intervals` steps cover $max (integers for counts). */
function nice_step(float $max, int $intervals = 4): float
{
    if ($max <= 0) {
        return 1;
    }
    $raw = $max / $intervals;
    $exp = pow(10, floor(log10($raw)));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        $step = $m * $exp;
        if ($step >= $raw && ($step >= 1 ? floor($step) == $step : true)) {
            return max(1, $step);
        }
    }
    return max(1, 10 * $exp);
}

function bucket_label(string $date, string $g, bool $short = false): string
{
    $t = strtotime($date);
    if ($g === 'month') {
        return date($short ? 'M y' : 'F Y', $t);
    }
    if ($g === 'week') {
        return ($short ? '' : 'Week of ') . date('j M', $t);
    }
    return date($short ? 'j M' : 'D, j M Y', $t);
}

/**
 * Line chart with a light area under the first series.
 *
 * @param array<int,array{name:string,var:string,values:int[]}> $series
 * @param string[] $labels   short x labels
 * @param string[] $tipTitles full labels for tooltips
 */
function chart_line(array $series, array $labels, array $tipTitles, string $title): string
{
    $w = 760;
    $h = 260;
    $padL = 44;
    $padR = 16;
    $padT = 14;
    $padB = 30;
    $n = count($labels);
    if ($n === 0) {
        return '<p class="empty">No data for this period.</p>';
    }
    $max = 0;
    foreach ($series as $s) {
        $max = max($max, $s['values'] ? max($s['values']) : 0);
    }
    $step = nice_step((float) $max);
    $ymax = $step * 4;
    $plotW = $w - $padL - $padR;
    $plotH = $h - $padT - $padB;
    $x = static function (int $i) use ($n, $padL, $plotW): float {
        return $n === 1 ? $padL + $plotW / 2 : $padL + $plotW * $i / ($n - 1);
    };
    $y = static function (float $v) use ($ymax, $padT, $plotH): float {
        return $padT + $plotH - ($v / $ymax) * $plotH;
    };

    $pct = static function (float $v, float $total): string {
        return round($v / $total * 100, 3) . '%';
    };
    $svg = '<svg class="chart chart-line" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" role="img" aria-label="' . h($title) . '">';
    $axis = '';
    // Grid + y ticks (4 clean intervals). Labels are HTML so text never stretches.
    for ($i = 0; $i <= 4; $i++) {
        $v = $step * $i;
        $yy = round($y($v), 1);
        $svg .= '<line class="gridline" x1="' . $padL . '" x2="' . ($w - $padR) . '" y1="' . $yy . '" y2="' . $yy . '"/>';
        $axis .= '<span class="ytick" style="top:' . $pct($yy, $h) . '">' . h(fmt_int($v)) . '</span>';
    }
    // X labels: at most ~8, evenly spaced.
    $stepX = max(1, (int) ceil($n / 8));
    for ($i = 0; $i < $n; $i += $stepX) {
        $axis .= '<span class="xtick" style="left:' . $pct($x($i), $w) . '">' . h($labels[$i]) . '</span>';
    }

    foreach ($series as $k => $s) {
        $pts = [];
        foreach ($s['values'] as $i => $v) {
            $pts[] = round($x($i), 1) . ',' . round($y((float) $v), 1);
        }
        if ($k === 0 && $n > 1) {
            $area = 'M' . round($x(0), 1) . ',' . round($y(0), 1) . ' L' . implode(' L', $pts) . ' L' . round($x($n - 1), 1) . ',' . round($y(0), 1) . ' Z';
            $svg .= '<path class="area" style="fill:var(' . h($s['var']) . ')" d="' . $area . '"/>';
        }
        if ($n === 1) {
            [$px, $py] = explode(',', $pts[0]);
            $svg .= '<circle cx="' . $px . '" cy="' . $py . '" r="4" style="fill:var(' . h($s['var']) . ')" class="ring"/>';
        } else {
            $svg .= '<polyline class="line" style="stroke:var(' . h($s['var']) . ')" points="' . implode(' ', $pts) . '"/>';
        }
    }

    // Hover targets: one full-height column per bucket.
    $colW = $n === 1 ? $plotW : $plotW / ($n - 1);
    for ($i = 0; $i < $n; $i++) {
        $tip = [$tipTitles[$i]];
        foreach ($series as $s) {
            $tip[] = $s['name'] . ': ' . fmt_int($s['values'][$i] ?? 0);
        }
        $x0 = max($padL, $x($i) - $colW / 2);
        $x1 = min($w - $padR, $x($i) + $colW / 2);
        $svg .= '<rect class="hit" x="' . round($x0, 1) . '" y="' . $padT . '" width="' . round(max(1, $x1 - $x0), 1) . '" height="' . $plotH . '"'
            . ' data-x="' . round($x($i), 1) . '" data-tip="' . h(implode("\n", $tip)) . '"/>';
    }
    $svg .= '<line class="crosshair" x1="0" x2="0" y1="' . $padT . '" y2="' . ($padT + $plotH) . '"/>';
    $svg .= '</svg>';

    $legend = '';
    if (count($series) > 1) {
        $legend = '<div class="legend">';
        foreach ($series as $s) {
            $total = array_sum($s['values']);
            $legend .= '<span><i class="swatch" style="background:var(' . h($s['var']) . ')"></i>' . h($s['name']) . ' <b>' . h(fmt_int($total)) . '</b></span>';
        }
        $legend .= '</div>';
    }
    return '<figure class="chart-wrap">' . $legend . '<div class="chart-box">' . $svg . $axis . '</div></figure>';
}

/**
 * Horizontal bar list (one series). Rows link to a filtered view when $href is given.
 *
 * @param array<int,array{label:string,value:float|int}> $rows
 * @param callable|null $href  fn(row): ?string
 */
function chart_bars(array $rows, string $valueLabel, ?callable $format = null, ?callable $href = null, ?callable $extra = null): string
{
    if (!$rows) {
        return '<p class="empty">No data for this period.</p>';
    }
    $format = $format ?? 'fmt_int';
    $max = max(array_map(static function ($r) {
        return (float) $r['value'];
    }, $rows)) ?: 1;
    $html = '<table class="bars"><thead><tr><th scope="col">Name</th><th scope="col" class="num">' . h($valueLabel) . '</th>'
        . ($extra ? '<th scope="col" class="num">' . h($extra(null)) . '</th>' : '') . '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $pct = max(0.5, (float) $r['value'] / $max * 100);
        $label = h($r['label']);
        $url = $href ? $href($r) : null;
        if ($url) {
            $label = '<a href="' . h($url) . '">' . $label . '</a>';
        }
        $html .= '<tr><td class="bar-cell"><span class="bar" style="width:' . round($pct, 2) . '%"></span><span class="bar-label">' . $label . '</span></td>'
            . '<td class="num">' . h($format($r['value'])) . '</td>'
            . ($extra ? '<td class="num muted">' . h($extra($r)) . '</td>' : '') . '</tr>';
    }
    return $html . '</tbody></table>';
}

/**
 * Segmented bar: one whole split into parts, with a legend (≤ 4 parts).
 * @param array<int,array{label:string,value:int,var:string}> $parts
 */
function chart_segments(array $parts): string
{
    $total = array_sum(array_column($parts, 'value'));
    if ($total <= 0) {
        return '<p class="empty">No data for this period.</p>';
    }
    $bar = '<div class="segments" role="img" aria-label="' . h(implode(', ', array_map(static function ($p) use ($total) {
        return $p['label'] . ' ' . fmt_pct($p['value'] / $total);
    }, $parts))) . '">';
    $legend = '<div class="legend">';
    foreach ($parts as $p) {
        if ($p['value'] <= 0) {
            continue;
        }
        $share = $p['value'] / $total;
        $tip = $p['label'] . ': ' . fmt_int($p['value']) . ' (' . fmt_pct($share) . ')';
        $bar .= '<span class="seg" style="flex:' . $p['value'] . ';background:var(' . h($p['var']) . ')" data-tip="' . h($tip) . '"></span>';
        $legend .= '<span><i class="swatch" style="background:var(' . h($p['var']) . ')"></i>' . h($p['label']) . ' <b>' . h(fmt_pct($share, 0)) . '</b> <span class="muted">' . h(fmt_int($p['value'])) . '</span></span>';
    }
    return $bar . '</div>' . $legend . '</div>';
}

/** Weekday × hour heatmap (sequential single hue). */
function chart_heatmap(array $grid): string
{
    $max = 0;
    foreach ($grid as $row) {
        $max = max($max, max($row));
    }
    $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $html = '<div class="heatmap-wrap"><table class="heatmap" aria-label="Sessions by weekday and hour"><thead><tr><th></th>';
    for ($hr = 0; $hr < 24; $hr++) {
        $html .= '<th scope="col">' . ($hr % 3 === 0 ? str_pad((string) $hr, 2, '0', STR_PAD_LEFT) : '') . '</th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach ($grid as $d => $row) {
        $html .= '<tr><th scope="row">' . $days[$d] . '</th>';
        foreach ($row as $hr => $n) {
            $alpha = $max > 0 && $n > 0 ? 0.15 + 0.85 * ($n / $max) : 0;
            $tip = $days[$d] . ' ' . str_pad((string) $hr, 2, '0', STR_PAD_LEFT) . ':00–' . str_pad((string) $hr, 2, '0', STR_PAD_LEFT) . ':59 · ' . fmt_int($n) . ' sessions';
            $html .= '<td style="--a:' . round($alpha, 3) . '" data-tip="' . h($tip) . '"><span class="sr-only">' . $n . '</span></td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table><p class="muted small">Darker = fewer sessions, brighter = more (peak ' . fmt_int($max) . '). Times in ' . h(date_default_timezone_get()) . '.</p></div>';
}

/** Stat tile with an optional delta vs the previous period. */
function stat_tile(string $label, string $value, $delta = false, bool $higherIsBetter = true, ?string $hint = null): string
{
    $deltaHtml = '';
    if ($delta === false) {
        $deltaHtml = '';
    } elseif ($delta !== null) {
        $good = $higherIsBetter ? $delta >= 0 : $delta <= 0;
        $arrow = $delta >= 0 ? '▲' : '▼';
        $deltaHtml = '<span class="delta ' . ($good ? 'good' : 'bad') . '" title="vs previous period">' . $arrow . ' ' . number_format(abs($delta), 1) . '%</span>';
    } else {
        $deltaHtml = '<span class="delta muted" title="No data in the previous period">—</span>';
    }
    return '<div class="tile"><p class="tile-label">' . h($label) . ($hint ? ' <span class="hint" data-tip="' . h($hint) . '">?</span>' : '') . '</p>'
        . '<p class="tile-value">' . h($value) . '</p>' . $deltaHtml . '</div>';
}
