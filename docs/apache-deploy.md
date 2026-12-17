# Apache deployment — District Checklist

Production hosting guide for the Laravel app on **Apache** with **PHP-FPM** (preferred). Entra SSO, logo branding, reminder digests, and SPFx API CORS are already implemented in the app — this document covers OS / web-server wiring only.

Sample vhost: [`deploy/apache/district-checklist.conf`](../deploy/apache/district-checklist.conf). Sample crontab: [`deploy/apache/crontab.example`](../deploy/apache/crontab.example).

**Never commit `.env`, client secrets, or mailbox passwords.** Put secrets in the server environment or a vault-backed file outside git.

---

## 1. Prerequisites

| Component | Notes |
| --- | --- |
| Apache 2.4+ | Modules: `rewrite`, `headers`, `ssl` (TLS), `proxy_fcgi` (PHP-FPM) |
| PHP 8.3+ (FPM) | Match `composer.json` (`^8.3`) |
| Composer 2 | Run on the app host (or in CI) as the deploy user |
| MySQL 8+ / MariaDB 10.6+ | Database name often `district_checklist` |
| TLS certificate | Public HTTPS; Entra redirect URIs must be `https://` |

### PHP extensions

Enable (names vary by distro): `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`, `xml`, `zip`. OPcache recommended in production.

### Alternate: mod_php

PHP-FPM via `proxy_fcgi` is preferred. If the host must use **mod_php** (`libapache2-mod-php`), keep `DocumentRoot` on `public/`, enable `AllowOverride All` (or inline the rewrite rules), and ensure `mod_rewrite` is loaded. Skip the FPM `SetHandler` / socket proxy block in the sample vhost. Prefer FPM when you can — process isolation and pool tuning are clearer.

---

## 2. Document root and rewrite

Point the vhost **DocumentRoot** (and `<Directory>`) at the app’s **`public/`** directory — never the repo root.

```
DocumentRoot /var/www/district-checklist/public
```

Required Apache behavior:

- `AllowOverride All` (or at least `FileInfo`) so `public/.htaccess` can run
- `mod_rewrite` enabled
- Laravel’s front controller rewrite (already in `public/.htaccess`)

Ship `public/.htaccess` from this repo. It:

- Passes the `Authorization` header (required for SPFx `Bearer` calls to `/api/*`)
- Passes `X-XSRF-TOKEN`
- Strips trailing slashes
- Routes non-file requests to `index.php`

If Bearer tokens never reach PHP-FPM, set `CGIPassAuth On` in the vhost `<Directory>` (Apache 2.4.13+) — see the sample config.

Disable directory indexes (`Options -Indexes`).

---

## 3. TLS notes

- Terminate TLS on Apache (or a reverse proxy in front). Set `APP_URL` to the public `https://` origin with no trailing slash.
- Prefer TLS 1.2+; redirect HTTP → HTTPS (sample vhost includes an HTTP → HTTPS redirect).
- Entra app registration redirect URI must match exactly: `{APP_URL}/auth/entra/callback`.
- Behind a TLS-terminating proxy, trust proxy headers appropriately (Laravel `TrustProxies`) so generated URLs and cookies stay HTTPS.

---

## 4. Install the application

Example paths — adjust to district standards:

```bash
# As deploy user with write access to the app tree
cd /var/www/district-checklist
git pull   # or rsync/artifact extract

composer install --no-dev --optimize-autoloader

cp -n .env.example .env   # first deploy only
# Edit .env — see checklist below (no secrets in git)

php artisan key:generate --force   # first deploy only; do not rotate casually
php artisan migrate --force
# php artisan db:seed --force     # only when intentionally seeding

# Optional: storage:link lets Apache serve public-disk files itself.
# Branding logos are served by Laravel at /storage/branding/… even if the symlink is missing.
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Frontend Vite build is optional for the Blade scaffold; if you ship compiled assets, run `npm ci && npm run build` before `config:cache`.

After `.env` or code changes that affect config/routes/views, re-run the `*:cache` commands (or `php artisan optimize:clear` during troubleshooting).

---

## 5. `.env` checklist (no secrets in git)

Copy from `.env.example`. Values below are names and purpose only.

### Core

| Variable | Production expectation |
| --- | --- |
| `APP_NAME` | Display name (e.g. `District Checklist`) |
| `APP_ENV` | `production` |
| `APP_KEY` | From `php artisan key:generate` — keep stable |
| `APP_DEBUG` | `false` |
| `APP_URL` | Public HTTPS origin, e.g. `https://checklist.example.org` |

### Database

