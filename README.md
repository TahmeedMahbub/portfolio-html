# owner.hishabiz.com: portfolio + private analytics

One plain-PHP application (no framework, no Composer) that serves:

| URL | What |
|---|---|
| `https://owner.hishabiz.com/` | The public portfolio (same design and behaviour as the old static site) |
| `https://owner.hishabiz.com/privacy` | Privacy notice: what is collected, opt-out / opt-in |
| `https://owner.hishabiz.com/admin` | Private analytics dashboard (sign-in required) |
| `POST /api/collect` | Tracking endpoint used by `assets/js/analytics.js` |
| `/robots.txt`, `/sitemap.xml` | Generated from `APP_URL` |

Requirements: PHP 7.4+ (8.x recommended) with `pdo_mysql`, `curl` (or `allow_url_fopen`) and `json`; MySQL 5.7+ or MariaDB 10.3+; Apache with `mod_rewrite` (cPanel default) or nginx.

## Quick start (local)

```bash
cp .env.example .env                       # fill in DB_*, APP_URL=http://127.0.0.1:8000, APP_SECRET
php bin/migrate.php                        # create tables
php bin/admin.php create owner             # first dashboard user
php -S 127.0.0.1:8000 -t public public/index.php
```

Open http://127.0.0.1:8000 (portfolio) and http://127.0.0.1:8000/admin (dashboard).

## Layout

```
app/                 application code (NOT web-accessible)
  bootstrap.php      loads .env, config, helpers
  lib/               config, db, http, geo, user-agent, source, rate limit, tracking, migrations
  content/           portfolio.php: all portfolio text/data (edit this to change the site)
  views/portfolio/   page shell, reusable components, one file per section, privacy page
  admin/             dashboard: router, auth, stats queries, charts, pages, views
public/              web root: index.php (front controller), assets/, files/
database/migrations/ SQL schema (applied in order, tracked in an_migrations)
bin/                 CLI: migrate.php, admin.php, maintenance.php
storage/             logs/, sessions/, cache/ (writable, not web-accessible)
tests/               integration_test.php, browser_test.mjs, browser_check.php
docs/                ARCHITECTURE.md, DEPLOYMENT.md
```

- **Deploying:** [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)
- **How it works:** tracking flow, tables, metric definitions, security and privacy are in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)

## Editing the portfolio

All text, projects, links and SEO metadata are in `app/content/portfolio.php`. Section markup is in `app/views/portfolio/sections/`, and styles and scripts are in `public/assets/`. Asset URLs are cache-busted automatically with the file's modification time.

## Tests

```bash
# Wipes the configured database. Point it at a throwaway DB.
I_UNDERSTAND_THIS_WIPES_THE_DB=1 TEST_BASE_URL=http://127.0.0.1:8000 php tests/integration_test.php
# Headless Chrome: portfolio behaviour + real tracking round-trip (Node 22+)
BASE=http://127.0.0.1:8000 node tests/browser_test.mjs
```
