<?php
/** @var Filter $f @var array $kpi @var array $kpiPrev @var Filter $prev @var string $g @var array $series
 *  @var array $channels @var array $sources @var array $countries @var array $devices @var array $browsers
 *  @var array $sections @var array $projects @var array $live */
$d = static function (string $k) use ($kpi, $kpiPrev) { return stats_delta($kpi[$k] ?? 0, $kpiPrev[$k] ?? 0); };
$labels = array_map(static function ($r) use ($g) { return bucket_label($r['bucket'], $g, true); }, $series);
$tips = array_map(static function ($r) use ($g) { return bucket_label($r['bucket'], $g); }, $series);
?>
<div class="live-strip">
  <a href="<?= h(admin_url('live')) ?>"><span class="live-dot"></span> <b data-live-count><?= count($live['sessions']) ?></b> visitor<?= count($live['sessions']) === 1 ? '' : 's' ?> on the site now</a>
  <span class="muted">Today: <?= fmt_int($live['today']['visitors']) ?> visitors · <?= fmt_int($live['today']['sessions']) ?> sessions</span>
  <span class="muted small">Compared with <?= h($prev->from) ?> → <?= h($prev->to) ?></span>
</div>

<div class="tiles">
  <?= stat_tile('Visitors', fmt_int($kpi['visitors']), $d('visitors'), true, 'Unique browsers with a visit in this period') ?>
  <?= stat_tile('Sessions', fmt_int($kpi['sessions']), $d('sessions'), true, 'Visits. A visit ends after ' . config_int('TRACKING_SESSION_TIMEOUT', 30) . ' minutes of inactivity') ?>
  <?= stat_tile('Pageviews', fmt_int($kpi['pageviews']), $d('pageviews')) ?>
  <?= stat_tile('New visitors', fmt_int($kpi['new_visitors']), $d('new_visitors'), true, 'Visitors whose first-ever visit was in this period') ?>
  <?= stat_tile('Returning visitors', fmt_int($kpi['returning_visitors']), $d('returning_visitors'), true, 'Visitors who came back for another visit in this period') ?>
  <?= stat_tile('Avg. visit duration', fmt_dur($kpi['avg_duration']), $d('avg_duration')) ?>
  <?= stat_tile('Avg. active time', fmt_dur($kpi['avg_active']), $d('avg_active'), true, 'Time with the tab visible') ?>
  <?= stat_tile('Bounce rate', fmt_pct($kpi['bounce_rate']), $d('bounce_rate'), false, 'Visits with one pageview, under 10s active time and no clicks') ?>
</div>

<?= card_open('Traffic', 'Per ' . h($g) . ' · <a href="' . h(filter_url('', $f, ['g' => 'day'])) . '">day</a> · <a href="' . h(filter_url('', $f, ['g' => 'week'])) . '">week</a> · <a href="' . h(filter_url('', $f, ['g' => 'month'])) . '">month</a>', 'span-2') ?>
<?= chart_line([
    ['name' => 'Visitors', 'var' => '--series-1', 'values' => array_column($series, 'visitors')],
    ['name' => 'Sessions', 'var' => '--series-2', 'values' => array_column($series, 'sessions')],
], $labels, $tips, 'Visitors and sessions over time') ?>
<details class="table-view"><summary>Table view</summary>
  <table class="data"><thead><tr><th><?= h(ucfirst($g)) ?></th><th class="num">Visitors</th><th class="num">Sessions</th><th class="num">Pageviews</th></tr></thead><tbody>
  <?php foreach (array_reverse($series) as $r): ?><tr><td><?= h(bucket_label($r['bucket'], $g)) ?></td><td class="num"><?= fmt_int($r['visitors']) ?></td><td class="num"><?= fmt_int($r['sessions']) ?></td><td class="num"><?= fmt_int($r['pageviews']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</details>
<?= card_close() ?>

<div class="grid">
  <?= card_open('New vs returning visitors') ?>
  <?= chart_segments([
      ['label' => 'New', 'value' => (int) $kpi['new_visitors'], 'var' => '--series-1'],
      ['label' => 'Returning', 'value' => (int) $kpi['returning_visitors'], 'var' => '--series-2'],
  ]) ?>
  <p class="muted small">A visitor can be both if their first visit and a repeat visit fall in this period.</p>
  <?= card_close() ?>

  <?= card_open('Devices') ?>
  <?php $devVars = ['desktop' => '--series-1', 'mobile' => '--series-2', 'tablet' => '--series-3']; ?>
  <?= chart_segments(array_map(static function ($r) use ($devVars) { return ['label' => ucfirst($r['label']), 'value' => $r['sessions'], 'var' => $devVars[$r['label']] ?? '--series-other']; }, $devices)) ?>
  <?= card_close() ?>

  <?= card_open('Channels', '<a href="' . h(filter_url('sources', $f)) . '">All sources →</a>') ?>
  <?= breakdown_bars($channels, $f, 'channel', 'sessions', 'channel_label') ?>
  <?= card_close() ?>

  <?= card_open('Top sources') ?>
  <?= breakdown_bars($sources, $f, 'source') ?>
  <?= card_close() ?>

  <?= card_open('Top countries', '<a href="' . h(filter_url('audience', $f)) . '">Audience →</a>') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors']]; }, $countries), 'Visitors') ?>
  <?= card_close() ?>

  <?= card_open('Browsers', '<a href="' . h(filter_url('technology', $f)) . '">Technology →</a>') ?>
  <?= breakdown_bars($browsers, $f, 'browser') ?>
  <?= card_close() ?>

  <?= card_open('Portfolio sections', 'Total time visible on screen · <a href="' . h(filter_url('content', $f)) . '">Content →</a>') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => $r['name'], 'value' => $r['seconds'], 'r' => $r]; }, $sections), 'Time', 'fmt_dur', null, static function ($row) { return $row === null ? 'Sessions' : fmt_int($row['r']['sessions']); }) ?>
  <?= card_close() ?>

  <?= card_open('Projects', 'Time viewed and button clicks') ?>
  <?php if (!$projects): ?><p class="empty">No data for this period.</p><?php else: ?>
  <table class="data"><thead><tr><th>Project</th><th class="num">Viewed by</th><th class="num">Time</th><th class="num">Clicks</th></tr></thead><tbody>
  <?php foreach ($projects as $p): ?><tr><td><?= h($p['name']) ?></td><td class="num"><?= fmt_int($p['sessions']) ?> sessions</td><td class="num"><?= fmt_dur($p['seconds']) ?></td><td class="num"><?= fmt_int($p['clicks']) ?></td></tr><?php endforeach; ?>
  </tbody></table><?php endif; ?>
  <?= card_close() ?>
</div>
