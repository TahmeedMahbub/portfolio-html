<?php /** @var Filter $f @var array $list @var ?string $search @var string $sort @var array $frequency */ ?>
<form class="searchbar" method="get" action="<?= h(admin_url('visitors')) ?>">
  <?php foreach ($f->query() as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
  <label class="sr-only" for="q">Search visitors</label>
  <input type="search" id="q" name="q" value="<?= h($search) ?>" placeholder="Search label, city, country or visitor key">
  <label class="sr-only" for="sort">Sort</label>
  <select name="sort" id="sort" data-autosubmit>
    <?php foreach (['last' => 'Most recent', 'sessions' => 'Most visits', 'active' => 'Most active time', 'first' => 'Newest visitors'] as $k => $label): ?>
      <option value="<?= h($k) ?>"<?= $sort === $k ? ' selected' : '' ?>><?= h($label) ?></option>
    <?php endforeach; ?>
  </select>
  <button class="btn" type="submit">Search</button>
</form>
<div class="grid">
<div class="card span-2">
<div class="table-scroll">
<table class="data">
  <thead><tr><th>Visitor</th><th>Last visit in period</th><th>Location</th><th>Device</th><th>First source</th><th class="num">Visits (period / total)</th><th class="num">Pageviews</th><th class="num">Active time</th></tr></thead>
  <tbody>
  <?php foreach ($list['rows'] as $v): ?>
    <tr>
      <td><a href="<?= h(admin_url('visitors/' . (int) $v['id'])) ?>"><?= h($v['label'] ?: '#' . $v['id']) ?></a><?= $v['is_bot'] ? ' <span class="badge b-red">bot</span>' : '' ?><br><span class="muted small">since <?= h(date('j M Y', strtotime($v['first_seen']))) ?></span></td>
      <td><?= h(date('j M, H:i', strtotime($v['last_in_range']))) ?><br><span class="muted small"><?= h(rel_time($v['last_seen'])) ?></span></td>
      <td><?= h(place(['city' => $v['last_city'], 'country' => $v['last_country'], 'country_code' => $v['last_country_code']])) ?></td>
      <td><?= h(ucfirst((string) $v['last_device_type'])) ?><br><span class="muted small"><?= h(trim($v['last_browser'] . ' · ' . $v['last_os'], ' ·')) ?></span></td>
      <td><?= h(channel_label($v['first_channel'])) ?><br><span class="muted small"><?= h($v['first_source'] ?? '') ?></span></td>
      <td class="num"><?= fmt_int($v['sessions']) ?> / <?= fmt_int($v['session_count']) ?></td>
      <td class="num"><?= fmt_int($v['pageviews']) ?></td>
      <td class="num"><?= fmt_dur($v['active']) ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$list['rows']): ?><tr><td colspan="8" class="empty">No visitors match.</td></tr><?php endif; ?>
  </tbody>
</table>
</div>
<?= pagination($list, $f, 'visitors', ['q' => $search, 'sort' => $sort]) ?>
</div>
<?= card_open('Visit frequency', 'Lifetime visits of the visitors seen in this period') ?>
<?= chart_bars(array_map(static function ($r) { return ['label' => $r['label'], 'value' => $r['visitors']]; }, $frequency), 'Visitors') ?>
<?= card_close() ?>
</div>
