<?php
/**
 * Dashboard layout.
 * @var string $title  @var string $body  @var ?array $user  @var ?Filter $f  @var string $active
 */
$nav = [
    'overview'    => ['', 'Overview'],
    'live'        => ['live', 'Live'],
    'visitors'    => ['visitors', 'Visitors'],
    'sessions'    => ['sessions', 'Sessions'],
    'sources'     => ['sources', 'Sources'],
    'audience'    => ['audience', 'Audience'],
    'technology'  => ['technology', 'Technology'],
    'content'     => ['content', 'Content'],
    'engagement'  => ['engagement', 'Engagement'],
    'performance' => ['performance', 'Performance'],
    'events'      => ['events', 'Events'],
];
$showFilters = $user && $f instanceof Filter && !in_array($active, ['live', 'account', ''], true);
$flash = $flash ?? ($user ? flash_take() : null);
$site = (require APP_DIR . '/content/portfolio.php')['site']['name'];
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title><?= h($title) ?> · Analytics · <?= h($site) ?></title>
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230A0A0B'/%3E%3Ctext x='16' y='22' font-family='monospace' font-size='18' font-weight='700' text-anchor='middle' fill='%23338ced'%3EA%3C/text%3E%3C/svg%3E">
<link rel="stylesheet" href="<?= h(asset('assets/admin/admin.css')) ?>">
</head>
<body class="<?= $user ? 'is-auth' : 'is-guest' ?>" data-admin-base="<?= h(admin_url()) ?>">
<?php if ($user): ?>
<header class="topbar">
  <a class="brand" href="<?= h(admin_url()) ?>"><span class="brand-dot"></span>Analytics <span class="muted">· <?= h($site) ?></span></a>
  <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="mainnav">Menu</button>
  <nav id="mainnav" class="mainnav" aria-label="Dashboard">
    <?php foreach ($nav as $key => [$path, $label]): ?>
      <a href="<?= h($f instanceof Filter && $key !== 'live' ? filter_url($path, $f) : admin_url($path)) ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>><?= h($label) ?><?php if ($key === 'live'): ?> <span class="live-dot" aria-hidden="true"></span><?php endif; ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="userbox">
    <a href="<?= h(admin_url('account')) ?>"<?= $active === 'account' ? ' aria-current="page"' : '' ?>><?= h($user['username']) ?></a>
    <a href="/" target="_blank" rel="noopener">Site ↗</a>
    <form method="post" action="<?= h(admin_url('logout')) ?>"><?= csrf_field() ?><button type="submit" class="linklike">Sign out</button></form>
  </div>
</header>
<?php endif; ?>

<main class="wrap">
  <?php if ($flash): ?><div class="flash flash-<?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div><?php endif; ?>

  <?php if ($showFilters): ?>
  <form class="filters" method="get" action="<?= h(admin_url($nav[$active][0] ?? '')) ?>">
    <h1 class="page-title"><?= h($title) ?></h1>
    <div class="filter-controls">
      <label class="sr-only" for="range">Date range</label>
      <select id="range" name="range" data-autosubmit>
        <?php foreach (Filter::RANGES as $k => $label): ?>
          <option value="<?= h($k) ?>"<?= $f->range === $k ? ' selected' : '' ?>><?= h($label) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="custom-dates"<?= $f->range === 'custom' ? '' : ' hidden' ?>>
        <label class="sr-only" for="from">From</label><input type="date" id="from" name="from" value="<?= h($f->from) ?>" max="<?= h(date('Y-m-d')) ?>">
        <span class="muted">→</span>
        <label class="sr-only" for="to">To</label><input type="date" id="to" name="to" value="<?= h($f->to) ?>" max="<?= h(date('Y-m-d')) ?>">
      </span>
      <label class="check"><input type="checkbox" name="bots" value="1"<?= $f->bots ? ' checked' : '' ?> data-autosubmit> Include bots</label>
      <?php foreach ($f->dims as $k => $v): ?><input type="hidden" name="<?= h($k) ?>" value="<?= h($v) ?>"><?php endforeach; ?>
      <?php foreach (['q', 'type', 'name', 'sort', 'g'] as $keep): if (isset($_GET[$keep]) && is_string($_GET[$keep]) && $_GET[$keep] !== ''): ?><input type="hidden" name="<?= h($keep) ?>" value="<?= h($_GET[$keep]) ?>"><?php endif; endforeach; ?>
      <button type="submit" class="btn">Apply</button>
    </div>
    <p class="muted small period"><?= h($f->from) ?> → <?= h($f->to) ?> · <?= (int) $f->days() ?> day<?= $f->days() === 1 ? '' : 's' ?><?= $f->bots ? ' · bots included' : '' ?></p>
    <?php if ($f->dims): ?>
      <div class="chips" aria-label="Active filters">
        <?php foreach ($f->dims as $k => $v):
            $without = $f->dims; unset($without[$k]);
            $q = array_merge(['range' => $f->range], $f->range === 'custom' ? ['from' => $f->from, 'to' => $f->to] : [], $f->bots ? ['bots' => '1'] : [], $without);
        ?>
          <a class="chip" href="<?= h(admin_url($nav[$active][0] ?? '', $q)) ?>" title="Remove filter"><?= h(str_replace('_', ' ', $k)) ?>: <b><?= h($k === 'channel' ? channel_label($v) : $v) ?></b> ✕</a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </form>
  <?php elseif ($user): ?>
    <h1 class="page-title"><?= h($title) ?></h1>
  <?php endif; ?>

  <?= $body ?>
</main>
<div id="tooltip" class="tooltip" role="tooltip" hidden></div>
<script src="<?= h(asset('assets/admin/admin.js')) ?>"></script>
</body>
</html>
