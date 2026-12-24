<?php /** @var array $d building data  @var array $content */ ?>
<?= pf_heading('building', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="roadmap-grid">
<?php foreach ($d['columns'] as $col):
    $colItems = array_values(array_filter($d['items'], static function ($it) use ($col) { return $it['status'] === $col['status']; }));
?>
  <div>
    <div class="roadmap-col-header fade-up"><div class="col-dot <?= h($col['dot']) ?>"></div><span class="col-title"><?= h($col['label']) ?></span><span class="col-count"><?= count($colItems) ?></span></div>
    <?php foreach ($colItems as $it): $variant = $content['categoryBadge'][$it['category']] ?? 'badge-default'; ?>
    <div class="roadmap-card fade-up">
      <div><span class="badge <?= h($variant) ?>"><?= h($it['category']) ?></span></div>
      <h3 class="roadmap-card-title"><?= h($it['title']) ?></h3>
      <p class="roadmap-card-desc"><?= h($it['description']) ?></p>
    </div>
    <?php endforeach; ?>
  </div>
<?php endforeach; ?>
</div>
