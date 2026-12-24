<?php
/** @var array $d projects data  @var array $content full content (for status meta) */
$statusMeta = $content['projectStatusMeta'];
?>
<?= pf_heading('projects', $d['label'], $d['title'], $d['description'] ?? null) ?>
<?php foreach ($d['items'] as $p):
    $meta = $statusMeta[$p['status']] ?? ['label' => $p['status'], 'badge' => 'badge-default'];
    $buttons = [];
    if (!empty($p['demoUrl'])) {
        $buttons[] = '<a href="' . h($p['demoUrl']) . '" class="project-btn project-btn-primary" aria-label="Live demo of ' . h($p['title']) . '" target="_blank">' . pf_icon('external') . ' Live Demo</a>';
    }
    if (!empty($p['downloadUrl'])) {
        $label = $p['downloadButtonName'] ?? 'Download';
        $buttons[] = '<a href="' . h($p['downloadUrl']) . '" class="project-btn" aria-label="' . h($label) . ' ' . h($p['title']) . '">' . pf_icon('download') . ' ' . h($label) . '</a>';
    }
?>
<article class="project-card fade-up" aria-label="Project: <?= h($p['title']) ?>">
  <div class="project-bar <?= h($p['status']) ?>"></div>
  <div class="project-body">
    <div class="project-header">
      <h3 class="project-title"><?= h($p['title']) ?></h3>
      <span class="badge <?= h($meta['badge']) ?>"><?= h($meta['label']) ?></span>
    </div>
    <div class="project-cols">
      <div><p class="project-field-label">Problem</p><p class="project-field-text"><?= h($p['problem']) ?></p></div>
      <div><p class="project-field-label">Solution</p><p class="project-field-text"><?= h($p['solution']) ?></p></div>
    </div>
    <div class="project-divider"></div>
    <div class="project-bottom">
      <div class="project-bottom-left">
        <div class="stack-chips"><?php foreach ($p['technologies'] as $t): ?><span class="stack-chip"><?= h($t) ?></span><?php endforeach; ?></div>
        <?php if ($buttons): ?><div class="project-actions"><?= implode('', $buttons) ?></div><?php endif; ?>
      </div>
      <div class="outcome-block"><p class="outcome-label">Outcome</p><p class="outcome-text"><?= h($p['outcome']) ?></p></div>
    </div>
  </div>
</article>
<?php endforeach; ?>
