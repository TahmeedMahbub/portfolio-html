<?php /** @var array $v */ ?>
<p class="crumbs"><a href="<?= h(admin_url('visitors')) ?>">← Visitors</a></p>
<div class="tiles">
  <?= stat_tile('Visits', fmt_int($v['session_count'])) ?>
  <?= stat_tile('Pageviews', fmt_int($v['pageview_count'])) ?>
  <?= stat_tile('Total active time', fmt_dur($v['total_active_seconds'])) ?>
  <?= stat_tile('First seen', date('j M Y', strtotime($v['first_seen']))) ?>
  <?= stat_tile('Last seen', rel_time($v['last_seen'])) ?>
  <?= stat_tile('First source', channel_label($v['first_channel']) . ($v['first_source'] ? ' · ' . $v['first_source'] : '')) ?>
</div>

<div class="grid">
  <?= card_open('Label', 'A private note, e.g. who you think this is. Visible only here.') ?>
  <form method="post" action="<?= h(admin_url('visitors/' . (int) $v['id'] . '/label')) ?>" class="inline-form">
    <?= csrf_field() ?>
    <label class="sr-only" for="label">Label</label>
    <input type="text" id="label" name="label" maxlength="191" value="<?= h($v['label']) ?>" placeholder="e.g. Recruiter from LinkedIn">
    <button class="btn" type="submit">Save</button>
  </form>
  <p class="muted small">Visitor key <span class="mono"><?= h($v['visitor_key']) ?></span><?= $v['first_referrer'] ? ' · first referrer <span class="mono break-all">' . h($v['first_referrer']) . '</span>' : '' ?></p>
  <?= card_close() ?>

  <?= card_open('Interest across all visits', 'Time each section and project was on screen') ?>
  <?= chart_bars(array_map(static function ($r) { return ['label' => ($r['type'] === 'project' ? 'Project: ' : '') . $r['name'], 'value' => $r['seconds'], 'r' => $r]; }, $v['dwell']), 'Time', 'fmt_dur', null, static function ($row) { return $row === null ? 'Visits' : fmt_int($row['r']['sessions']); }) ?>
  <?= card_close() ?>
</div>

<?= card_open('Visit history', count($v['sessions']) . ' visits') ?>
<div class="table-scroll">
<table class="data">
  <thead><tr><th>#</th><th>Started</th><th>Source</th><th>Location / IP</th><th>Device</th><th class="num">Pages</th><th class="num">Active</th><th class="num">Scroll</th></tr></thead>
  <tbody>
  <?php foreach ($v['sessions'] as $s): ?>
    <tr>
      <td><a href="<?= h(admin_url('sessions/' . (int) $s['id'])) ?>">Visit <?= (int) $s['visit_number'] ?></a><?= $s['engaged'] ? '' : ' <span class="badge b-grey">bounce</span>' ?></td>
      <td><?= h($s['started_at']) ?></td>
      <td><?= h(channel_label($s['channel'])) ?><br><span class="muted small"><?= h(implode(' · ', array_filter([$s['source'], $s['utm_campaign']]))) ?></span></td>
      <td><?= h(place($s)) ?><br><span class="muted small mono"><?= h($s['ip'] ?? '') ?></span> <span class="muted small"><?= h($s['isp'] ?? '') ?></span></td>
      <td><?= h(implode(' · ', array_filter([ucfirst($s['device_type']), $s['device_model'], $s['browser'], $s['os']]))) ?></td>
      <td class="num"><?= (int) $s['pageview_count'] ?></td>
      <td class="num"><?= fmt_dur($s['active_seconds']) ?></td>
      <td class="num"><?= (int) $s['max_scroll'] ?>%</td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?= card_close() ?>

<div class="grid">
  <?= card_open('Journey', 'Interactions across all visits, newest first (last 300)') ?>
  <ol class="timeline">
  <?php $lastSession = null; foreach ($v['journey'] as $e): ?>
    <?php if ($e['session_id'] !== $lastSession): $lastSession = $e['session_id']; ?>
      <li class="tl-session"><a href="<?= h(admin_url('sessions/' . (int) $e['session_id'])) ?>">Visit on <?= h(date('j M Y', strtotime($e['created_at']))) ?></a></li>
    <?php endif; ?>
    <li><span class="mono muted"><?= h(substr($e['created_at'], 11)) ?></span> <?= event_badge($e['type']) ?> <?= event_text($e) ?></li>
  <?php endforeach; ?>
  <?php if (!$v['journey']): ?><li class="empty">No clicks or other interactions recorded.</li><?php endif; ?>
  </ol>
  <?= card_close() ?>

  <?= card_open('Networks used') ?>
  <table class="data"><thead><tr><th>IP</th><th>Location</th><th>ISP</th><th class="num">Visits</th></tr></thead><tbody>
  <?php foreach ($v['ips'] as $ip): ?><tr><td class="mono"><?= h($ip['ip']) ?></td><td><?= h(trim(($ip['city'] ?? '') . ', ' . ($ip['country'] ?? ''), ', ')) ?></td><td><?= h($ip['isp']) ?></td><td class="num"><?= (int) $ip['sessions'] ?></td></tr><?php endforeach; ?>
  <?php if (!$v['ips']): ?><tr><td colspan="4" class="empty">No IP addresses stored.</td></tr><?php endif; ?>
  </tbody></table>
  <?= card_close() ?>
</div>

<form method="post" action="<?= h(admin_url('visitors/' . (int) $v['id'] . '/delete')) ?>" class="danger-zone" data-confirm="Permanently delete this visitor and ALL of their visits and events? (Use for data-deletion requests.)">
  <?= csrf_field() ?><button class="btn btn-danger" type="submit">Delete visitor and all data</button>
</form>
