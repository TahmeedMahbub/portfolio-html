// =============================================================
// Real-browser test of the portfolio + tracker (Chrome DevTools
// Protocol, no dependencies; Node 22+ for the global WebSocket).
//
//   CHROME="C:/Program Files/Google/Chrome/Application/chrome.exe" \
//   BASE=http://127.0.0.1:8092 node tests/browser_test.mjs
//
// Prints a JSON summary (visitor key, console errors, page checks).
// tests/browser_check.php then verifies what reached the database.
// =============================================================
import { spawn } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const CHROME = process.env.CHROME || 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = process.env.BASE || 'http://127.0.0.1:8092';
const PORT = 9300 + Math.floor(Math.random() * 500);
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

const chrome = spawn(CHROME, [
  '--headless=new', '--disable-gpu', `--remote-debugging-port=${PORT}`,
  `--user-data-dir=${mkdtempSync(join(tmpdir(), 'pfchrome-'))}`, '--no-first-run', 'about:blank',
], { stdio: 'ignore' });

async function target() {
  for (let i = 0; i < 50; i++) {
    try {
      const list = await (await fetch(`http://127.0.0.1:${PORT}/json`)).json();
      const page = list.find((t) => t.type === 'page');
      if (page) return page.webSocketDebuggerUrl;
    } catch (e) {}
    await sleep(200);
  }
  throw new Error('Chrome did not start');
}

const ws = new WebSocket(await target());
await new Promise((r) => ws.addEventListener('open', r, { once: true }));
let id = 0;
const pending = new Map();
const consoleErrors = [];
const requests = [];
ws.addEventListener('message', (m) => {
  const msg = JSON.parse(m.data);
  if (msg.id && pending.has(msg.id)) { pending.get(msg.id)(msg); pending.delete(msg.id); }
  if (msg.method === 'Runtime.exceptionThrown') consoleErrors.push(msg.params.exceptionDetails.text + ' ' + (msg.params.exceptionDetails.exception?.description || ''));
  if (msg.method === 'Runtime.consoleAPICalled' && ['error', 'warning'].includes(msg.params.type)) consoleErrors.push(msg.params.args.map((a) => a.value ?? a.description).join(' '));
  if (msg.method === 'Network.responseReceived' && msg.params.response.url.includes('/api/collect')) requests.push(msg.params.response.status);
  if (msg.method === 'Network.loadingFailed') consoleErrors.push('network failure: ' + msg.params.errorText);
});
const send = (method, params = {}) => new Promise((resolve) => { const i = ++id; pending.set(i, resolve); ws.send(JSON.stringify({ id: i, method, params })); });
const evaluate = async (expr) => (await send('Runtime.evaluate', { expression: expr, awaitPromise: true, returnByValue: true })).result?.result?.value;

await send('Runtime.enable');
await send('Network.enable');
await send('Page.enable');
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 860, deviceScaleFactor: 1, mobile: false });

// 1) Landing with campaign tags
await send('Page.navigate', { url: `${BASE}/?utm_source=browser-test&utm_medium=email&utm_campaign=qa&ref=cv` });
await sleep(2500);
const checks = {};
checks.title = await evaluate('document.title');
checks.navActive = await evaluate("document.querySelector('.nav-item a.active')?.dataset.section");
checks.clock = await evaluate("document.getElementById('dhaka-time').textContent");
checks.fadeVisible = await evaluate("document.querySelectorAll('.fade-up.visible').length > 0");
checks.projects = await evaluate("document.querySelectorAll('.project-card').length");
checks.visitorKey = await evaluate("localStorage.getItem('pf_vid')");
checks.sessionKey = await evaluate("JSON.parse(localStorage.getItem('pf_sess')).k");

// 2) Navigate via the sidebar (smooth scroll + scrollspy) and dwell on projects
await evaluate("document.querySelector('[data-section=projects]').click()");
await sleep(3500);
checks.navAfterClick = await evaluate("document.querySelector('.nav-item a.active')?.dataset.section");
// Click a project button (target=_blank opens a new tab, prevent it to stay on page)
await evaluate("(() => { const a = document.querySelector('.project-card .project-btn-primary'); a.addEventListener('click', e => e.preventDefault(), { once: true }); a.click(); })()");
// Click the email contact link (prevent the mailto navigation)
await evaluate("(() => { const a = document.querySelector('.contact-link[href^=mailto]'); a.addEventListener('click', e => e.preventDefault(), { once: true }); a.click(); })()");
await evaluate("window.Analytics.event('qa_custom', 'hello')");
await evaluate("window.scrollTo(0, document.body.scrollHeight)");
await sleep(16500); // one 15 s heartbeat: events + ping flushed

// 3) Mobile viewport: layout + mobile nav present
await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 844, deviceScaleFactor: 3, mobile: true });
await sleep(500);
checks.mobileNavVisible = await evaluate("getComputedStyle(document.getElementById('mobile-nav')).display !== 'none'");
checks.sidebarHiddenOnMobile = await evaluate("getComputedStyle(document.getElementById('sidebar')).display === 'none'");
checks.noHorizontalOverflow = await evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1");
await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 860, deviceScaleFactor: 1, mobile: false });

// 4) Reload: same session, second pageview
await send('Page.reload');
await sleep(2500);
checks.sameSessionAfterReload = (await evaluate("JSON.parse(localStorage.getItem('pf_sess')).k")) === checks.sessionKey;

// 5) Leave the page: pagehide → beacon with final ping
await send('Page.navigate', { url: 'about:blank' });
await sleep(1500);

// 6) Owner exclusion: ?notrack disables tracking for this browser
await send('Page.navigate', { url: `${BASE}/?notrack` });
await sleep(1500);
checks.notrackSet = await evaluate("localStorage.getItem('pf_notrack')") === '1';
checks.outboxEmpty = (await evaluate("localStorage.getItem('pf_outbox')")) === null;

console.log(JSON.stringify({ checks, collectStatuses: requests, consoleErrors }, null, 2));
ws.close();
chrome.kill();
process.exit(0);
