// =============================================================
// analytics.js — first-party visitor analytics (→ /api/collect)
//
// Collects: traffic source (referrer / UTM / ?ref=), coarse device &
// browser environment, pageviews, time on page (total + active),
// scroll depth, time spent per section and per project card, link /
// button clicks (email, LinkedIn, GitHub, downloads, demos), copied
// text, JS errors, and Web Vitals (TTFB, FCP, LCP, INP, CLS).
//
// No cookies. A random visitor id lives in localStorage (pf_vid).
// A session continues across page loads until `data-timeout`
// minutes of inactivity.
//
// Privacy controls (set on the <script> tag by the server):
//   data-consent  off | opt-in | opt-out
//   data-dnt      1 = honour Do Not Track / Global Privacy Control
// Exclude your own visits: open the site once with ?notrack
// (undo with ?track). Signing in to the dashboard does this too.
// Debug: localStorage.setItem('pf_debug', '1')
// =============================================================
(function () {
  'use strict';

  var script = document.currentScript || document.querySelector('script[data-endpoint]');
  var cfg = (script && script.dataset) || {};
  var ENDPOINT = cfg.endpoint || '/api/collect';
  var CONSENT_MODE = cfg.consent || 'off';
  var TIMEOUT_MS = (parseInt(cfg.timeout, 10) || 30) * 60000;
  var PRIVACY_URL = cfg.privacyUrl || '/privacy';

  // ---- storage helpers ------------------------------------------
  function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function lsDel(k) { try { localStorage.removeItem(k); } catch (e) {} }
  var DEBUG = lsGet('pf_debug') === '1';
  function log() { if (DEBUG && window.console) console.log.apply(console, ['[analytics]'].concat([].slice.call(arguments))); }
  function warn() { if (window.console) console.warn.apply(console, ['[analytics]'].concat([].slice.call(arguments))); }

  // ---- opt-out / DNT ---------------------------------------------
  if (/[?&]notrack\b/.test(location.search)) lsSet('pf_notrack', '1');
  if (/[?&]track\b/.test(location.search)) lsDel('pf_notrack');
  if (lsGet('pf_notrack')) { log('disabled: pf_notrack'); return; }
  if (cfg.dnt === '1' && (navigator.doNotTrack === '1' || window.doNotTrack === '1' || navigator.globalPrivacyControl === true)) {
    log('disabled: Do Not Track / GPC');
    return;
  }

  // ---- ids ---------------------------------------------------------
  function rid() {
    var s = '';
    try {
      var a = new Uint8Array(12);
      crypto.getRandomValues(a);
      for (var i = 0; i < a.length; i++) s += ('0' + a[i].toString(16)).slice(-2);
    } catch (e) {
      s = Math.random().toString(36).slice(2) + Math.random().toString(36).slice(2);
    }
    return (Date.now().toString(36) + s).replace(/[^a-z0-9]/gi, '').slice(0, 40);
  }
  var visitorKey, sessionKey;
  var pageKey = rid();
  var seq = 0;

  function initIds() {
    visitorKey = lsGet('pf_vid');
    if (!visitorKey || !/^[A-Za-z0-9]{12,64}$/.test(visitorKey)) { visitorKey = rid(); lsSet('pf_vid', visitorKey); }
    var sess = null;
    try { sess = JSON.parse(lsGet('pf_sess') || 'null'); } catch (e) {}
    if (sess && sess.k && Date.now() - sess.t < TIMEOUT_MS) sessionKey = sess.k;
    else sessionKey = rid();
    touchSession();
  }
  function touchSession() { lsSet('pf_sess', JSON.stringify({ k: sessionKey, t: Date.now() })); }

  // ---- transport ---------------------------------------------------
  // Bodies are sent as text/plain (no CORS preflight; works with sendBeacon).
  // Every message is idempotent server-side, so failed sends are kept in a
  // small localStorage outbox and replayed on the next page load.
  var OUTBOX = 'pf_outbox';
  var pvAccepted = false;

  function outboxRead() { try { return JSON.parse(lsGet(OUTBOX) || '[]') || []; } catch (e) { return []; } }
  function outboxWrite(list) { if (list.length) lsSet(OUTBOX, JSON.stringify(list.slice(-40))); else lsDel(OUTBOX); }
  function outboxAdd(payload) { var l = outboxRead(); l.push(payload); outboxWrite(l); }

  function post(payload) {
    return fetch(ENDPOINT, {
      method: 'POST',
      body: JSON.stringify(payload),
      keepalive: true,
      credentials: 'omit',
      headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
    }).then(function (res) {
      if (res.ok) return res;
      var err = new Error('HTTP ' + res.status);
      err.status = res.status;
      throw err;
    });
  }

  // Retry only what can succeed later (network error, 404 before the pageview landed, 429, 5xx).
  function retriable(err) { return !err.status || err.status === 404 || err.status === 429 || err.status >= 500; }

  function send(payload, atExit) {
    if (stopped) return Promise.resolve();
    payload.v = visitorKey;
    payload.s = sessionKey;
    payload.p = payload.p || pageKey;
    touchSession();
    log('send', payload.a, payload);

    if (atExit && navigator.sendBeacon) {
      try {
        if (navigator.sendBeacon(ENDPOINT, new Blob([JSON.stringify(payload)], { type: 'text/plain;charset=UTF-8' }))) return Promise.resolve();
      } catch (e) {}
    }
    return post(payload).catch(function (err) {
      if (retriable(err)) { outboxAdd(payload); log('queued for retry', payload.a, err.message); }
      else warn('tracking request rejected (' + err.message + ')', payload.a);
    });
  }

  // Replay older failed messages one by one, in order.
  function flushOutbox() {
    var list = outboxRead();
    if (!list.length) return;
    outboxWrite([]);
    var failed = [];
    list.reduce(function (p, payload) {
      return p.then(function () {
        return post(payload).catch(function (err) {
          if (retriable(err) && err.status !== 404) failed.push(payload);
          else if (!retriable(err)) warn('dropping rejected tracking message (' + err.message + ')');
        });
      });
    }, Promise.resolve()).then(function () {
      if (failed.length) outboxWrite(failed.concat(outboxRead()));
    });
  }

  // ---- environment (coarse, no fingerprinting) -----------------------
  function param(name) {
    try { return new URLSearchParams(location.search).get(name); } catch (e) { return null; }
  }
  function media(q) {
    try { return window.matchMedia(q).matches ? 1 : 0; } catch (e) { return null; }
  }

  function environment() {
    var nav = navigator;
    var scr = window.screen || {};
    var conn = nav.connection || nav.mozConnection || nav.webkitConnection || {};
    var tz = null;
    try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) {}
    return {
      language: nav.language,
      languages: (nav.languages || []).slice(0, 5).join(','),
      timezone: tz,
      tz_offset: -new Date().getTimezoneOffset(),
      screen_w: scr.width,
      screen_h: scr.height,
      viewport_w: window.innerWidth,
      viewport_h: window.innerHeight,
      dpr: window.devicePixelRatio,
      color_depth: scr.colorDepth,
      touch_points: nav.maxTouchPoints,
      cpu_cores: nav.hardwareConcurrency,
      device_memory: nav.deviceMemory,
      connection_type: conn.effectiveType,
      downlink: conn.downlink,
      rtt: conn.rtt,
      save_data: conn.saveData ? 1 : 0,
      dark_mode: media('(prefers-color-scheme: dark)'),
      reduced_motion: media('(prefers-reduced-motion: reduce)'),
      do_not_track: nav.doNotTrack === '1' ? 1 : 0,
      webdriver: nav.webdriver ? 1 : 0,
    };
  }

  // Chromium UA Client Hints: device model and real OS version only.
  function clientHints() {
    var uad = navigator.userAgentData;
    if (!uad || !uad.getHighEntropyValues) return Promise.resolve(null);
    var timeout = new Promise(function (r) { setTimeout(function () { r(null); }, 600); });
    var hints = uad.getHighEntropyValues(['model', 'platformVersion'])
      .then(function (v) { return { platform: v.platform, platformVersion: v.platformVersion, model: v.model, mobile: v.mobile }; })
      .catch(function () { return null; });
    return Promise.race([hints, timeout]);
  }

  // ---- event queue ----------------------------------------------------
  var queue = [];
  function track(type, name, value, seconds) {
    if (stopped) return;
    queue.push({ q: ++seq, t: type, n: name == null ? null : String(name).slice(0, 191), v: value == null ? null : String(value).slice(0, 1000), d: seconds });
    if (queue.length >= 20) flushQueue();
  }
  function flushQueue(atExit) {
    if (!queue.length) return;
    var batch = queue.splice(0, 50);
    if (!pvAccepted) { outboxAdd({ a: 'ev', e: batch, v: visitorKey, s: sessionKey, p: pageKey }); return; }
    send({ a: 'ev', e: batch }, atExit);
  }

  // ---- time / scroll / performance -----------------------------------
  var startTime = Date.now();
  var activeMs = 0;
  var visibleSince = document.visibilityState === 'visible' ? Date.now() : null;
  var maxScroll = 0;
  var perf = { ttfb: null, fcp: null, lcp: null, inp: null, cls: 0, dom: null, load: null };

  function activeSeconds() {
    return Math.round((activeMs + (visibleSince ? Date.now() - visibleSince : 0)) / 1000);
  }
  function onScroll() {
    var d = document.documentElement;
    var max = d.scrollHeight - d.clientHeight;
    var pct = max > 0 ? Math.round(((window.scrollY || d.scrollTop) / max) * 100) : 100;
    if (pct > maxScroll) maxScroll = Math.min(100, pct);
  }

  function observePerf() {
    try {
      var nt = performance.getEntriesByType('navigation')[0];
      if (nt) {
        if (nt.responseStart > 0) perf.ttfb = Math.round(nt.responseStart);
        if (nt.domContentLoadedEventEnd > 0) perf.dom = Math.round(nt.domContentLoadedEventEnd);
        if (nt.loadEventEnd > 0) perf.load = Math.round(nt.loadEventEnd);
      }
    } catch (e) {}
    if (!('PerformanceObserver' in window)) return;
    function obs(type, cb, extra) {
      try {
        var o = new PerformanceObserver(function (list) { list.getEntries().forEach(cb); });
        var opts = { type: type, buffered: true };
        for (var k in extra || {}) opts[k] = extra[k];
        o.observe(opts);
      } catch (e) {}
    }
    obs('paint', function (e) { if (e.name === 'first-contentful-paint') perf.fcp = Math.round(e.startTime); });
    obs('largest-contentful-paint', function (e) { perf.lcp = Math.round(e.startTime); });
    obs('layout-shift', function (e) { if (!e.hadRecentInput) perf.cls = Math.round((perf.cls + e.value) * 10000) / 10000; });
    obs('event', function (e) {
      if (e.interactionId && (perf.inp === null || e.duration > perf.inp)) perf.inp = Math.round(e.duration);
    }, { durationThreshold: 40 });
  }
  function refreshNavTiming() {
    try {
      var nt = performance.getEntriesByType('navigation')[0];
      if (nt && nt.loadEventEnd > 0) perf.load = Math.round(nt.loadEventEnd);
      if (nt && nt.domContentLoadedEventEnd > 0) perf.dom = Math.round(nt.domContentLoadedEventEnd);
    } catch (e) {}
  }

  function ping(isEnd) {
    if (!pvAccepted || stopped) return;
    refreshNavTiming();
    send({
      a: 'ping',
      dur: Math.round((Date.now() - startTime) / 1000),
      active: activeSeconds(),
      scroll: maxScroll,
      perf: perf,
      end: isEnd ? 1 : 0,
    }, isEnd);
  }

  // ---- time on sections & project cards ------------------------------
  var timers = [];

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

  function projectName(el) {
    var card = el && el.closest ? el.closest('.project-card') : null;
    if (!card) return null;
    var h = card.querySelector('.project-title');
    return h ? h.textContent.trim() : card.getAttribute('aria-label');
  }

  // ---- clicks ------------------------------------------------------------
  function onClick(ev) {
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

    var project = projectName(el);
    if (project) track('project_click', project, kind + (href ? ' | ' + href : '') + ' | ' + label);
    else track('click', kind, (href ? href + ' | ' : '') + label);

    if (kind !== 'nav' && kind !== 'button') {
      // The visitor may be leaving: persist dwell time + events right now.
      flushVisible(false);
      flushQueue(true);
    }
  }

  // ---- consent banner (only when TRACKING_CONSENT is opt-in / opt-out) -----
  function banner(text, buttons) {
    var box = document.createElement('div');
    box.setAttribute('role', 'region');
    box.setAttribute('aria-label', 'Analytics consent');
    box.style.cssText = 'position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:9999;max-width:min(560px,calc(100% - 24px));' +
      'background:#1A1A1D;color:#ebebeb;border:1px solid rgba(255,255,255,0.14);border-radius:12px;padding:14px 16px;' +
      'font:14px/1.5 "DM Sans",system-ui,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,0.5);display:flex;gap:12px;align-items:center;flex-wrap:wrap';
    var p = document.createElement('p');
    p.style.cssText = 'margin:0;flex:1 1 260px';
    p.appendChild(document.createTextNode(text + ' '));
    var a = document.createElement('a');
    a.href = PRIVACY_URL; a.textContent = 'Details'; a.style.color = '#cfdaff';
    p.appendChild(a);
    box.appendChild(p);
    buttons.forEach(function (b) {
      var btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = b.label;
      btn.style.cssText = 'cursor:pointer;border-radius:8px;padding:6px 12px;font:inherit;border:1px solid rgba(255,255,255,0.2);' +
        (b.primary ? 'background:#cfdaff;color:#0A0A0B' : 'background:transparent;color:#ebebeb');
      btn.addEventListener('click', function () { box.remove(); b.onClick(); });
      box.appendChild(btn);
    });
    document.body.appendChild(box);
  }

  // ---- start -------------------------------------------------------------
  var stopped = false;
  var consentValue = 'not-required';
  var uadCache;

  function resetPageState() {
    pageKey = rid();
    seq = 0;
    queue = [];
    pvAccepted = false;
    startTime = Date.now();
    activeMs = 0;
    visibleSince = document.visibilityState === 'visible' ? Date.now() : null;
    maxScroll = 0;
    timers.forEach(function (t) { t.total = 0; t.since = t.inView && visibleSince ? Date.now() : null; });
  }

  function sendPageview() {
    var hints = uadCache !== undefined ? Promise.resolve(uadCache) : clientHints();
    return hints.then(function (uad) {
      uadCache = uad;
      var payload = {
        a: 'pv',
        url: location.href.split('#')[0],
        path: location.pathname,
        title: document.title,
        hash: location.hash || null,
        ref: document.referrer || null,
        utm: {
          source: param('utm_source'),
          medium: param('utm_medium'),
          campaign: param('utm_campaign'),
          term: param('utm_term'),
          content: param('utm_content'),
          ref: param('ref') || param('src') || param('source'),
        },
        c: environment(),
        uad: uad,
        consent: consentValue,
        v: visitorKey, s: sessionKey, p: pageKey,
      };
      touchSession();
      log('send pv', payload);
      return post(payload).then(function () {
        pvAccepted = true;
        flushOutbox();
        flushQueue();
      }, function (err) {
        if (retriable(err)) { outboxAdd(payload); log('pageview queued for retry', err.message); }
        else { stopped = true; warn('tracking disabled for this page: pageview rejected (' + err.message + ')'); }
      });
    });
  }

  function start(consent) {
    consentValue = consent;
    initIds();
    observePerf();
    window.addEventListener('scroll', onScroll, { passive: true });
    document.addEventListener('click', onClick, true);
    sendPageview();

    setInterval(function () {
      if (stopped || document.visibilityState !== 'visible') return;
      flushVisible(false);
      flushQueue();
      ping(false);
    }, 15000);

    function initWatchers() {
      watch('main section[id]', 'section', function (el) { return el.id; });
      watch('.project-card', 'project', function (el) { return projectName(el); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(initWatchers, 300); });
    else setTimeout(initWatchers, 300);

    document.addEventListener('copy', function () {
      var text = '';
      try { text = String(window.getSelection() || '').trim(); } catch (e) {}
      if (text) track('copy', 'text', text.slice(0, 300));
    });

    var errors = 0;
    window.addEventListener('error', function (e) {
      if (errors++ >= 5) return;
      track('error', (e.message || 'error').slice(0, 180), (e.filename || '') + ':' + (e.lineno || ''));
    });

    window.addEventListener('hashchange', function () { track('hash', location.hash || '#', null); });

    function onHide() {
      if (stopped) return;
      if (visibleSince) { activeMs += Date.now() - visibleSince; visibleSince = null; }
      flushVisible(true);
      flushQueue(true);
      ping(true);
    }
    document.addEventListener('visibilitychange', function () {
      if (document.visibilityState === 'hidden') { onHide(); return; }
      if (stopped) return;
      // Back after the inactivity timeout: this is a new session (and a new pageview).
      var sess = null;
      try { sess = JSON.parse(lsGet('pf_sess') || 'null'); } catch (e) {}
      if (!sess || sess.k !== sessionKey || Date.now() - sess.t >= TIMEOUT_MS) {
        sessionKey = (sess && sess.k && Date.now() - sess.t < TIMEOUT_MS) ? sess.k : rid();
        resetPageState();
        sendPageview();
        return;
      }
      if (!visibleSince) visibleSince = Date.now();
      timers.forEach(function (t) { if (t.inView && !t.since) t.since = Date.now(); });
    });
    window.addEventListener('pagehide', onHide);

    window.Analytics.event = function (name, value) { track('custom', name, value); };
  }

  window.Analytics = { event: function () {}, optOut: function () { stopped = true; lsSet('pf_notrack', '1'); lsSet('pf_consent', 'denied'); } };

  var stored = lsGet('pf_consent');
  if (CONSENT_MODE === 'opt-in') {
    if (stored === 'granted') start('granted');
    else if (stored !== 'denied') {
      var ask = function () {
        banner('This site uses first-party analytics to see which work people find useful. No ads, no cookies.', [
          { label: 'Decline', onClick: function () { lsSet('pf_consent', 'denied'); } },
          { label: 'Allow', primary: true, onClick: function () { lsSet('pf_consent', 'granted'); start('granted'); } },
        ]);
      };
      if (document.body) ask(); else document.addEventListener('DOMContentLoaded', ask);
    }
  } else if (CONSENT_MODE === 'opt-out') {
    if (stored === 'denied') return;
    if (!stored) {
      var notice = function () {
        banner('This site uses privacy-friendly first-party analytics.', [
          { label: 'Opt out', onClick: function () { window.Analytics.optOut(); } },
          { label: 'OK', primary: true, onClick: function () { lsSet('pf_consent', 'acknowledged'); } },
        ]);
      };
      if (document.body) notice(); else document.addEventListener('DOMContentLoaded', notice);
    }
    start('implied');
  } else {
    start('not-required');
  }
})();
