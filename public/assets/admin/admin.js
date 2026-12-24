// =============================================================
// admin.js — dashboard behaviour (no dependencies).
//   - marks this browser as the owner's (portfolio visits not tracked)
//   - chart tooltips + line-chart crosshair (data-tip attributes)
//   - auto-submitting filters, custom date toggle, confirm dialogs
//   - mobile navigation toggle
//   - live view auto-refresh (/admin/live.json)
// =============================================================
(function () {
  'use strict';

  // Signed-in owner: exclude this browser from portfolio analytics (same origin).
  if (document.body.classList.contains('is-auth')) {
    try { localStorage.setItem('pf_notrack', '1'); } catch (e) {}
  }

  // ---- tooltips ------------------------------------------------
  var tip = document.getElementById('tooltip');
  function showTip(text, x, y) {
    if (!tip) return;
    tip.textContent = text;
    tip.hidden = false;
    var r = tip.getBoundingClientRect();
    var left = Math.min(window.innerWidth - r.width - 8, x + 14);
    var top = y + 14 + r.height > window.innerHeight ? y - r.height - 10 : y + 14;
    tip.style.left = Math.max(8, left) + 'px';
    tip.style.top = Math.max(8, top) + 'px';
  }
  function hideTip() { if (tip) tip.hidden = true; }

  document.addEventListener('pointermove', function (e) {
    var el = e.target.closest ? e.target.closest('[data-tip]') : null;
    var svg = e.target.closest ? e.target.closest('svg.chart-line') : null;
    if (svg) {
      var cross = svg.querySelector('.crosshair');
      if (el && el.dataset.x && cross) {
        cross.setAttribute('x1', el.dataset.x);
        cross.setAttribute('x2', el.dataset.x);
        svg.classList.add('hovering');
      }
    } else {
      document.querySelectorAll('svg.chart-line.hovering').forEach(function (s) { s.classList.remove('hovering'); });
    }
    if (el) showTip(el.dataset.tip, e.clientX, e.clientY);
    else hideTip();
  });
  document.addEventListener('pointerleave', hideTip);
  // Keyboard access for the "?" hints.
  document.querySelectorAll('.hint[data-tip]').forEach(function (h) {
    h.tabIndex = 0;
    h.addEventListener('focus', function () { var r = h.getBoundingClientRect(); showTip(h.dataset.tip, r.left, r.bottom); });
    h.addEventListener('blur', hideTip);
  });

  // ---- filters --------------------------------------------------
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () {
      var custom = document.querySelector('.custom-dates');
      if (el.id === 'range' && el.value === 'custom' && custom) {
        custom.hidden = false;
        return; // wait for the dates + Apply
      }
      el.form.submit();
    });
  });

  // ---- confirmations ---------------------------------------------
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!window.confirm(f.dataset.confirm)) e.preventDefault();
    });
  });

  // ---- mobile nav -------------------------------------------------
  var toggle = document.querySelector('.nav-toggle');
  var nav = document.getElementById('mainnav');
  if (toggle && nav) {
    toggle.addEventListener('click', function () {
      var open = nav.classList.toggle('open');
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  }

  // ---- live view ---------------------------------------------------
  var liveRoot = document.querySelector('[data-live-root]');
  var liveCount = document.querySelector('[data-live-count]');
  if (!liveRoot && !liveCount) return;
  var base = document.body.dataset.adminBase || '/admin';

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }
  function link(href, text) { var a = el('a', null, text); a.href = href; return a; }

  function renderSessions(rows) {
    var tbody = document.querySelector('[data-live-sessions]');
    if (!tbody) return;
    tbody.textContent = '';
    if (!rows.length) {
      var tr = el('tr'); var td = el('td', 'empty', 'Nobody on the site right now.'); td.colSpan = 6; tr.appendChild(td); tbody.appendChild(tr);
      return;
    }
    rows.forEach(function (s) {
      var tr = el('tr');
      var who = el('td'); who.appendChild(link(base + '/sessions/' + s.id, s.label || ('#' + s.visitor_id)));
      if (s.returning) { who.appendChild(document.createTextNode(' ')); who.appendChild(el('span', 'badge b-violet', 'returning')); }
      tr.appendChild(who);
      tr.appendChild(el('td', 'mono', s.path));
      tr.appendChild(el('td', null, s.source));
      tr.appendChild(el('td', null, s.place || '—'));
      tr.appendChild(el('td', null, s.device));
      tr.appendChild(el('td', 'num', s.active));
      tbody.appendChild(tr);
    });
  }

  function renderEvents(rows) {
    var ul = document.querySelector('[data-live-events]');
    if (!ul) return;
    ul.textContent = '';
    if (!rows.length) { ul.appendChild(el('li', 'empty', 'No recent activity.')); return; }
    rows.forEach(function (e) {
      var li = el('li');
      li.appendChild(el('span', 'mono muted', e.time + ' '));
      li.appendChild(el('span', 'badge b-grey', e.type));
      var desc = ' ' + (e.name || '') + (e.value ? ' · ' + e.value : '') + (e.seconds ? ' · ' + e.seconds + 's' : '') + (e.place ? ' · ' + e.place : '') + ' ';
      li.appendChild(document.createTextNode(desc));
      li.appendChild(link(base + '/sessions/' + e.session_id, 'session →'));
      ul.appendChild(li);
    });
  }

  function refresh() {
    if (document.visibilityState !== 'visible') return;
    fetch(base + '/live.json', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        if (r.status === 401) { location.reload(); throw new Error('signed out'); }
        if (!r.ok) throw new Error('HTTP ' + r.status);
        return r.json();
      })
      .then(function (d) {
        document.querySelectorAll('[data-live-count]').forEach(function (n) { n.textContent = d.active; });
        var at = document.querySelector('[data-live-at]'); if (at) at.textContent = d.at.slice(11);
        var tv = document.querySelector('[data-live-today-visitors]'); if (tv) tv.textContent = d.today.visitors;
        var ts = document.querySelector('[data-live-today-sessions]'); if (ts) ts.textContent = d.today.sessions;
        if (liveRoot) { renderSessions(d.sessions); renderEvents(d.events); }
      })
      .catch(function (err) { if (window.console) console.warn('[live] refresh failed:', err.message); });
  }
  setInterval(refresh, 15000);
})();
