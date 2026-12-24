<?php /** @var array $d why data (quote allows inline <em>, trusted content) */ ?>
<p class="section-label fade-up"><?= h($d['label']) ?></p>
<h2 class="section-title fade-up" id="why-h"><?= h($d['title']) ?></h2>
<blockquote class="philosophy-card fade-up" aria-label="Why I build">
  <span class="quote-mark" aria-hidden="true">"</span>
  <p class="philosophy-text"><?= $d['quote'] ?></p>
  <cite class="philosophy-cite"><?= h($d['cite']) ?></cite>
</blockquote>
