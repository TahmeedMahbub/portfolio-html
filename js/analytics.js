// =============================================================
// analytics.js: visitor tracking → backend.hishabiz.com
//
// Collects: visit source (referrer / UTM / ?ref=), device & browser
// environment, time spent per section and per project card, link
// clicks (email, LinkedIn, GitHub, downloads, demos), copied text,
// scroll depth, active time and JS errors.
//
// Exclude your own visits: open the site once with ?notrack
// (undo with ?track).
// =============================================================
(function () {
  'use strict';

  var ENDPOINT = 'https://backend.hishabiz.com/collect.php';

  // ---- opt-out -------------------------------------------------
  try {
    if (/[?&]notrack\b/.test(location.search)) localStorage.setItem('pf_notrack', '1');
    if (/[?&]track\b/.test(location.search)) localStorage.removeItem('pf_notrack');
    if (localStorage.getItem('pf_notrack')) return;
  } catch (e) {}

  // ---- ids -----------------------------------------------------
  function rid() {
    return (
      Date.now().toString(36) +
      Math.random().toString(36).slice(2, 10) +
      Math.random().toString(36).slice(2, 8)
    ).replace(/[^a-z0-9]/gi, '');
  }
  function stored(key, make) {
    try {
      var v = localStorage.getItem(key);
      if (!v) { v = make(); localStorage.setItem(key, v); }
      return v;
    } catch (e) { return make(); }
  }

  var visitorKey = stored('pf_vid', rid);
  var sessionKey = rid();
  var visitNo = 1;
  try {
    visitNo = (parseInt(localStorage.getItem('pf_vno') || '0', 10) || 0) + 1;
    localStorage.setItem('pf_vno', String(visitNo));
  } catch (e) {}

  // ---- transport (text/plain → no CORS preflight) -------------
  function send(payload, useBeacon) {
    payload.s = sessionKey;
    var body = JSON.stringify(payload);
    if (useBeacon && navigator.sendBeacon) {
      try { if (navigator.sendBeacon(ENDPOINT, body)) return; } catch (e) {}
    }
    try {
      fetch(ENDPOINT, { method: 'POST', body: body, keepalive: true, credentials: 'omit' })
        .catch(function () {});
    } catch (e) {}
  }

  // ---- environment ---------------------------------------------
  function param(name) {
    try { return new URLSearchParams(location.search).get(name); } catch (e) { return null; }
  }
  function media(q) {
    try { return window.matchMedia(q).matches ? 1 : 0; } catch (e) { return null; }
  }
  function gpu() {
    try {
      var c = document.createElement('canvas');
      var gl = c.getContext('webgl') || c.getContext('experimental-webgl');
      if (!gl) return null;
      var ext = gl.getExtension('WEBGL_debug_renderer_info');
      return ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER);
    } catch (e) { return null; }
  }

  var nav = navigator;
  var scr = window.screen || {};
  var conn = nav.connection || nav.mozConnection || nav.webkitConnection || {};
  var tz = null;
  try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) {}

  var client = {
    language: nav.language,
    languages: (nav.languages || []).join(','),
    timezone: tz,
    tz_offset: -new Date().getTimezoneOffset(),
    screen_w: scr.width,
    screen_h: scr.height,
    avail_w: scr.availWidth,
    avail_h: scr.availHeight,
    viewport_w: window.innerWidth,
    viewport_h: window.innerHeight,
    dpr: window.devicePixelRatio,
    color_depth: scr.colorDepth,
    orientation: scr.orientation && scr.orientation.type,
    touch_points: nav.maxTouchPoints,
    cpu_cores: nav.hardwareConcurrency,
    device_memory: nav.deviceMemory,
    platform: nav.platform,
    vendor: nav.vendor,
    gpu: gpu(),
    connection_type: conn.effectiveType,
    downlink: conn.downlink,
    rtt: conn.rtt,
    save_data: conn.saveData ? 1 : 0,
    dark_mode: media('(prefers-color-scheme: dark)'),
    reduced_motion: media('(prefers-reduced-motion: reduce)'),
    standalone: media('(display-mode: standalone)'),
    do_not_track: nav.doNotTrack || window.doNotTrack || null,
    cookies_enabled: nav.cookieEnabled ? 1 : 0,
    pdf_viewer: nav.pdfViewerEnabled,
    webdriver: nav.webdriver ? 1 : 0,
    history_length: history.length,
    hash: location.hash || null,
  };

  var utm = {
    source: param('utm_source'),
    medium: param('utm_medium'),
    campaign: param('utm_campaign'),
    term: param('utm_term'),
    content: param('utm_content'),
    ref: param('ref') || param('src') || param('source'),
  };

  // Chromium UA Client Hints: exact device model, OS version, etc.
  function clientHints() {
    var uad = nav.userAgentData;
    if (!uad || !uad.getHighEntropyValues) return Promise.resolve(null);
    var timeout = new Promise(function (r) { setTimeout(function () { r(null); }, 600); });
    var hints = uad
      .getHighEntropyValues(['model', 'platformVersion', 'architecture', 'bitness', 'fullVersionList'])
      .then(function (v) {
        return {
          platform: v.platform,
          platformVersion: v.platformVersion,
          model: v.model,
          mobile: v.mobile,
          architecture: v.architecture,
          bitness: v.bitness,
          brands: (v.fullVersionList || v.brands || [])
            .map(function (b) { return b.brand + ' ' + b.version; })
            .join(', '),
        };
      })
      .catch(function () { return null; });
    return Promise.race([hints, timeout]);
  }

  clientHints().then(function (uad) {
    send({
      a: 'start',
      v: visitorKey,
      n: visitNo,
      page: location.href,
      ref: document.referrer || null,
      utm: utm,
      c: client,
      uad: uad,
    });
    started = true;
    flushQueue();
  });

  // ---- event queue ---------------------------------------------
  var started = false;
  var queue = [];
  function track(type, name, value, seconds) {
    queue.push({ t: type, n: name, v: value == null ? null : String(value).slice(0, 1000), d: seconds });
    if (queue.length >= 20) flushQueue();
  }
  function flushQueue(useBeacon) {
    if (!started || !queue.length) return;
    send({ a: 'events', e: queue.splice(0, 50) }, useBeacon);
  }

  // ---- time / scroll -------------------------------------------
  var startTime = Date.now();
  var activeMs = 0;
  var visibleSince = document.visibilityState === 'visible' ? Date.now() : null;
  var maxScroll = 0;

  function activeSeconds() {
    var ms = activeMs + (visibleSince ? Date.now() - visibleSince : 0);
    return Math.round(ms / 1000);
  }
  function onScroll() {
    var d = document.documentElement;
    var max = d.scrollHeight - d.clientHeight;
    var pct = max > 0 ? Math.round(((window.scrollY || d.scrollTop) / max) * 100) : 100;
    if (pct > maxScroll) maxScroll = Math.min(100, pct);
  }
  window.addEventListener('scroll', onScroll, { passive: true });

  function loadTime() {
    try {
      var nt = performance.getEntriesByType('navigation')[0];
      if (nt && nt.loadEventEnd > 0) return Math.round(nt.loadEventEnd);
    } catch (e) {}
    return null;
  }

  function ping(isEnd) {
    if (!started) return;
    send({
      a: 'ping',
      dur: Math.round((Date.now() - startTime) / 1000),
      active: activeSeconds(),
      scroll: maxScroll,
      load: loadTime(),
      end: isEnd ? 1 : 0,
    }, isEnd);
  }
  setInterval(function () {
    if (document.visibilityState === 'visible') { flushVisible(); flushQueue(); ping(false); }
  }, 20000);

  // ---- time on sections & project cards ------------------------
  var timers = []; // { el, type, name, since, total }

  function watch(selector, type, nameOf) {
    if (!('IntersectionObserver' in window)) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        var t = en.target.__pf;
        if (!t) return;
        t.inView = en.isIntersecting;
        if (en.isIntersecting && document.visibilityState === 'visible') {
          if (!t.since) t.since = Date.now();
        } else if (t.since) {
          t.total += Date.now() - t.since;
          t.since = null;
        }
      });
    }, { threshold: 0.35 });

    document.querySelectorAll(selector).forEach(function (el) {
      var name = nameOf(el);
      if (!name || el.__pf) return;
      el.__pf = { type: type, name: name, since: null, total: 0, inView: false };
      timers.push(el.__pf);
      io.observe(el);
    });
  }

  // Report accumulated time (only the part not yet reported).
  function flushVisible(pause) {
    var now = Date.now();
    timers.forEach(function (t) {
      if (t.since) { t.total += now - t.since; t.since = pause ? null : now; }
      var secs = Math.round(t.total / 1000);
      if (secs >= 1) { track(t.type, t.name, null, secs); t.total -= secs * 1000; }
    });
  }

  function initWatchers() {
    watch('main section[id]', 'section', function (el) { return el.id; });
    watch('.project-card', 'project', function (el) {
      var h = el.querySelector('.project-title');
      return h ? h.textContent.trim() : el.getAttribute('aria-label');
    });
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () { setTimeout(initWatchers, 300); });
  } else {
    setTimeout(initWatchers, 300);
  }

  // ---- clicks ----------------------------------------------------
  document.addEventListener('click', function (ev) {
    var el = ev.target && ev.target.closest ? ev.target.closest('a, button') : null;
    if (!el) return;

    var label = (el.getAttribute('aria-label') || el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 120);
    var href = el.getAttribute('href') || '';
    var kind = 'button';

    if (el.tagName === 'A') {
      if (/^mailto:/i.test(href)) kind = 'email';
      else if (/^tel:/i.test(href)) kind = 'phone';
      else if (href.charAt(0) === '#') kind = 'nav';
      else if (el.hasAttribute('download') || /\.(apk|pdf|zip|docx?)(\?|$)/i.test(href)) kind = 'download';
      else {
        try { kind = new URL(href, location.href).host === location.host ? 'internal' : 'outbound'; }
        catch (e) { kind = 'link'; }
      }
    } else if (el.getAttribute('data-section')) {
      kind = 'nav';
      href = '#' + el.getAttribute('data-section');
    }

    track('click', kind, (href ? href + ' | ' : '') + label);
    if (kind !== 'nav' && kind !== 'button') flushQueue(true); // may leave the page
  }, true);

  // ---- copy (e.g. someone copying your email) ----------------------
  document.addEventListener('copy', function () {
    var text = '';
    try { text = String(window.getSelection() || '').trim(); } catch (e) {}
    if (text) track('copy', 'text', text.slice(0, 300));
  });

  // ---- JS errors (max 5) ----------------------------------------------
  var errors = 0;
  window.addEventListener('error', function (e) {
    if (errors++ >= 5) return;
    track('error', (e.message || 'error').slice(0, 180), (e.filename || '') + ':' + (e.lineno || ''));
  });

  // ---- visibility / exit ----------------------------------------------
  function onHide() {
    if (visibleSince) { activeMs += Date.now() - visibleSince; visibleSince = null; }
    flushVisible(true);
    flushQueue(true);
    ping(true);
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') onHide();
    else {
      if (!visibleSince) visibleSince = Date.now();
      timers.forEach(function (t) { if (t.inView && !t.since) t.since = Date.now(); });
    }
  });
  window.addEventListener('pagehide', onHide);

  // ---- public API ------------------------------------------------------
  window.Analytics = {
    event: function (name, value) { track('custom', name, value); },
  };
})();
