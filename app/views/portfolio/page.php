<?php
/**
 * Public portfolio page (server-rendered).
 * @var array $content  app/content/portfolio.php
 * @var array $tracking tracker settings for analytics.js
 */
$site = $content['site'];
$seo = $content['seo'];
$canonical = app_url('/');
$ogImage = app_url($seo['ogImage']);
$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Person',
            '@id' => $canonical . '#person',
            'name' => $site['name'],
            'jobTitle' => $content['overview']['role'],
            'description' => 'Software Engineer specializing in business automation, internal tools, and SaaS products that solve real business problems.',
            'url' => $canonical,
            'email' => 'mailto:' . $seo['email'],
            'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Dhaka', 'addressCountry' => 'BD'],
            'knowsAbout' => $seo['knowsAbout'],
            'sameAs' => $seo['sameAs'],
        ],
        [
            '@type' => 'WebSite',
            '@id' => $canonical . '#website',
            'name' => $site['name'] . ' — Portfolio',
            'description' => 'Portfolio of ' . $site['name'] . ', ' . $content['overview']['role'] . '.',
            'url' => $canonical,
            'inLanguage' => 'en',
            'author' => ['@id' => $canonical . '#person'],
        ],
        [
            '@type' => 'ProfilePage',
            '@id' => $canonical . '#profilepage',
            'url' => $canonical,
            'name' => $seo['title'],
            'isPartOf' => ['@id' => $canonical . '#website'],
            'about' => ['@id' => $canonical . '#person'],
        ],
    ],
];
$navIds = array_map(static function ($n) { return $n['id']; }, $content['navItems']);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<!-- Primary meta -->
<title><?= h($seo['title']) ?></title>
<meta name="description" content="<?= h($seo['description']) ?>">
<meta name="keywords" content="<?= h($seo['keywords']) ?>">
<meta name="author" content="<?= h($seo['author']) ?>">
<meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
<meta name="theme-color" content="<?= h($seo['themeColor']) ?>">
<link rel="canonical" href="<?= h($canonical) ?>">

<!-- Open Graph (Facebook, LinkedIn, etc.) -->
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= h($site['name']) ?>">
<meta property="og:title" content="<?= h($seo['title']) ?>">
<meta property="og:description" content="<?= h($seo['ogDescription']) ?>">
<meta property="og:url" content="<?= h($canonical) ?>">
<meta property="og:image" content="<?= h($ogImage) ?>">
<meta property="og:image:alt" content="<?= h($seo['title']) ?>">
<meta property="og:locale" content="en_US">

<!-- Twitter / X card -->
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= h($seo['title']) ?>">
<meta name="twitter:description" content="<?= h($seo['ogDescription']) ?>">
<meta name="twitter:image" content="<?= h($ogImage) ?>">
<meta name="twitter:image:alt" content="<?= h($seo['title']) ?>">

<!-- Inline SVG favicon (no extra file / no 404) -->
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230A0A0B'/%3E%3Ctext x='16' y='22' font-family='monospace' font-size='18' font-weight='700' text-anchor='middle' fill='%23cfdaff'%3ET%3C/text%3E%3C/svg%3E">

<!-- Structured data (schema.org) -->
<script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG) ?></script>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('assets/css/style.css')) ?>">
<!-- Content is server-rendered; without JS, show the fade-in elements immediately. -->
<noscript><style>.fade-up{opacity:1;transform:none}</style></noscript>
</head>
<body data-nav="<?= h(implode(',', $navIds)) ?>" data-tz="<?= h($site['status']['timeZone']) ?>" data-tz-suffix="<?= h($site['status']['timeSuffix']) ?>">

<!-- STATUS BAR -->
<div id="status-bar" role="banner">
  <div class="sb-inner">
    <span class="sb-name"><?= h($site['name']) ?></span>
    <span class="sb-time" id="dhaka-time" aria-label="Current time in Dhaka"></span>
    <?= pf_status_dot($site['status']['label']) ?>
  </div>
</div>

<!-- SIDEBAR -->
<nav id="sidebar" aria-label="Portfolio navigation">
  <div>
    <p class="nav-label">Navigation</p>
    <div class="nav-wrap">
      <span class="nav-glass" aria-hidden="true"><span class="nav-glass-reflection"></span></span>
      <ul class="nav-list"><?php foreach ($content['navItems'] as $n): ?><li class="nav-item"><a href="#<?= h($n['id']) ?>" data-section="<?= h($n['id']) ?>"><?= h($n['label']) ?></a></li><?php endforeach; ?></ul>
    </div>
  </div>
  <a href="<?= h($site['cta']['href']) ?>" class="sidebar-cta"><?= h($site['cta']['label']) ?></a>
</nav>

<!-- MAIN -->
<main id="main" tabindex="-1">
  <a href="#overview" class="skip-link">Skip to content</a>
  <div class="content">
<?php foreach ($content['sections'] as $sectionId): ?>
    <section <?= pf_section_attrs($sectionId) ?>>
<?php
    $d = $content[$sectionId];
    include APP_DIR . '/views/portfolio/sections/' . $sectionId . '.php';
?>
    </section>
<?php endforeach; ?>
  </div>
</main>

<!-- MOBILE NAV -->
<nav id="mobile-nav" aria-label="Mobile navigation">
  <div class="mobile-nav-inner"><?php foreach ($content['mobileNavItems'] as $n): ?><button class="mobile-nav-btn" data-section="<?= h($n['id']) ?>" aria-label="<?= h($n['label']) ?>"><?= h($n['label']) ?><div class="mobile-nav-indicator"></div></button><?php endforeach; ?></div>
</nav>

<!-- Behaviour (order matters: helpers first, app.js last) -->
<script src="<?= h(asset('assets/js/animations.js')) ?>"></script>
<script src="<?= h(asset('assets/js/navigation.js')) ?>"></script>
<script src="<?= h(asset('assets/js/scrollspy.js')) ?>"></script>
<script src="<?= h(asset('assets/js/app.js')) ?>"></script>
<?php if ($tracking['enabled']): ?>
<!-- Visitor analytics (first-party, same origin) -->
<script src="<?= h(asset('assets/js/analytics.js')) ?>"
        data-endpoint="<?= h($tracking['endpoint']) ?>"
        data-consent="<?= h($tracking['consent']) ?>"
        data-dnt="<?= $tracking['respect_dnt'] ? '1' : '0' ?>"
        data-timeout="<?= (int) $tracking['timeout'] ?>"
        data-privacy-url="/privacy"></script>
<?php endif; ?>
</body>
</html>
