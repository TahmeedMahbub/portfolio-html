<?php
/**
 * Privacy notice: documents exactly what the analytics collect.
 * @var array $content
 * @var array $tracking
 */
$site = $content['site'];
$ipMode = strtolower((string) config('TRACKING_IP_MODE', 'full'));
$retention = config_int('DATA_RETENTION_DAYS', 730);
$geo = strtolower((string) config('GEO_PROVIDER', 'ip-api'));
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Privacy — <?= h($site['name']) ?></title>
<meta name="description" content="What visitor data this site collects and how to opt out.">
<meta name="robots" content="noindex, follow">
<link rel="canonical" href="<?= h(app_url('/privacy')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@300;400;500;600&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= h(asset('assets/css/style.css')) ?>">
<style>
  .privacy{max-width:760px;margin:0 auto;padding:4rem 1.5rem 6rem}
  .privacy h2{font-size:1.1rem;margin:2.2rem 0 .6rem;color:var(--text-primary)}
  .privacy p,.privacy li{color:var(--text-tertiary);line-height:1.7;font-size:.95rem}
  .privacy ul{padding-left:1.2rem;margin:.4rem 0}
  .privacy a{color:var(--accent)}
  .privacy .actions{display:flex;gap:.75rem;flex-wrap:wrap;margin-top:1rem}
  .privacy button{cursor:pointer;font:inherit;border-radius:8px;padding:.5rem 1rem;border:1px solid var(--border-strong);background:transparent;color:var(--text-primary)}
  .privacy #pf-status{font-family:var(--font-mono);font-size:.85rem}
</style>
</head>
<body>
<main id="main" style="margin:0">
  <div class="privacy">
    <p class="section-label"><a href="/">← <?= h($site['name']) ?></a></p>
    <h1 class="section-title">Privacy &amp; analytics</h1>
    <p>This site uses its own first-party analytics, hosted on this same server, to understand which work visitors find useful.
       There are no advertising trackers, no third-party analytics and no cookies. Data is never sold or shared.</p>

    <h2>What is collected</h2>
    <ul>
      <li><strong>A random visitor ID</strong> stored in your browser's localStorage, so repeat visits can be counted. It is not derived from your device.</li>
      <li><strong>Visit details:</strong> pages viewed, referring site, campaign (UTM) parameters, time on page, active time and scroll depth.</li>
      <li><strong>Interactions:</strong> time each section and project is visible, clicks on links and buttons, copied text (first 300 characters), and JavaScript errors.</li>
      <li><strong>Browser &amp; device:</strong> browser, operating system, device type and model, screen and window size, language, time zone, connection type, and colour-scheme / reduced-motion preference.</li>
      <li><strong>Page performance:</strong> load timings and Core Web Vitals.</li>
      <li><strong>Network:</strong>
        <?php if ($ipMode === 'none'): ?>your IP address is not stored.
        <?php elseif ($ipMode === 'masked'): ?>your IP address with the last part removed.
        <?php else: ?>your IP address.<?php endif; ?>
        <?php if ($geo !== 'none'): ?>It is used once to look up an approximate location (country, region, city) and network provider through <?= h($geo === 'ipinfo' ? 'ipinfo.io' : ($geo === 'ipwhois' ? 'ipwho.is' : 'ip-api.com')) ?>.<?php endif; ?></li>
    </ul>
    <p>No fingerprinting techniques (canvas, WebGL/GPU, fonts, audio) are used.</p>

    <h2>Retention</h2>
    <p>Analytics records are deleted automatically after <?= (int) $retention ?> days. Only the site owner can view them, behind a password-protected dashboard.</p>

    <h2>Your choices</h2>
    <ul>
      <?php if ($tracking['respect_dnt']): ?><li>Browsers sending <em>Do Not Track</em> or <em>Global Privacy Control</em> are not tracked.</li><?php endif; ?>
      <li>You can switch analytics off for this browser below. To ask for your data to be deleted, email <a href="mailto:<?= h($content['seo']['email']) ?>"><?= h($content['seo']['email']) ?></a>.</li>
    </ul>
    <div class="actions">
      <button type="button" id="pf-optout">Turn off analytics in this browser</button>
      <button type="button" id="pf-optin">Turn analytics back on</button>
    </div>
    <p id="pf-status" aria-live="polite"></p>
  </div>
</main>
<script src="<?= h(asset('assets/js/privacy.js')) ?>"></script>
</body>
</html>
