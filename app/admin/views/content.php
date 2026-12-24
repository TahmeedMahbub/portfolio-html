<?php /** @var Filter $f @var int $sessions @var array $pages @var array $sectionsD @var array $projects @var array $clicks @var array $custom @var array $copies @var array $errors @var array $exits */ ?>
<div class="grid">
  <?= card_open('Portfolio sections', 'Reach = share of sessions where the section was on screen (≥35% visible)', 'span-2') ?>
  <?php if (!$sectionsD): ?><p class="empty">No data for this period.</p><?php else: ?>
  <table class="bars"><thead><tr><th>Section</th><th class="num">Reach</th><th class="num">Sessions</th><th class="num">Avg. time when seen</th><th class="num">Total time</th></tr></thead><tbody>
  <?php $maxS = max(array_column($sectionsD, 'sessions')) ?: 1; foreach ($sectionsD as $r): ?>
    <tr><td class="bar-cell"><span class="bar" style="width:<?= round(max(0.5, $r['sessions'] / $maxS * 100), 2) ?>%"></span><span class="bar-label">#<?= h($r['name']) ?></span></td>
    <td class="num"><?= $sessions ? fmt_pct($r['sessions'] / $sessions, 0) : '—' ?></td><td class="num"><?= fmt_int($r['sessions']) ?></td>
    <td class="num"><?= fmt_dur($r['avg_seconds']) ?></td><td class="num muted"><?= fmt_dur($r['seconds']) ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <?= card_close() ?>

  <?= card_open('Project engagement', 'Viewing time and clicks on Live Demo / Download buttons', 'span-2') ?>
  <?php if (!$projects): ?><p class="empty">No data for this period.</p><?php else: ?>
  <table class="data"><thead><tr><th>Project</th><th class="num">Reach</th><th class="num">Viewed in</th><th class="num">Avg. time</th><th class="num">Total time</th><th class="num">Clicks</th><th>Click types</th><th class="num">Click-through</th></tr></thead><tbody>
  <?php foreach ($projects as $p): ?>
    <tr><td><b><?= h($p['name']) ?></b></td><td class="num"><?= $sessions ? fmt_pct($p['sessions'] / $sessions, 0) : '—' ?></td>
    <td class="num"><?= fmt_int($p['sessions']) ?> sessions</td><td class="num"><?= fmt_dur($p['avg_seconds']) ?></td><td class="num"><?= fmt_dur($p['seconds']) ?></td>
    <td class="num"><a href="<?= h(filter_url('events', $f, ['type' => 'project_click', 'name' => $p['name']])) ?>"><?= fmt_int($p['clicks']) ?></a></td>
    <td><?php foreach ($p['actions'] as $a => $n): ?><span class="badge b-orange"><?= h($a) ?> <?= (int) $n ?></span> <?php endforeach; ?></td>
    <td class="num"><?= $p['sessions'] ? fmt_pct(min(1, $p['click_sessions'] / $p['sessions']), 0) : '—' ?></td></tr>
  <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <?= card_close() ?>

  <?= card_open('Pages') ?>
  <table class="data"><thead><tr><th>Path</th><th class="num">Views</th><th class="num">Sessions</th><th class="num">Entrances</th><th class="num">Avg. active</th><th class="num">Avg. scroll</th></tr></thead><tbody>
  <?php foreach ($pages as $p): ?><tr><td class="mono"><?= h($p['path']) ?></td><td class="num"><?= fmt_int($p['views']) ?></td><td class="num"><?= fmt_int($p['sessions']) ?></td><td class="num"><?= fmt_int($p['entrances']) ?></td><td class="num"><?= fmt_dur($p['avg_active']) ?></td><td class="num"><?= (int) round((float) $p['avg_scroll']) ?>%</td></tr><?php endforeach; ?>
  <?php if (!$pages): ?><tr><td colspan="6" class="empty">No data for this period.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>

  <?= card_open('Exit pages') ?><?= breakdown_bars($exits, $f, null) ?><?= card_close() ?>

  <?= card_open('Link & button clicks', 'Outside project cards. Kinds: email, outbound, download, nav, internal, button', 'span-2') ?>
  <table class="data"><thead><tr><th>Kind</th><th>Target</th><th class="num">Clicks</th><th class="num">Sessions</th></tr></thead><tbody>
  <?php foreach ($clicks as $c): ?><tr><td><span class="badge b-violet"><?= h($c['kind']) ?></span></td><td class="mono break-all"><?= h($c['target']) ?></td><td class="num"><a href="<?= h(filter_url('events', $f, ['type' => 'click', 'name' => $c['kind']])) ?>"><?= fmt_int($c['clicks']) ?></a></td><td class="num"><?= fmt_int($c['sessions']) ?></td></tr><?php endforeach; ?>
  <?php if (!$clicks): ?><tr><td colspan="4" class="empty">No clicks in this period.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>

  <?= card_open('Copied text', 'What visitors copied, e.g. your email address') ?>
  <table class="data"><thead><tr><th>Text</th><th class="num">Times</th></tr></thead><tbody>
  <?php foreach ($copies as $c): ?><tr><td class="mono break-all"><?= h($c['value']) ?></td><td class="num"><?= fmt_int($c['total']) ?></td></tr><?php endforeach; ?>
  <?php if (!$copies): ?><tr><td colspan="2" class="empty">Nothing copied in this period.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>

  <?= card_open('Custom events', 'Sent with <code>Analytics.event(name, value)</code>') ?>
  <table class="data"><thead><tr><th>Event</th><th class="num">Total</th><th class="num">Sessions</th></tr></thead><tbody>
  <?php foreach ($custom as $c): ?><tr><td><a href="<?= h(filter_url('events', $f, ['type' => 'custom', 'name' => $c['name']])) ?>"><?= h($c['name']) ?></a></td><td class="num"><?= fmt_int($c['total']) ?></td><td class="num"><?= fmt_int($c['sessions']) ?></td></tr><?php endforeach; ?>
  <?php if (!$custom): ?><tr><td colspan="3" class="empty">No custom events in this period.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>

  <?= card_open('JavaScript errors', 'Reported by visitors\' browsers (max 5 per page)') ?>
  <table class="data"><thead><tr><th>Error</th><th class="num">Total</th><th>Last</th></tr></thead><tbody>
  <?php foreach ($errors as $c): ?><tr><td class="mono break-all"><a href="<?= h(filter_url('events', $f, ['type' => 'error', 'name' => $c['name']])) ?>"><?= h($c['name']) ?></a></td><td class="num"><?= fmt_int($c['total']) ?></td><td><?= h(rel_time($c['last_at'])) ?></td></tr><?php endforeach; ?>
  <?php if (!$errors): ?><tr><td colspan="3" class="empty">No errors. 🎉</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>
</div>
