<?php /** @var bool $hasAdmins @var array $pending @var ?string $error @var ?string $done @var bool $tokenConfigured */ ?>
<div class="auth-box wide">
  <h1><span class="brand-dot"></span> <?= $hasAdmins ? 'Database migrations' : 'First-time setup' ?></h1>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <?php if ($done): ?><div class="flash flash-success" role="status"><?= h($done) ?></div><?php endif; ?>
  <p class="muted">Pending migrations: <?= $pending ? h(implode(', ', $pending)) : 'none' ?></p>
  <?php if (!$hasAdmins): ?>
    <?php if (!$tokenConfigured): ?>
      <div class="flash flash-error">Setup is locked. Add <code>SETUP_TOKEN</code> (16+ random characters) to <code>.env</code>, then reload this page.</div>
    <?php else: ?>
      <p>This creates the database tables and the first dashboard account. It only works while no account exists.</p>
      <form method="post" action="<?= h(admin_url('setup')) ?>" class="stack">
        <?= csrf_field() ?>
        <label>Setup token (from <code>.env</code>) <input type="password" name="token" required autocomplete="off"></label>
        <label>Username <input type="text" name="username" required pattern="[A-Za-z0-9._\-]{3,64}" autocomplete="username" value="<?= h($_POST['username'] ?? '') ?>"></label>
        <label>Password (12+ characters) <input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
        <label>Repeat password <input type="password" name="password_confirm" required minlength="12" autocomplete="new-password"></label>
        <button type="submit" class="btn btn-primary">Create tables &amp; account</button>
      </form>
      <p class="muted small">Afterwards, remove <code>SETUP_TOKEN</code> from <code>.env</code>.</p>
    <?php endif; ?>
  <?php else: ?>
    <form method="post" action="<?= h(admin_url('setup')) ?>"><?= csrf_field() ?><button type="submit" class="btn btn-primary"<?= $pending ? '' : ' disabled' ?>>Apply pending migrations</button></form>
    <p><a href="<?= h(admin_url('account')) ?>">← Settings</a></p>
  <?php endif; ?>
</div>
