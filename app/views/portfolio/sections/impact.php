<?php /** @var array $d impact data (quote.text allows inline <em>, trusted content) */ ?>
<?= pf_heading('impact', $d['label'], $d['title'], $d['description'] ?? null) ?>
<div class="impact-metrics"><?php foreach ($d['metrics'] as $m): ?><div class="metric-card fade-up"><p class="metric-value"<?= !empty($m['ariaLabel']) ? ' aria-label="' . h($m['ariaLabel']) . '"' : '' ?>><?= h($m['value']) ?></p><p class="metric-label"><?= h($m['title']) ?></p><p class="metric-desc"><?= h($m['description']) ?></p></div><?php endforeach; ?></div>
<blockquote class="philosophy-card fade-up" aria-label="Design philosophy">
  <span class="quote-mark" aria-hidden="true">"</span>
  <p class="philosophy-text"><?= $d['quote']['text'] ?></p>
  <cite class="philosophy-cite"><?= h($d['quote']['cite']) ?></cite>
</blockquote>
