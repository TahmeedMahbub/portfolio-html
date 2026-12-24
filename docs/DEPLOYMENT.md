# Deployment: owner.hishabiz.com

The whole project, including the portfolio, dashboard and tracking API, deploys as **one folder** with **one database**. Only `public/` should be reachable from the web.

## 1. Upload

Upload the project (without `.git/`, `tests/`, `backend-main/` or a local `.env`) to e.g. `/home/USER/owner.hishabiz.com/`:

```
/home/USER/owner.hishabiz.com/
├── app/  bin/  database/  storage/  docs/
├── .env            ← created in step 3
└── public/         ← document root
```

## 2. Point the domain at `public/`

**cPanel → Domains** (or *Subdomains*) → `owner.hishabiz.com` → set **Document Root** to `owner.hishabiz.com/public`.

If the panel cannot change the document root, leave it at the project folder. The root `.htaccess` then rewrites every request into `public/` and returns 403 for `app/`, `bin/`, `database/`, `docs/`, `storage/`, `tests/` and dotfiles. Pointing the root at `public/` is still the safer option.

**nginx** equivalent:

```nginx
root /var/www/owner.hishabiz.com/public;
index index.php;
location / { try_files $uri /index.php$is_args$args; }
location ~ /\. { deny all; }
location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root/index.php; fastcgi_pass unix:/run/php/php8.2-fpm.sock; }
```

Enable HTTPS (cPanel → SSL/TLS Status → AutoSSL, or Let's Encrypt). `public/.htaccess` redirects HTTP to HTTPS, and the admin session cookie switches to `__Host-` + `Secure` automatically on HTTPS.

## 3. Configure `.env`

```bash
cp .env.example .env
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # → APP_SECRET
```

Required values:

| Key | Value |
|---|---|
| `APP_URL` | `https://owner.hishabiz.com` (no trailing slash) |
| `APP_SECRET` | 64 random hex chars. **Never change it later**: it keys the IP hashes in the geo cache and rate limits |
| `DB_HOST/PORT/NAME/USER/PASS` | from step 4 |
| `SETUP_TOKEN` | only if you use web setup (step 5b); delete it afterwards |

Everything else has sensible defaults, and every setting is documented inline in `.env.example`. Settings you might want to change:

- `TRACKING_CONSENT`: `off` (default) / `opt-in` (banner; nothing is stored until the visitor clicks Allow) / `opt-out` (notice with a decline button). Use `opt-in` if you need GDPR/ePrivacy-style consent.
- `TRACKING_IP_MODE`: `full` / `masked` / `none`.
- `IP_HEADER`: set `cloudflare` if the site is behind Cloudflare, `remote` if there is no proxy at all.
- `PRIVACY_LINK=true` adds a "Privacy" link to the contact section.
- `TRACKING_ALLOWED_ORIGINS`: only if the same portfolio is *also* served from another domain and should report here. The `APP_URL` origin is always allowed.

Real environment variables (e.g. set in the hosting panel) override `.env`. Make sure `.env` is not world-readable: `chmod 600 .env`.

Make `storage/` writable by PHP: `chmod -R 750 storage` (on cPanel PHP normally runs as your user, so that is enough).

## 4. Database

cPanel → **MySQL Databases**: create a database and a user, and grant the user **ALL PRIVILEGES** on that database. The migration needs CREATE/ALTER/INDEX/REFERENCES; at runtime it needs SELECT/INSERT/UPDATE/DELETE.

## 5. Create tables + first admin

**a) With SSH (recommended)**

```bash
cd ~/owner.hishabiz.com
php bin/migrate.php            # applies database/migrations/*.sql
php bin/admin.php create owner # prompts for a password (min. 12 chars)
```

**b) Without SSH:** set `SETUP_TOKEN` in `.env`, open `https://owner.hishabiz.com/admin/setup`, and enter the token, a username and a password. This runs the migrations and creates the account. The setup page closes itself once an admin exists. Then remove `SETUP_TOKEN` from `.env`.

**c) Fully manual:** import `database/migrations/001_initial_schema.sql` in phpMyAdmin, then use (b) to create the account (`/admin/setup` skips migrations that are already applied).

Other admin commands: `php bin/admin.php password owner` (resets the password and signs out existing sessions), `list`, `delete <name>`.

## 6. Daily maintenance (cron)

cPanel → **Cron Jobs**, once a day:

```
15 3 * * * /usr/local/bin/php /home/USER/owner.hishabiz.com/bin/maintenance.php >/dev/null 2>&1
```

It deletes analytics older than `DATA_RETENTION_DAYS`, expires the geo cache and rate-limit rows, and retries geolocation lookups that failed or are still pending. Both actions can also be triggered from **Dashboard → Account → Maintenance**.

## 7. Verify

1. `https://owner.hishabiz.com/` shows the portfolio. Check the browser console: requests to `/api/collect` return `200`.
2. `https://owner.hishabiz.com/admin` redirects to sign-in. Signing in sets a `pf_notrack` flag in this browser's localStorage, so your own visits from it are not counted. Test tracking from a private window, then check that **Live** shows that visit.
3. These must all be **403/404**: `/.env`, `/app/bootstrap.php`, `/storage/logs/`, `/database/migrations/001_initial_schema.sql`.
4. `https://owner.hishabiz.com/index.html` redirects 301 to `/`, so old links keep working.

## Updating

Upload the changed files, then run `php bin/migrate.php`. New `.sql` files in `database/migrations/` are applied once, in filename order. `/admin/setup` can't be used for this, because it only opens while no admin account exists. Without SSH, import the new `.sql` file in phpMyAdmin instead.

## Troubleshooting

| Symptom | Check |
|---|---|
| 500 everywhere | `storage/logs/app-YYYY-MM.log`; the PHP version (7.4+); `pdo_mysql` enabled |
| `/admin` 404 but `/` works | `mod_rewrite` / `AllowOverride All`; on nginx, the `try_files` line |
| Tracking `403 origin` | `APP_URL` must match the domain in the browser exactly (https, no `www` mismatch). Add other domains to `TRACKING_ALLOWED_ORIGINS` |
| No `/api/collect` requests at all | This browser is excluded: you signed in to the dashboard or used `?notrack` (a `pf_notrack` localStorage flag). Visit `/?track` to clear it. Also check for DNT/GPC and the consent setting |
| Tracking `202 skipped` | The browser sends DNT/GPC and `TRACKING_RESPECT_DNT=true`, or `TRACKING_ENABLED=false` |
| Tracking `403 consent required` | `TRACKING_CONSENT=opt-in` and the visitor has not clicked Allow (the normal client never sends in that case) |
| Every visitor has the same IP / country | Behind a proxy: set `IP_HEADER` (e.g. `cloudflare`) |
| Country "(unknown)" | Lookups failed or are pending. Check the log for `geo`. The cron job retries; or switch `GEO_PROVIDER` |
| Signed out often | `ADMIN_SESSION_IDLE` (minutes), and keep the same browser (sessions are bound to the user agent) |

## Migrating from the old setup

- The old static files (`index.html`, `js/renderer.js`, `data/*.js`) and `portfolio-visitors/` have been removed. `backend-main/` is no longer used and can be deleted. Its `pf_*` tables are not touched by this app (it uses `an_*` tables), so the old data stays in the database until you drop it.
- If the portfolio used to be on Vercel, point that domain (or a redirect) at `owner.hishabiz.com`. Visitor IDs (`pf_vid` in localStorage) are kept per domain, so visitors from the old domain will count as new.
