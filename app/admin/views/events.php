<?php /** @var Filter $f @var array $types @var array $list @var ?string $type @var ?string $name */ ?>
<form class="searchbar" method="get" action="<?= h(admin_url('events')) ?>">
  <?php foreach ($f->query() as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
  <label class="sr-only" for="type">Event type</label>
  <select name="type" id="type" data-autosubmit>
    <option value="">All types</option>
    <?php foreach ($types as $t): ?><option value="<?= h($t['type']) ?>"<?= $type === $t['type'] ? ' selected' : '' ?>><?= h($t['type']) ?> (<?= fmt_int($t['total']) ?>)</option><?php endforeach; ?>
  </select>
  <label class="sr-only" for="name">Event name</label>
  <input type="text" id="name" name="name" value="<?= h($name) ?>" placeholder="Exact name, e.g. projects or email">
  <button class="btn" type="submit">Filter</button>
  <a class="btn" href="<?= h(filter_url('export/events.csv', $f)) ?>">Export CSV</a>
</form>
<div class="card">
<div class="table-scroll">
<table class="data">
  <thead><tr><th>Time</th><th>Event</th><th>Page</th><th>Location</th><th>Session</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $e): ?>
    <tr><td class="nowrap"><?= h(date('j M, H:i:s', strtotime($e['created_at']))) ?></td>
    <td><?= event_badge($e['type']) ?> <?= event_text($e) ?></td><td class="mono"><?= h($e['path']) ?></td>
    <td><?= h(trim(($e['city'] ?? '') . ' ' . ($e['country_code'] ?? ''))) ?> <span class="muted small"><?= h($e['device_type']) ?></span></td>
    <td><a href="<?= h(admin_url('sessions/' . (int) $e['session_id'])) ?>">#<?= (int) $e['session_id'] ?></a></td></tr>
  <?php endforeach; ?>
  <?php if (!$list['rows']): ?><tr><td colspan="5" class="empty">No events match.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= pagination($list, $f, 'events', ['type' => $type, 'name' => $name]) ?>
</div>
