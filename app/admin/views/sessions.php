<?php /** @var Filter $f @var array $list @var ?string $search */ ?>
<form class="searchbar" method="get" action="<?= h(admin_url('sessions')) ?>">
  <?php foreach ($f->query() as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
  <label class="sr-only" for="q">Search sessions</label>
  <input type="search" id="q" name="q" value="<?= h($search) ?>" placeholder="Search IP, city, ISP, visitor label or key">
  <button class="btn" type="submit">Search</button>
  <a class="btn" href="<?= h(filter_url('export/sessions.csv', $f)) ?>">Export CSV</a>
</form>
<div class="card">
<div class="table-scroll">
<table class="data">
  <thead><tr><th>Started</th><th>Visitor</th><th>Source</th><th>Location</th><th>Device</th><th>Landing</th><th class="num">Pages</th><th class="num">Active</th><th class="num">Duration</th><th class="num">Scroll</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $s): ?>
    <tr>
      <td><a href="<?= h(admin_url('sessions/' . (int) $s['id'])) ?>"><?= h(date('j M, H:i', strtotime($s['started_at']))) ?></a><br><span class="muted small"><?= h(rel_time($s['started_at'])) ?></span></td>
      <td><a href="<?= h(admin_url('visitors/' . (int) $s['visitor_id'])) ?>"><?= h($s['label'] ?: '#' . $s['visitor_id']) ?></a><br><span class="muted small">visit <?= (int) $s['visit_number'] ?></span></td>
      <td><?= drill($f, 'channel', $s['channel'], channel_label($s['channel'])) ?><br><span class="muted small"><?= h($s['source'] ?? '') ?></span></td>
      <td><?= h(place($s)) ?><br><span class="muted small mono"><?= h($s['ip'] ?? '') ?></span></td>
      <td><?= h(ucfirst($s['device_type'])) ?><br><span class="muted small"><?= h(trim(($s['browser'] ?? '') . ' · ' . ($s['os'] ?? ''), ' ·')) ?></span></td>
      <td class="mono"><?= h($s['landing_path']) ?></td>
      <td class="num"><?= (int) $s['pageview_count'] ?></td>
      <td class="num"><?= fmt_dur($s['active_seconds']) ?></td>
      <td class="num"><?= fmt_dur($s['duration_seconds']) ?></td>
      <td class="num"><?= (int) $s['max_scroll'] ?>%</td>
      <td><?= $s['engaged'] ? '' : '<span class="badge b-grey" title="Bounce">bounce</span>' ?><?= $s['is_bot'] ? ' <span class="badge b-red">bot</span>' : '' ?><?= $s['ended_at'] === null && strtotime($s['last_activity_at']) > time() - 300 ? ' <span class="badge b-aqua">live</span>' : '' ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list['rows']): ?><tr><td colspan="11" class="empty">No sessions match.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= pagination($list, $f, 'sessions', ['q' => $search]) ?>
</div>
