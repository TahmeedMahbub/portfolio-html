<?php /** @var array $d domains data */ ?>
<?= pf_heading('domains', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="domains-grid"><?= pf_numbered_cards($d['items']) ?></div>
