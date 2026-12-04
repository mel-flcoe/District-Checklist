# District Checklist

Laravel PHP app for flcoe.org: Microsoft 365 / Entra ID SSO, MySQL `dc_*` tables, configurable logo branding, school/individual task completion, fixed-calendar recurrence, and a SharePoint **Option B** API (`GET /api/me/tasks`) for an SPFx web part.

The app is the **system of record** for users and schools. **`dc_user` does not store an Entra object ID** — after OIDC or API JWT validation, principals are matched by **email** (or email-shaped UPN). District Admin is an **app-managed** flag on `dc_user`.

## Requirements

- PHP 8.3+
- Composer 2
- MySQL 8+ or MariaDB 10.6+ (SQLite works for local scaffold smoke tests)
- Node.js (optional; Vite assets not required for the Blade scaffold)

## Quick start (local)

```bash
cp .env.example .env
composer install
php artisan key:generate

# MySQL: set DB_* in .env, create an empty database, then:
php artisan migrate
php artisan db:seed

# Or SQLite smoke test:
#   touch database/database.sqlite
#   set DB_CONNECTION=sqlite in .env
#   php artisan migrate --seed

php artisan serve
```

Open [http://localhost:8000](http://localhost:8000). Header logo comes from `BRANDING_LOGO_PATH` / `dc_setting.logo_path`.

### Sample branded email

```bash
php artisan tinker
>>> Mail::to('you@example.com')->send(new \App\Mail\SampleDigestMail('Mel'));
```

With `MAIL_MAILER=log`, the message (including logo URL) is written to `storage/logs/laravel.log`.

## Environment variables

| Variable | Purpose |
| --- | --- |
| `APP_*` | Laravel app name, URL, key, debug |
| `DB_*` | MySQL connection (`district_checklist` recommended) |
| `BRANDING_LOGO_PATH` | Default logo under `public/` or absolute URL |
| `BRANDING_LOGO_ALT` / `BRANDING_ORG_NAME` | Alt text and org display name |
| `AZURE_AD_TENANT_ID` | Entra tenant GUID |
| `AZURE_AD_CLIENT_ID` | App registration (web) client ID |
| `AZURE_AD_CLIENT_SECRET` | Confidential client secret (**vault/env only**) |
| `AZURE_AD_REDIRECT_URI` | Must match Entra redirect URI (`/auth/entra/callback`) |
| `AZURE_AD_SCOPES` | Default: `openid profile email offline_access` |
| `AZURE_AD_API_AUDIENCE` | Expected `aud` for SPFx Bearer tokens |
| `AZURE_AD_ISSUER` / `AZURE_AD_JWKS_URI` | Optional overrides for JWT validation |
| `AZURE_AD_ALLOW_UNVERIFIED_JWT` | **Local stub only** — skips JWKS crypto verify |

Never commit `.env` or real client secrets.

## Entra SSO (web)

1. Register a confidential client in Entra ID.
2. Add redirect URI → `{APP_URL}/auth/entra/callback`.
3. Set `AZURE_AD_*` in `.env`.
4. Create the person in `dc_user` (seed includes `district.admin@example.com` as District Admin).
5. Visit `/login` → Entra authorize → callback exchanges the code → **email claim** → `User::findActiveByEmail`.

Missing or disabled users see "contact district admin." No Entra OID is written to the database.

Routes:

- `GET /auth/entra/redirect`
- `GET /auth/entra/callback`
- `POST /logout`

## Branding / logo

- Config defaults: `config/branding.php` + `BRANDING_*` env.
- Runtime setting: `dc_setting.logo_path` (seeded to `images/logo-placeholder.svg`).
- Consumed by Blade layout (`resources/views/layouts/app.blade.php`) and `App\Mail\SampleDigestMail` / `emails.digest-sample`.
- Upload path can later point at `storage/app/public/...` (use `storage/` prefix; `Branding` resolves via the public disk).

## SharePoint Option B — `GET /api/me/tasks`

SPFx acquires an Entra token for this API's audience and calls:

```http
GET /api/me/tasks
Authorization: Bearer <access_token>
```

Middleware: `App\Http\Middleware\ValidateEntraJwt`

### JWT / policy notes

- Validate **signature** against Entra JWKS (`AZURE_AD_JWKS_URI`) before production. The scaffold checks `aud` / `iss` / `tid` / `exp` shape but **does not yet verify the signature**; it rejects unless `AZURE_AD_ALLOW_UNVERIFIED_JWT=true` (local only) or JWKS verification is completed.
- Enforce tenant, audience, expiry; map identity by **email / preferred_username / upn** only.
- **Never** trust a client-supplied user id; bind to `dc_user` the same way as web SSO.
- Apply the same school-scoping / District Admin authorization as the school UX (stub currently returns open instances as a contract placeholder).
- CORS: allowlist the SharePoint / SPFx origin only when the browser calls this API directly.

Response shape (scaffold):

```json
{
  "user": { "id": 1, "email": "...", "display_name": "...", "is_district_admin": false },
  "tasks": [ { "id": 1, "title": "...", "due_date": "2026-03-15", "school": { "id": 1, "name": "..." } } ],
  "meta": { "contract": "GET /api/me/tasks" }
}
```

## Database (`dc_*`)

Migrations create (in order):

1. `dc_school`
2. `dc_user` (no Entra OID)
3. `dc_role`
4. `dc_user_role_assignment` (+ generated `scope_key`)
5. `dc_task_definition`
6. `dc_task_definition_school`
7. `dc_task_instance`
8. `dc_task_completion` (+ generated `assignee_key`)
9. `dc_notification_log`
10. `dc_setting` (logo path)

Eloquent models live under `app/Models/` with matching `$table` names. Schema detail is documented in the project store (`php-database-schema.md`).

Seed roles: Completer, School Viewer, School Task Creator, District Finance + one District Admin user.

## Project layout (scaffold)

| Path | Role |
| --- | --- |
| `app/Http/Controllers/Auth/EntraOidcController.php` | OIDC redirect/callback/logout |
| `app/Http/Controllers/Api/MeTasksController.php` | `/api/me/tasks` stub |
| `app/Http/Middleware/ValidateEntraJwt.php` | Bearer JWT skeleton |
| `app/Services/EntraOidcClient.php` | Authorize URL + code exchange |
| `app/Services/Branding.php` | Logo URL resolution |
| `config/entra.php` / `config/branding.php` | Env-backed config |
| `database/migrations/2026_03_01_*` | `dc_*` schema |

## Out of scope for this scaffold

Task engine materialization, school UX screens, admin CRUD dashboard, digest cron, and the SPFx web part itself land in later phases.
