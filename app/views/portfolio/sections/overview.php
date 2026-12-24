<?php /** @var array $d overview data */ ?>
<div class="overview-grid">
  <div>
    <div class="overview-tag-row fade-up">
      <span class="overview-tag"><?= h($d['tag']) ?></span>
      <div class="overview-divider"></div>
      <?= pf_status_dot($d['statusLabel']) ?>
    </div>
    <h1 class="hero-name fade-up"><?= h($d['name']) ?></h1>
    <p class="hero-role fade-up"><?= h($d['role']) ?></p>
    <p class="hero-philosophy fade-up"><?= h($d['philosophy']) ?></p>
    <div class="quick-stats fade-up"><?php foreach ($d['stats'] as $s): ?><div class="stat-chip"><span class="stat-value"><?= h($s['value']) ?></span><span class="stat-label"><?= h($s['label']) ?></span></div><?php endforeach; ?></div>
  </div>
  <div class="config-card fade-up">
    <div class="config-header">
      <div class="config-dot"></div>
      <div class="config-dot"></div>
      <div class="config-dot"></div>
      <span class="config-filename"><?= h($d['config']['filename']) ?></span>
    </div>
    <div class="config-body"><?php foreach ($d['config']['lines'] as $l): ?><div class="config-line"><span class="config-key"><?= h($l['key']) ?></span><span class="config-arrow">→</span><span class="config-val"><?= h($l['value']) ?></span></div><?php endforeach; ?></div>
    <div class="config-footer"><?php foreach ($d['config']['badges'] as $b): ?><span class="badge badge-default"><?= h($b) ?></span><?php endforeach; ?></div>
  </div>
</div>
