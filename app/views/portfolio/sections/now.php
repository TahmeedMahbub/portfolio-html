<?php /** @var array $d now data */ ?>
<?= pf_heading('now', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="now-grid"><?php foreach ($d['items'] as $it): ?><div class="domain-card fade-up"><span class="now-card-label"><?= h($it['category']) ?></span><h3 class="domain-title"><?= h($it['title']) ?></h3><p class="domain-desc"><?= h($it['description']) ?></p><div class="domain-corner"></div></div><?php endforeach; ?></div>
