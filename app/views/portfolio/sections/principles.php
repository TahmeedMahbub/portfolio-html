<?php /** @var array $d principles data */ ?>
<?= pf_heading('principles', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="domains-grid"><?= pf_numbered_cards($d['items']) ?></div>
