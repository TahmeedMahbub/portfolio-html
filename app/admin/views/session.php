<?php
/** @var array $s */
$facts = [
    'Visitor'    => '<a href="' . h(admin_url('visitors/' . (int) $s['visitor_id'])) . '">' . h($s['label'] ?: '#' . $s['visitor_id']) . '</a> · visit ' . (int) $s['visit_number'] . ' of ' . (int) $s['visitor_sessions'],
    'Started'    => h($s['started_at']),
    'Last activity' => h($s['last_activity_at']) . ($s['ended_at'] ? ' · ended' : ''),
    'Duration'   => h(fmt_dur($s['duration_seconds'])) . ' · active ' . h(fmt_dur($s['active_seconds'])),
    'Pages / events' => (int) $s['pageview_count'] . ' / ' . (int) $s['event_count'],
    'Scroll depth' => (int) $s['max_scroll'] . '%',
    'Bounce'     => $s['engaged'] ? 'No' : 'Yes',
    'Source'     => h(channel_label($s['channel'])) . ($s['source'] ? ' · ' . h($s['source']) : ''),
    'Referrer'   => $s['referrer'] ? '<span class="mono break-all">' . h($s['referrer']) . '</span>' : '—',
    'Campaign'   => h(implode(' / ', array_filter([$s['utm_source'], $s['utm_medium'], $s['utm_campaign'], $s['utm_term'], $s['utm_content'], $s['ref_param'] ? 'ref=' . $s['ref_param'] : null])) ?: '—'),
    'Location'   => h(implode(', ', array_filter([$s['city'], $s['region'], $s['zip'], $s['country']])) ?: '—') . ($s['geo_status'] !== 'ok' ? ' <span class="muted small">(geo ' . h($s['geo_status']) . ')</span>' : ''),
    'IP / network' => '<span class="mono">' . h($s['ip'] ?? '—') . '</span> · ' . h(implode(' · ', array_filter([$s['isp'], $s['asn'], $s['hostname']])) ?: '—'),
    'Network flags' => 'mobile ' . yesno($s['is_mobile_network']) . ' · proxy/VPN ' . yesno($s['is_proxy']) . ' · hosting ' . yesno($s['is_hosting']),
    'Device'     => h(implode(' · ', array_filter([ucfirst($s['device_type']), $s['device_model'], trim($s['browser'] . ' ' . $s['browser_version']), trim($s['os'] . ' ' . $s['os_version']), $s['in_app'] ? 'in ' . $s['in_app'] . ' app' : null]))),
    'Screen'     => h($s['screen_w'] ? $s['screen_w'] . '×' . $s['screen_h'] . ' @' . (float) $s['dpr'] . 'x · window ' . $s['viewport_w'] . '×' . $s['viewport_h'] : '—'),
    'Language / time zone' => h(($s['language'] ?? '—') . ' · ' . ($s['timezone'] ?? '—') . ($s['geo_timezone'] && $s['geo_timezone'] !== $s['timezone'] ? ' (IP says ' . $s['geo_timezone'] . ')' : '')),
    'Hardware / network' => h(implode(' · ', array_filter([$s['cpu_cores'] ? $s['cpu_cores'] . ' cores' : null, $s['device_memory'] ? (float) $s['device_memory'] . ' GB' : null, $s['connection_type'], $s['downlink'] ? (float) $s['downlink'] . ' Mbps' : null, $s['rtt'] !== null ? $s['rtt'] . ' ms RTT' : null])) ?: '—'),
    'Preferences' => 'dark mode ' . yesno($s['dark_mode']) . ' · reduced motion ' . yesno($s['reduced_motion']) . ' · DNT ' . yesno($s['do_not_track']),
    'Bot'        => $s['is_bot'] ? 'Yes · ' . h($s['bot_reason']) : 'No',
    'User agent' => '<span class="mono break-all small">' . h($s['user_agent']) . '</span>',
];
?>
<p class="crumbs"><a href="<?= h(admin_url('sessions')) ?>">← Sessions</a>
  <?php if ($s['siblings']['prev_id']): ?> · <a href="<?= h(admin_url('sessions/' . (int) $s['siblings']['prev_id'])) ?>">← Previous visit</a><?php endif; ?>
  <?php if ($s['siblings']['next_id']): ?> · <a href="<?= h(admin_url('sessions/' . (int) $s['siblings']['next_id'])) ?>">Next visit →</a><?php endif; ?>
  <?php if ($s['lat'] !== null && $s['lon'] !== null): ?> · <a href="https://www.openstreetmap.org/?mlat=<?= h($s['lat']) ?>&amp;mlon=<?= h($s['lon']) ?>#map=10/<?= h($s['lat']) ?>/<?= h($s['lon']) ?>" target="_blank" rel="noopener noreferrer">Approximate location on map ↗</a><?php endif; ?>
</p>

<div class="grid">
  <?= card_open('Visit details') ?>
  <dl class="facts"><?php foreach ($facts as $k => $v): ?><dt><?= h($k) ?></dt><dd><?= $v ?></dd><?php endforeach; ?></dl>
  <?= card_close() ?>

  <div class="stack-col">
    <?= card_open('Time spent') ?>
    <?= chart_bars(array_map(static function ($r) { return ['label' => ($r['type'] === 'project' ? 'Project: ' : '') . $r['name'], 'value' => $r['seconds']]; }, $s['dwell']), 'Time', 'fmt_dur') ?>
    <?= card_close() ?>
    <?= card_open('Pages in this visit') ?>
    <table class="data"><thead><tr><th>Page</th><th>Opened</th><th class="num">Active</th><th class="num">Scroll</th><th class="num">LCP</th><th class="num">Load</th></tr></thead><tbody>
    <?php foreach ($s['pageviews'] as $pv): ?>
      <tr><td class="mono" title="<?= h($pv['url']) ?>"><?= h($pv['path']) ?><?= $pv['hash'] ? h($pv['hash']) : '' ?></td><td><?= h(substr($pv['started_at'], 11)) ?></td><td class="num"><?= fmt_dur($pv['active_seconds']) ?></td><td class="num"><?= (int) $pv['max_scroll'] ?>%</td><td class="num"><?= fmt_ms($pv['lcp_ms']) ?></td><td class="num"><?= fmt_ms($pv['load_ms']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <?= card_close() ?>
  </div>
</div>

<?= card_open('Timeline', count($s['events']) . ' events, in order') ?>
<ol class="timeline">
  <li><span class="mono muted"><?= h(substr($s['started_at'], 11)) ?></span> <span class="badge b-aqua">start</span> Arrived on <span class="mono"><?= h($s['landing_path']) ?></span> from <?= h($s['source'] ?: channel_label($s['channel'])) ?></li>
  <?php foreach ($s['events'] as $e): ?>
    <li><span class="mono muted"><?= h(substr($e['created_at'], 11)) ?></span> <?= event_badge($e['type']) ?> <?= event_text($e) ?></li>
  <?php endforeach; ?>
  <li><span class="mono muted"><?= h(substr($s['last_activity_at'], 11)) ?></span> <span class="badge b-grey"><?= $s['ended_at'] ? 'left' : 'last seen' ?></span> on <span class="mono"><?= h($s['exit_path']) ?></span></li>
</ol>
<?= card_close() ?>

<form method="post" action="<?= h(admin_url('sessions/' . (int) $s['id'] . '/delete')) ?>" class="danger-zone" data-confirm="Delete this session and its events permanently?">
  <?= csrf_field() ?><button class="btn btn-danger" type="submit">Delete this session</button>
</form>
