<?php /** @var array $d toolkit data */ ?>
<?= pf_heading('toolkit', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="toolkit-table fade-up" role="list" aria-label="Technology toolkit"><?php foreach ($d['groups'] as $g): ?><div class="toolkit-row" role="listitem"><span class="toolkit-cat"><?= h($g['label']) ?></span><div class="toolkit-tools"><?php foreach ($g['items'] as $t): ?><span class="tool-chip"><?= h($t) ?></span><?php endforeach; ?></div></div><?php endforeach; ?></div>
<p class="toolkit-note fade-up"><?= h($d['note']) ?></p>
