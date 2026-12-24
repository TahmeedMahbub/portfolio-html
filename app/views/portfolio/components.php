<?php
/**
 * Reusable view components for the public portfolio.
 * Markup mirrors the former js/renderer.js output exactly, so style.css and
 * the behaviour scripts work unchanged.
 */

declare(strict_types=1);

/** Standard section heading block (label + title + optional description). */
function pf_heading(string $id, string $label, string $title, ?string $description = null): string
{
    return '<p class="section-label fade-up">' . h($label) . '</p>'
        . '<h2 class="section-title fade-up" id="' . h($id) . '-h">' . h($title) . '</h2>'
        . ($description ? '<p class="section-desc fade-up">' . h($description) . '</p>' : '');
}

/** "Available" status pill (status bar + overview). */
function pf_status_dot(string $label): string
{
    return '<div class="status-dot-wrap" role="status" aria-label="' . h($label) . '">'
        . '<div class="dot-pulse"></div>'
        . '<span class="status-label">' . h($label) . '</span>'
        . '</div>';
}

/** Card grid shared by "What I Build" and "Principles". */
function pf_numbered_cards(array $items): string
{
    $html = '';
    foreach ($items as $it) {
        $html .= '<div class="domain-card fade-up"><span class="domain-num">' . h($it['number']) . '</span>'
            . '<h3 class="domain-title">' . h($it['title']) . '</h3>'
            . '<p class="domain-desc">' . h($it['description']) . '</p><div class="domain-corner"></div></div>';
    }
    return $html;
}

/** Inline SVG icons for project buttons. */
function pf_icon(string $name): string
{
    $icons = [
        'external' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>',
        'download' => '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
    ];
    return $icons[$name] ?? '';
}

/**
 * Attributes for each section container (as they were in index.html).
 * @return string
 */
function pf_section_attrs(string $id): string
{
    if ($id === 'overview') {
        return 'id="overview" class="grid-bg" aria-label="Overview"';
    }
    $attrs = 'id="' . h($id) . '" aria-labelledby="' . h($id) . '-h"';
    if ($id === 'contact') {
        $attrs .= ' style="padding-bottom:6rem"';
    }
    return $attrs;
}
