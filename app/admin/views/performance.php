<?php
/** @var Filter $f @var array $all @var array $mobile @var array $desktop */
$rating = static function (string $m, ?float $v): string {
    if ($v === null) { return '<span class="muted">no data</span>'; }
    [, $good, $poor] = VITALS[$m];
    if ($v <= $good) { return '<span class="status good">● Good</span>'; }
    if ($v <= $poor) { return '<span class="status warn">▲ Needs improvement</span>'; }
    return '<span class="status bad">■ Poor</span>';
};
$fmt = static function (string $m, ?float $v): string {
    if ($v === null) { return '—'; }
    return $m === 'cls' ? number_format($v, 3) : fmt_ms($v);
};
?>
<p class="muted">Real-user measurements from visitors' browsers. Web Vitals are judged at the 75th percentile (p75), as Google does. LCP, CLS and INP are only reported by Chromium-based browsers.</p>
<div class="grid">
<?php foreach (['All devices' => $all, 'Mobile' => $mobile, 'Desktop' => $desktop] as $title => $set): ?>
  <?= card_open($title, null, $title === 'All devices' ? 'span-2' : '') ?>
  <table class="data"><thead><tr><th>Metric</th><th class="num">p50</th><th class="num">p75</th><th class="num">p95</th><th class="num">Samples</th><th>p75 rating</th></tr></thead><tbody>
  <?php foreach (VITALS as $m => [$label, $good, $poor, $unit]): $r = $set[$m]; ?>
    <tr><td><?= h($label) ?> <span class="muted small">good ≤ <?= h($m === 'cls' ? (string) $good : fmt_ms($good)) ?></span></td>
    <td class="num"><?= $fmt($m, $r['p50']) ?></td><td class="num"><b><?= $fmt($m, $r['p75']) ?></b></td><td class="num"><?= $fmt($m, $r['p95']) ?></td>
    <td class="num"><?= fmt_int($r['n']) ?></td><td><?= $rating($m, $r['p75']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?= card_close() ?>
<?php endforeach; ?>
</div>
