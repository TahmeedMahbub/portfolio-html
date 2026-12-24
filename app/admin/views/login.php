<?php /** @var ?string $error @var ?array $flash @var string $next */ ?>
<div class="auth-box">
  <h1><span class="brand-dot"></span> Analytics</h1>
  <p class="muted">Sign in to view visitor analytics.</p>
  <?php if (!empty($flash)): ?><div class="flash flash-<?= h($flash['type']) ?>" role="status"><?= h($flash['message']) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="flash flash-error" role="alert"><?= h($error) ?></div><?php endif; ?>
  <form method="post" action="<?= h(admin_url('login')) ?>" class="stack">
    <?= csrf_field() ?>
    <input type="hidden" name="next" value="<?= h($next) ?>">
    <label>Username <input type="text" name="username" autocomplete="username" required autofocus maxlength="64" value="<?= h($_POST['username'] ?? '') ?>"></label>
    <label>Password <input type="password" name="password" autocomplete="current-password" required maxlength="1024"></label>
    <button type="submit" class="btn btn-primary">Sign in</button>
  </form>
</div>
