<?php /** @var array $d contact data */ ?>
<?= pf_heading('contact', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="help-block fade-up">
  <p class="help-q"><?= h($d['help']['question']) ?></p>
  <div class="help-chips"><?php foreach ($d['help']['chips'] as $c): ?><span class="tool-chip"><?= h($c) ?></span><?php endforeach; ?></div>
</div>
<div class="contact-links">
<?php foreach ($d['channels'] as $c): ?>
  <a href="<?= h($c['href']) ?>"<?= !empty($c['external']) ? ' target="_blank" rel="noopener noreferrer"' : '' ?> class="contact-link fade-up">
    <div><p class="cl-label"><?= h($c['label']) ?></p><p class="cl-value"><?= h($c['value']) ?></p></div>
    <div class="cl-meta"><p class="cl-desc"><?= h($c['desc']) ?></p><p class="cl-arrow">→</p></div>
  </a>
<?php endforeach; ?>
</div>
<p class="contact-note fade-up"><?= h($d['note']) ?><?php if (config_bool('PRIVACY_LINK', false)): ?> <a href="/privacy" class="privacy-link">Privacy</a><?php endif; ?></p>
