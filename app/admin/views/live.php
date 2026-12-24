<?php /** @var array $live */ ?>
<div class="live-strip">
  <span><span class="live-dot"></span> <b data-live-count><?= count($live['sessions']) ?></b> active in the last <?= (int) $live['minutes'] ?> minutes</span>
  <span class="muted">Today: <b data-live-today-visitors><?= fmt_int($live['today']['visitors']) ?></b> visitors · <b data-live-today-sessions><?= fmt_int($live['today']['sessions']) ?></b> sessions</span>
  <span class="muted small">Updated <span data-live-at><?= h(substr($live['at'], 11)) ?></span> · refreshes every 15 s</span>
</div>
<div class="grid" data-live-root>
  <?= card_open('Active visitors') ?>
  <table class="data"><thead><tr><th>Visitor</th><th>Current page</th><th>Source</th><th>Location</th><th>Device</th><th class="num">Active</th></tr></thead>
  <tbody data-live-sessions>
  <?php foreach ($live['sessions'] as $s): ?>
    <tr><td><a href="<?= h(admin_url('sessions/' . (int) $s['id'])) ?>"><?= h($s['label'] ?: '#' . $s['visitor_id']) ?></a><?= $s['is_returning'] ? ' <span class="badge b-violet">returning</span>' : '' ?></td>
    <td class="mono"><?= h($s['exit_path']) ?></td><td><?= h($s['source'] ?: channel_label($s['channel'])) ?></td><td><?= h(place($s)) ?></td>
    <td><?= h($s['device_type'] . ' · ' . ($s['browser'] ?? '?')) ?></td><td class="num"><?= fmt_dur($s['active_seconds']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$live['sessions']): ?><tr><td colspan="6" class="empty">Nobody on the site right now.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>
  <?= card_open('Activity in the last 30 minutes') ?>
  <ul class="feed" data-live-events>
  <?php foreach ($live['events'] as $e): ?>
    <li><span class="mono muted"><?= h(substr($e['created_at'], 11)) ?></span> <?= event_badge($e['type']) ?> <?= event_text($e) ?> <a class="muted small" href="<?= h(admin_url('sessions/' . (int) $e['session_id'])) ?>">session →</a></li>
  <?php endforeach; ?>
  <?php if (!$live['events']): ?><li class="empty">No recent activity.</li><?php endif; ?>
  </ul>
  <?= card_close() ?>
</div>
