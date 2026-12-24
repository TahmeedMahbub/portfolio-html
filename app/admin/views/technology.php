<?php /** @var Filter $f */ ?>
<div class="grid">
  <?= card_open('Device types') ?>
  <?php $devVars = ['desktop' => '--series-1', 'mobile' => '--series-2', 'tablet' => '--series-3']; ?>
  <?= chart_segments(array_map(static function ($r) use ($devVars) { return ['label' => ucfirst($r['label']), 'value' => $r['sessions'], 'var' => $devVars[$r['label']] ?? '--series-other']; }, $devices)) ?>
  <?= breakdown_bars($devices, $f, 'device', 'sessions', 'ucfirst') ?>
  <?= card_close() ?>
  <?= card_open('Browsers') ?><?= breakdown_bars($browsers, $f, 'browser') ?><?= card_close() ?>
  <?= card_open('Browser versions') ?><?= breakdown_bars($browserv, $f, null) ?><?= card_close() ?>
  <?= card_open('Operating systems') ?><?= breakdown_bars($os, $f, null) ?><?= card_close() ?>
  <?= card_open('Device models') ?><?= breakdown_bars($models, $f, null) ?><?= card_close() ?>
  <?= card_open('Screen sizes') ?><?= breakdown_bars($screens, $f, null) ?><?= card_close() ?>
  <?= card_open('Browser window sizes') ?><?= breakdown_bars($viewports, $f, null) ?><?= card_close() ?>
  <?= card_open('Connection type', 'Effective type reported by the browser (Chromium only)') ?><?= breakdown_bars($conns, $f, null) ?><?= card_close() ?>
  <?= card_open('Colour scheme preference') ?><?= breakdown_bars($schemes, $f, null) ?><?= card_close() ?>
  <?php if ($f->bots): ?>
    <?= card_open('Bot signals', 'Why sessions were classified as automated') ?><?= breakdown_bars($bots, $f, null) ?><?= card_close() ?>
  <?php else: ?>
    <?= card_open('Bots') ?><p class="muted">Bots are excluded. <a href="<?= h(filter_url('technology', $f, ['bots' => '1'])) ?>">Include bots</a> to see detection signals.</p><?= card_close() ?>
  <?php endif; ?>
</div>
