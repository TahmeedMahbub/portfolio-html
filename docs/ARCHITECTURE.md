# Architecture

## Overview

```
                 owner.hishabiz.com  (document root: public/)
                          │
                 public/index.php  ── front controller
        ┌─────────────────┼──────────────────────────┐
        │                 │                          │
   /api/collect     /admin…  (ADMIN_PATH)     /, /privacy, /robots.txt, /sitemap.xml
 app/lib/tracking   app/admin/router.php      app/portfolio.php
        │                 │                          │
        └──────── MySQL / MariaDB (an_* tables) ─────┘
```

- **No framework and no Composer.** The code is plain PHP 7.4+ with PDO prepared statements everywhere.
- **Code lives outside the web root.** Only `public/` is served. `app/`, `bin/`, `database/`, `storage/`, `.env` and `docs/` sit outside it, and each also carries a `Require all denied` `.htaccess` file in case the document root is misconfigured.
- **Configuration** comes from `.env` (loaded by `app/lib/config.php`). Real environment variables take precedence. Nothing domain-specific is hardcoded: canonical URLs, JSON-LD, the sitemap and allowed origins all derive from `APP_URL`.
- **Logging** writes JSON lines to `storage/logs/app-YYYY-MM.log` (`LOG_LEVEL`). Tracking rejections, geo failures, login failures and uncaught exceptions are all logged. Rate-limited tracking requests are logged at debug level only, to avoid log floods.

## The portfolio

The old site rendered everything client-side from `data/content.js` via `js/renderer.js`. It is now rendered on the server, which also improves SEO because crawlers get full HTML:

| Old | New |
|---|---|
| `data/content.js` | `app/content/portfolio.php` (same data, as a PHP array) |
| `js/renderer.js` | `app/views/portfolio/page.php` + `sections/*.php` + `components.php` (reusable `pf_heading`, `pf_numbered_cards`, `pf_status_dot`, `pf_icon`) |
| `index.html` `<head>` | `page.php`; SEO meta, Open Graph, Twitter cards and JSON-LD built from content + `APP_URL` |
| `style.css`, `js/*.js` | `public/assets/css`, `public/assets/js` (unchanged except `app.js`, which now only wires behaviour, and `analytics.js`) |
| `robots.txt`, `sitemap.xml` | generated routes |

The rendered `#status-bar`, `#sidebar`, `#main` and `#mobile-nav` markup was compared against the old site's live DOM and is identical. `/index.html` and `/index.php` redirect 301 to `/`.

## Tracking flow

`public/assets/js/analytics.js` (about 7 KB gzipped, no dependencies) reads its settings from its own `<script data-*>` attributes:

