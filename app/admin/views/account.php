<?php /** @var ?string $error @var array $counts @var array $pending @var int $retention @var array $user */ ?>
<div class="grid">
  <?= card_open('Change password', 'Signing in again is required afterwards; other sessions are signed out.') ?>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post" action="<?= h(admin_url('account')) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
    <label>Repeat new password <input type="password" name="password_confirm" required minlength="12" autocomplete="new-password"></label>
    <button class="btn btn-primary" type="submit">Change password</button>
  </form>
  <p class="muted small">Signed in as <b><?= h($user['username']) ?></b>. Last sign-in <?= h($user['last_login_at'] ?? '—') ?> from <?= h($user['last_login_ip'] ?? '—') ?>.</p>
  <?= card_close() ?>

  <?= card_open('Stored data') ?>
  <dl class="facts">
    <dt>Visitors</dt><dd><?= fmt_int($counts['visitors']) ?></dd>
    <dt>Sessions</dt><dd><?= fmt_int($counts['sessions']) ?></dd>
    <dt>Pageviews</dt><dd><?= fmt_int($counts['pageviews']) ?></dd>
    <dt>Events</dt><dd><?= fmt_int($counts['events']) ?></dd>
    <dt>Oldest session</dt><dd><?= h($counts['first_at'] ?? '—') ?></dd>
    <dt>Retention</dt><dd><?= (int) $retention ?> days (DATA_RETENTION_DAYS)</dd>
    <dt>Geolocation</dt><dd><?= fmt_int($counts['geo_failed']) ?> failed · <?= fmt_int($counts['geo_pending']) ?> stuck pending</dd>
    <dt>Schema</dt><dd><?= $pending ? 'Pending migrations: ' . h(implode(', ', $pending)) . ' · <a href="' . h(admin_url('setup')) . '">apply</a>' : 'Up to date' ?></dd>
  </dl>
  <div class="actions">
    <form method="post" action="<?= h(admin_url('maintenance/prune')) ?>" data-confirm="Delete all analytics older than <?= (int) $retention ?> days?"><?= csrf_field() ?><button class="btn" type="submit">Apply retention now</button></form>
    <form method="post" action="<?= h(admin_url('maintenance/geo')) ?>"><?= csrf_field() ?><button class="btn" type="submit">Retry failed geolocation</button></form>
  </div>
  <p class="muted small">Both also run daily via <code>bin/maintenance.php</code> when the cron job is set up.</p>
  <?= card_close() ?>

  <?= card_open('Exclude your own visits') ?>
  <p>Signing in here marks this browser as yours, so your portfolio visits from it are no longer tracked. On other devices, open <a href="/?notrack" target="_blank" rel="noopener"><span class="mono"><?= h(app_url('/')) ?>?notrack</span></a> once (undo with <span class="mono">?track</span>).</p>
  <?= card_close() ?>
</div>