| Variable | Notes |
| --- | --- |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` / `DB_PORT` | DB host and port |
| `DB_DATABASE` | e.g. `district_checklist` |
| `DB_USERNAME` / `DB_PASSWORD` | App DB user — vault/env only |

Also set session/cache/queue drivers as needed (`SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` — database is the scaffold default).

### Entra ID (web SSO)

| Variable | Notes |
| --- | --- |
| `AZURE_AD_TENANT_ID` | Tenant GUID |
| `AZURE_AD_CLIENT_ID` | Web app registration client ID |
| `AZURE_AD_CLIENT_SECRET` | Confidential client secret — **vault only** |
| `AZURE_AD_REDIRECT_URI` | `{APP_URL}/auth/entra/callback` (must match Entra) |
| `AZURE_AD_SCOPES` | Default `openid profile email offline_access` |

Users bind by **email** claim → `dc_user.email`. No Entra object ID is stored. `AZURE_AD_ALLOW_UNVERIFIED_JWT` must stay **`false`** in production.

### API JWT (SharePoint / SPFx)

| Variable | Notes |
| --- | --- |
| `AZURE_AD_API_AUDIENCE` | Expected token `aud` (often API app client ID / `api://…`) |
| `AZURE_AD_ISSUER` / `AZURE_AD_JWKS_URI` | Optional overrides; defaults derive from tenant |

### CORS / SharePoint origins

Browser calls from SPFx to `/api/*` use Laravel CORS (`config/cors.php`):

| Variable | Notes |
| --- | --- |
| `CORS_ALLOWED_ORIGINS` | Comma-separated exact origins, e.g. `https://flcoe.sharepoint.com,https://localhost:4321` |
| `CORS_ALLOWED_ORIGIN_PATTERNS` | Optional regex patterns (Laravel cors) |

Allowlist only SharePoint / workbench origins — do not use `*`.

### Mail (digests)

Prefer Microsoft Graph **or** M365 SMTP:

| Variable | Notes |
| --- | --- |
| `MAIL_MAILER` | `microsoft-graph` or `smtp` (not `log` in production) |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | Graph: real user or shared mailbox |
| `MICROSOFT_GRAPH_TENANT_ID` / `CLIENT_ID` / `CLIENT_SECRET` | Or fall back to `AZURE_AD_*` |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_SCHEME` / `MAIL_USERNAME` / `MAIL_PASSWORD` | When using SMTP |

### Branding

| Variable | Notes |
| --- | --- |
| `BRANDING_LOGO_PATH` | Path under `public/` or absolute `https://` URL |
| `BRANDING_LOGO_ALT` / `BRANDING_ORG_NAME` | Alt text and org name |

Runtime override: District Admin → Admin → Branding (`dc_setting.logo_path`). Uploads land on the public disk at `storage/app/public/branding/…` (outside DocumentRoot). The public URL is `/storage/branding/…`. Laravel serves that URL when `public/storage` is missing; `php artisan storage:link` remains optional so Apache can serve the same files from the symlink.

---

## 6. Storage permissions

The PHP-FPM (or Apache) user must write:

- `storage/` (logs, framework cache, sessions, uploads)
- `bootstrap/cache/`

Example (Debian/Ubuntu; adjust user/`www-data`):

```bash
cd /var/www/district-checklist
sudo chown -R deploy:www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 775 {} \;
sudo find storage bootstrap/cache -type f -exec chmod 664 {} \;
# Optional for branding logos (Laravel serves /storage/branding/… without it):
php artisan storage:link
```

Keep the rest of the tree owned by the deploy user and not world-writable. Do not serve `storage/logs` or `.env` from the web root (DocumentRoot is `public/` only).

---

## 7. Cron (America/New_York)

Scheduler definitions live in `routes/console.php`:

| Command | Schedule |
| --- | --- |
| `dc:materialize-tasks` | Daily **05:15** America/New_York |
| `dc:send-reminder-digests` | Daily **07:00** America/New_York |

System crontab should invoke Laravel’s scheduler **every minute**; timezone is enforced inside the schedule, not in crontab:

```cron
* * * * * www-data cd /var/www/district-checklist && php artisan schedule:run >> /dev/null 2>&1
```

See [`deploy/apache/crontab.example`](../deploy/apache/crontab.example).

Manual / ops checks:

```bash
php artisan dc:materialize-tasks --dry-run
php artisan dc:send-reminder-digests --dry-run
php artisan schedule:list
```

Ensure the cron user can read `.env` and write `storage/`. Queue workers are only needed if you move mail/jobs off `sync`/`database` defaults onto a long-running worker.

---

## 8. Smoke checks after deploy

1. `https://{host}/up` — health endpoint
2. `/login` → Entra → callback → session (test user must exist in `dc_user`)
3. Logo appears in header (branding path or upload). Open the uploaded file URL (`/storage/branding/…`); it should return the image, not 404.
4. `GET /api/me/tasks` with a valid Bearer token from an allowlisted origin (or non-browser client)
5. Confirm cron: `schedule:list` and log lines after 05:15 / 07:00 Eastern

---

## 9. Related docs

- Root [`README.md`](../README.md) — env table, Entra, branding, digests, SharePoint Option B
- [`sharepoint/`](../sharepoint/) — SPFx package and API permission notes