1. **Gate.** It checks, in order: `?notrack` / `?track`, the `pf_notrack` flag (set by signing in to the dashboard, by `?notrack`, or by the privacy page's opt-out), DNT/GPC, and the consent mode (`opt-in` shows a banner and sends nothing until the visitor clicks Allow).
2. **Identify.**
   - `pf_vid` (localStorage) is a random 32-character visitor key, kept from the previous implementation so existing visitors are still recognised.
   - `pf_sess` is the session key plus its last-activity time. A session continues across page loads and ends after `TRACKING_SESSION_TIMEOUT` minutes (default 30) of inactivity. Returning to a tab after the timeout starts a new session.
   - Each page load gets a random pageview key.
3. **Send.** It POSTs JSON as `text/plain`, a "simple" request that needs no CORS preflight, to `/api/collect`:
   - `pv`: the pageview. Includes URL, title, referrer, UTM parameters, a coarse environment (screen, viewport, DPR, language(s), timezone, touch, cores, memory, connection, dark mode, reduced motion) and client hints (device model, OS version).
   - `ping`: sent every 15 s while visible, and at hide or exit. Carries duration, active time (time the tab was visible / in the foreground), max scroll %, and Web Vitals (TTFB, FCP, LCP, CLS, INP, DOM ready, load).
   - `ev`: batched events, each with a per-pageview `seq`.
4. **Reliability.** Exit messages use `sendBeacon` (or `fetch keepalive`). Failed messages go to a localStorage outbox (at most 40) that is replayed in order on the next page load, and failures are logged to the console.
5. **Events recorded:**

   | type | name | value |
   |---|---|---|
   | `section` | section id | – (+ `duration_seconds` while ≥ 35% of it is on screen and the tab is visible) |
   | `project` | project name | – (+ duration) |
   | `click` | kind: `nav` `internal` `outbound` `email` `phone` `download` `button` | `href \| label` |
   | `project_click` | project name | `kind \| href \| label` |
   | `copy` | `text` | copied text (first 300 chars) |
   | `error` | message | `source:line` |
   | `hash` | – | new `#hash` |
   | `custom` | your name | your value: `window.Analytics.event(name, value)` |

### Server side (`app/lib/tracking.php`)

Each request is checked in this order:

1. Method is POST.
2. `TRACKING_ENABLED` is on.
3. **Rate limit**: `TRACKING_RATE_LIMIT` per minute per connecting IP. This always uses `REMOTE_ADDR`, so spoofed headers can't dodge it.
4. Body is at most 64 KB and is valid JSON.
5. DNT/GPC is honoured server-side as well.
6. Keys match `^[A-Za-z0-9]{12,64}$`.
7. **Origin check**: the `Origin` (or `Referer`) must be `APP_URL`, the request's own host, or one of `TRACKING_ALLOWED_ORIGINS`. Requests with no origin at all are rejected.
8. Opt-in consent is enforced server-side as well.
9. The session must belong to the posted visitor key; otherwise the request gets 403.

Data accuracy rules:

- **No duplicates.** `UNIQUE(session_id, pv_key)` and `UNIQUE(pageview_id, seq)` combined with `INSERT IGNORE` make retries and outbox replays idempotent. Counters are incremented only when a row was actually inserted.
- **Counters never go backwards.** Pings use `GREATEST()`, so a late or out-of-order ping cannot lower duration, scroll or active time.
- **No double sessions.** Session creation runs in a transaction that locks the visitor row (`FOR UPDATE`), so two simultaneous first requests produce one visitor and correct `visit_number` / `is_returning` values.
- **Bots.** Sessions are flagged from the user agent (crawlers, headless browsers, HTTP libraries, uptime monitors…), and from `navigator.webdriver`. (Proxy/hosting IPs are recorded from geolocation as `is_proxy` / `is_hosting` for your own judgement, but are not auto-flagged.) Bots are stored (`TRACKING_STORE_BOTS`) but hidden in the dashboard unless *Include bots* is ticked.
- **Geolocation** runs *after* the response has been sent (`fastcgi_finish_request`), so visitors never wait on it. Results are cached in `an_ip_cache`, keyed by HMAC-SHA256(IP, `APP_SECRET`), for `GEO_CACHE_DAYS`. Failures are cached for 1 hour and leave the session at `geo_status = failed` for the daily cron to retry. Private and loopback IPs are skipped. Providers: ip-api (default), ipwhois, ipinfo, or none.
- **Traffic source** (`app/lib/source.php`): UTM parameters win. Otherwise the referrer host is classified as organic search, social, email/webmail or referral, with `paid` taken from `utm_medium` / click IDs and in-app browsers (LinkedIn, Facebook, Instagram…) detected from the user agent. Internal referrers count as direct.

## Database

Migrations live in `database/migrations/NNN_name.sql`. They are applied in filename order by `bin/migrate.php` (or by `/admin/setup`) and recorded in `an_migrations`. The engine is InnoDB with utf8mb4, and timestamps are stored in `APP_TIMEZONE`.

```
an_visitors 1──* an_sessions 1──* an_pageviews 1──* an_events
                                 (ON DELETE CASCADE all the way down)
an_ip_cache   an_rate_limits   an_admins   an_migrations
```

| Table | One row per | Notes |
|---|---|---|
| `an_visitors` | browser (`visitor_key`) | first/last seen, lifetime counters, first-touch source, latest location/device, owner `label` |
| `an_sessions` | visit | landing/exit page, duration, active time, scroll, pageviews, events, `engaged`, source + UTM, IP + geo + ISP/ASN + proxy/hosting flags, UA-derived browser/OS/device, client environment, bot flag + reason, consent |
| `an_pageviews` | page load | path, title, duration, active time, scroll, Web Vitals |
| `an_events` | behaviour event | type, name, value, duration, `seq` |
| `an_ip_cache` | HMAC(IP) | geo JSON or a failure marker |
| `an_rate_limits` | scope × subject × minute | fixed-window counters (collector, login) |
| `an_admins` | dashboard user | bcrypt/argon2 hash, `password_changed_at` (invalidates older sessions) |

Location, device and source are snapshotted on the session row on purpose. Every dashboard query groups by them, and they legitimately change between visits.

Indexes cover the dashboard's access paths: `(started_at, is_bot)`, `(visitor_id, started_at)`, `(channel, started_at)`, `(country_code, started_at)`, `last_activity_at` for the Live view, `(type, name, created_at)` for events, and `(path, started_at)` for pages.

## Metric definitions

All dashboard numbers are SQL over the tables above (`app/admin/stats.php`). Nothing is sampled or mocked. A session belongs to the day it *started*.

| Metric | Definition |
|---|---|
| Visitors | distinct visitors with a session in the range |
| New / returning | the session's `is_returning` flag (visit 1 vs visit 2+); a visitor can be both within one range |
| Sessions, Pageviews | row counts / sum of `pageview_count` |
| Avg. visit duration | mean of first-hit → last-ping time |
| Avg. active time | mean time the page was visible in the foreground (hidden/background tabs don't count) |
| Bounce rate | share of sessions **not engaged**. Engaged (GA4-style) = 2+ pageviews, **or** 10 s+ active time, **or** an interaction (click, project click, copy, download, outbound, custom) |
| Scroll depth | max % of the page scrolled |
| Section / project time | sum of `duration_seconds` from `section` / `project` events (≥ 35% on screen, tab visible) |
| Live | sessions with activity in the last 5 minutes that haven't ended |
| Deltas | the same metric for the immediately preceding period of equal length |
| Web Vitals | p75 per metric, rated with Google's thresholds |

## Dashboard (`/admin`)

| Page | Contents |
|---|---|
| Overview | KPI tiles with deltas, traffic chart (day/week/month), new vs returning, devices, channels, sources, countries, browsers, sections, projects |
| Live | visitors active in the last 5 minutes and the last 30 minutes of activity (auto-refreshes from `/admin/live.json`) |
| Visitors → visitor | paginated, searchable, sortable list; per visitor: every session, totals, first-touch source, label, delete |
| Sessions → session | paginated list + CSV export; per session: full journey (pages + events timeline), section/project time, source, geo (map link), device, environment, vitals, other visits by the same visitor, delete |
| Sources | channels, sources, referring sites, UTM campaigns/mediums, link tags (`?ref=`), landing pages, in-app browsers |
| Audience | countries, regions, cities, ISPs/networks, browser languages, device time zones, new vs returning, visit frequency |
| Technology | device types, browsers + versions, operating systems, device models, screen and window sizes, connection type, colour scheme, bot signals, bots |
| Content | portfolio sections, project engagement, pages, exit pages, link & button clicks, copied text, custom events, JavaScript errors |
| Engagement | weekday × hour heatmap, active-time / scroll-depth / pages-per-visit distributions, visit frequency, engagement by channel and device |
| Performance | p75 Web Vitals (LCP, INP, CLS, FCP, TTFB, DOM ready, load) rated good / needs work / poor, for all devices, mobile and desktop |
| Events | filterable, paginated event log + CSV export |
| Account | change password, stored-data summary, maintenance (apply retention, retry geo), how to exclude your own visits |

Every page shares one filter bar: Today, Yesterday, 7/30/90 days, 12 months, All time or a custom range, plus *Include bots*. Clicking any breakdown row (country, channel, browser…) adds it as a filter across all pages. Charts are server-rendered SVG with hover tooltips and a table view, using no chart library.

## Security

| Concern | Measure |
|---|---|
| Passwords | `password_hash()` (bcrypt, auto-rehash), at least 12 characters; first user via CLI or token-gated `/admin/setup`, which locks once an admin exists |
| Brute force | 5 failures per IP per 15 min and 10 per username per hour, then refused even with the right password; uniform timing for unknown users |
| Sessions | own save path in `storage/sessions`; `HttpOnly`, `SameSite=Strict`, `Secure` + `__Host-` prefix on HTTPS; ID regenerated at login; idle timeout (`ADMIN_SESSION_IDLE`) and absolute timeout (`ADMIN_SESSION_MAX`); bound to the user agent; invalidated by a password change |
| CSRF | per-session token on every POST plus an Origin check; mismatches get 419 |
| XSS | every output goes through `h()` (`htmlspecialchars`, ENT_QUOTES); strict CSP on admin (`default-src 'self'`, no inline script) |
| SQL injection | prepared statements only; dynamic ORDER BY / GROUP BY come from whitelists |
| Clickjacking, caching, indexing | `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `Cache-Control: no-store`, `X-Robots-Tag: noindex` on admin; `Referrer-Policy`, `nosniff` everywhere |
| Tracking endpoint | origin allow-list, rate limit, size limit, strict key and field validation with clipping, per-session event/pageview caps, ownership check |
| CSV export | cells beginning with `= + - @` are neutralised (formula injection) |
| Secrets | only in `.env` / environment; `APP_SECRET` keys the IP hashes |

## Privacy

Data collected per visit is listed in the table above (`an_sessions`) and in plain language on `/privacy`. There is **no fingerprinting**: no canvas, WebGL/GPU, audio or font probing (the old WebGL renderer probe was removed). No cookies are set for visitors; the IDs live in localStorage.

| Setting | Effect |
|---|---|
| `TRACKING_CONSENT=off / opt-out / opt-in` | no banner / notice with a Decline button / nothing is stored until Allow |
| `TRACKING_RESPECT_DNT` | DNT and GPC browsers are not tracked (checked client- and server-side) |
| `TRACKING_IP_MODE=full / masked / none` | store the IP, store it with the last octet (/64 for IPv6) removed, or store none. Geo is looked up from the live request either way, but only `full` lets the cron retry failed lookups |
| `DATA_RETENTION_DAYS` | older sessions are deleted by the daily cron |
| `/privacy` | visitors can opt out or back in |
| Dashboard | delete any visitor (cascades to all their data) or session |

## Consolidation notes

| Came from | Kept / improved | Dropped |
|---|---|---|
| `js/analytics.js` (old) | visitor key, sections/projects dwell, clicks, scroll, perf, client hints, in-app detection | WebGL GPU fingerprint; one-shot "session" per page load (now real sessions) |
| `backend-main/` | UA parsing, IP lookup with cache, proxy-aware IP, origin check, session/event model, per-visit detail view | admin password kept in plain text in config, no CSRF, no schema file, no rate limiting |
| `portfolio-visitors/` | nothing unique: its CORS handling, IP detection, UA parsing and geo lookup are covered by the improved versions above | the whole folder (deprecated) |
