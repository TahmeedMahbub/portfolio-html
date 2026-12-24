<?php /** @var Filter $f @var array $kpi */ ?>
<div class="tiles">
  <?= stat_tile('Bounce rate', fmt_pct($kpi['bounce_rate']), false, false, 'Visits with one pageview, under 10s active time and no clicks') ?>
  <?= stat_tile('Avg. active time', fmt_dur($kpi['avg_active'])) ?>
  <?= stat_tile('Avg. visit duration', fmt_dur($kpi['avg_duration'])) ?>
  <?= stat_tile('Avg. scroll depth', round((float) $kpi['avg_scroll']) . '%') ?>
  <?= stat_tile('Pages per visit', number_format((float) $kpi['pages_per_session'], 2)) ?>
  <?= stat_tile('Events', fmt_int($kpi['events'])) ?>
</div>
<div class="grid">
  <?= card_open('When people visit', 'Sessions by weekday and hour', 'span-2') ?><?= chart_heatmap($heatmap) ?><?= card_close() ?>
  <?= card_open('Active time per visit') ?><?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['sessions']]; }, $activeTime), 'Sessions') ?><?= card_close() ?>
  <?= card_open('Scroll depth reached') ?><?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['sessions']]; }, $scroll), 'Sessions') ?><?= card_close() ?>
  <?= card_open('Pages per visit') ?><?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'] === '< 2' ? '1 page' : $r['label'] . ' pages', 'value' => $r['sessions']]; }, $pages), 'Sessions') ?><?= card_close() ?>
  <?= card_open('Visit frequency') ?><?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors']]; }, $frequency), 'Visitors') ?><?= card_close() ?>
  <?= card_open('Engagement by channel') ?>
  <table class="data"><thead><tr><th>Channel</th><th class="num">Sessions</th><th class="num">Bounce</th><th class="num">Avg. active</th></tr></thead><tbody>
  <?php foreach ($byChannel as $r): ?><tr><td><?= drill($f, 'channel', $r['label'], channel_label($r['label'])) ?></td><td class="num"><?= fmt_int($r['sessions']) ?></td><td class="num"><?= fmt_pct($r['bounce_rate'], 0) ?></td><td class="num"><?= fmt_dur($r['avg_active']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?= card_close() ?>
  <?= card_open('Engagement by device') ?>
  <table class="data"><thead><tr><th>Device</th><th class="num">Sessions</th><th class="num">Bounce</th><th class="num">Avg. active</th></tr></thead><tbody>
  <?php foreach ($byDevice as $r): ?><tr><td><?= drill($f, 'device', $r['label'], ucfirst($r['label'])) ?></td><td class="num"><?= fmt_int($r['sessions']) ?></td><td class="num"><?= fmt_pct($r['bounce_rate'], 0) ?></td><td class="num"><?= fmt_dur($r['avg_active']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
  <?= card_close() ?>
</div>
