// =============================================================
// app.js — Entry point (classic script, no bundler needed).
// The page content is rendered server-side by PHP
// (app/views/portfolio). This file only wires up behaviour.
// Loads AFTER animations.js, navigation.js and scrollspy.js.
//
// Settings come from data attributes on <body>:
//   data-nav        comma-separated section ids (scrollspy order)
//   data-tz         IANA time zone for the status-bar clock
//   data-tz-suffix  label shown after the time
// =============================================================

function init() {
  const ds = document.body.dataset;

  initClock({ timeZone: ds.tz || 'Asia/Dhaka', timeSuffix: ds.tzSuffix || '' });
  initFadeUp();

  const nav = initNavigation();
  const sectionIds = (ds.nav || '').split(',').filter(Boolean);
  initScrollspy(sectionIds, nav.setActive);

  // Set the initial active section + place the glass selector.
  if (sectionIds.length) nav.setActive(sectionIds[0]);
  nav.positionActiveGlass();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', init);
} else {
  init();
}
