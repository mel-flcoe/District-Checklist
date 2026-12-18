# District Checklist

Laravel PHP app for flcoe.org: Microsoft 365 / Entra ID SSO, MySQL `dc_*` tables, configurable logo branding, school/individual task completion, fixed-calendar recurrence, and a SharePoint **Option B** API (`GET /api/me/tasks`) for an SPFx web part.

The app is the **system of record** for users and schools. **`dc_user` does not store an Entra object ID** — after OIDC or API JWT validation, principals are matched by **email** (or email-shaped UPN). District Admin and District View are **app-managed** flags on `dc_user`. A user cannot have both.

**Standing UI requirement:** the product must stay **mobile-friendly and responsive** across task screens, article/digest pages, digest emails (Outlook + mobile HTML), and admin screens. See [`docs/district-checklist-introduction.md`](docs/district-checklist-introduction.md). In-repo docs are the source of truth for PRs; Project Agent Store preferences are coordinator context only.

## Requirements

- PHP 8.3+
- Composer 2
- MySQL 8+ or MariaDB 10.6+ (SQLite works for local scaffold smoke tests)
- Node.js (optional; Vite assets not required for the Blade scaffold)
- **Production hosting:** Apache 2.4 + PHP-FPM (see [Apache deploy](docs/apache-deploy.md))

## Production (Apache)

Host on **Apache** with document root → `public/`, TLS, Entra / DB / mail / branding / CORS env, storage permissions, and cron for `schedule:run` (materialize + digests in **America/New_York**).

- Guide: [`docs/apache-deploy.md`](docs/apache-deploy.md)
- Sample vhost + crontab: [`deploy/apache/`](deploy/apache/)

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
| `MAIL_MAILER` | `log` (local), `microsoft-graph`, or `smtp` |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | Sender (Graph: must be a real mailbox) |
| `MAIL_HOST` / `MAIL_PORT` / `MAIL_SCHEME` / `MAIL_USERNAME` / `MAIL_PASSWORD` | M365 SMTP when `MAIL_MAILER=smtp` |
| `MICROSOFT_GRAPH_TENANT_ID` | Graph app tenant (falls back to `AZURE_AD_TENANT_ID`) |
| `MICROSOFT_GRAPH_CLIENT_ID` | Graph app client ID (falls back to `AZURE_AD_CLIENT_ID`) |
| `MICROSOFT_GRAPH_CLIENT_SECRET` | Graph client secret (**vault/env only**) |
| `MICROSOFT_GRAPH_SAVE_TO_SENT_ITEMS` | Optional; default `false` |
| `AZURE_AD_TENANT_ID` | Entra tenant GUID |
| `AZURE_AD_CLIENT_ID` | App registration (web) client ID |
| `AZURE_AD_CLIENT_SECRET` | Confidential client secret (**vault/env only**) |
| `AZURE_AD_REDIRECT_URI` | Must match Entra redirect URI (`/auth/entra/callback`) |
| `AZURE_AD_SCOPES` | Default: `openid profile email offline_access User.Read`. Login always adds Graph `User.Read` so silent SSO can read `jobTitle`. |
| `AZURE_AD_API_AUDIENCE` | Expected `aud` for SPFx Bearer tokens (Application ID URI or API client ID) |
| `AZURE_AD_ISSUER` / `AZURE_AD_JWKS_URI` | Optional overrides for JWT validation (defaults from tenant) |
| `AZURE_AD_ALLOW_UNVERIFIED_JWT` | **Local stub / tests only** — skips JWKS crypto verify |
| `CORS_ALLOWED_ORIGINS` | Comma-separated SharePoint / workbench origins for `/api/*` |
| `CORS_ALLOWED_ORIGIN_PATTERNS` | Optional regex patterns for CORS origins |

Never commit `.env` or real client secrets.

### Mail delivery (Graph or SMTP)

Prefer one of:

1. **Microsoft Graph** — `MAIL_MAILER=microsoft-graph` plus `MICROSOFT_GRAPH_*` (or reuse `AZURE_AD_*`). App registration needs application permission **Mail.Send** with admin consent. `MAIL_FROM_ADDRESS` must be a user or shared mailbox the app can send as.
2. **M365 SMTP** — `MAIL_MAILER=smtp`, `MAIL_HOST=smtp.office365.com`, `MAIL_PORT=587`, `MAIL_SCHEME=tls`, plus mailbox username/password (or app password per district policy).

Local/dev: keep `MAIL_MAILER=log` or `array` (tests).

## Entra SSO (web)

1. Register a confidential client in Entra ID.
2. Add redirect URI → `{APP_URL}/auth/entra/callback`.
3. Set `AZURE_AD_*` in `.env`.
4. Create the person in `dc_user` (seed includes `district.admin@example.com` as District Admin).
5. Visit `/login` → Entra authorize → callback exchanges the code → **email claim** → `User::findActiveByEmail`.
6. After a successful match, the app reads first name, last name, display name, and title from Entra. ID-token claims are used when present (`given_name` / `family_name` / `name` / `jobTitle`). Silent SSO often omits optional claims, so login also requests Graph **`User.Read`** and reads `GET /me` **`givenName`**, **`surname`**, **`displayName`**, and **`jobTitle`**. When a returned value differs from the stored `dc_user` field, that field is updated. If Entra omits a field, the stored value is left unchanged. Matching is still by email; no Entra object ID is stored.

Missing or disabled users see "contact district admin." No Entra OID is written to the database. Grant the app registration delegated Microsoft Graph **`User.Read`** and consent it. Optionally add the ID-token optional claim `jobTitle`.

After deploying this change, run `php artisan migrate --force` so `dc_user.title` exists on the production database.

Routes:

- `GET /auth/entra/redirect`
- `GET /auth/entra/callback`
- `POST /logout`

## Branding / logo

- Config defaults: `config/branding.php` + `BRANDING_*` env.
- Runtime setting: `dc_setting.logo_path` (seeded to `images/logo-placeholder.svg`).
- District Admins can change it under **Admin → Branding** (path/URL or image upload to the public disk).
- Consumed by Blade layout (`resources/views/layouts/app.blade.php`) and `App\Mail\SampleDigestMail` / `emails.digest-sample`.
- Uploads are stored on the public disk as `storage/app/public/branding/...`. The public URL is `/storage/branding/...` (`Branding` resolves via the public disk). Laravel serves that URL from `PublicBrandingLogoController`, so the header and email logo work even when `php artisan storage:link` has not been run. `storage:link` is still optional; if `public/storage` exists, Apache can serve the file directly.

## Task engine & school UX

Services under `app/Services/Tasks/`:

| Service | Role |
| --- | --- |
| `TaskDefinitionService` | Create/update definitions (future due, school vs selected schools, school\|individual completion, none\|monthly\|yearly fixed calendar) |
| `TaskMaterializer` | Upsert `dc_task_instance` for target schools / periods |
| `TaskCompletionService` | School mode = one completion clears instance; individual = per assignee |
| `TaskQueryService` / `UserAuthorization` / `TaskDisplayStatus` | My tasks, school status, due soon (≤7 days), past due, origin edit rules |

Artisan (scheduled in `routes/console.php`, America/New_York):

```bash
php artisan dc:materialize-tasks
php artisan dc:materialize-tasks --dry-run
php artisan dc:send-reminder-digests
php artisan dc:send-reminder-digests --dry-run
php artisan dc:send-reminder-digests --date=2026-03-10
```

System cron should call `php artisan schedule:run` every minute (materialize 05:15; digests 07:00 Eastern).

School Blade routes (auth session, logo layout):

- `GET /school/my-tasks` — completable assigned tasks
- `POST /school/tasks/{taskInstance}/complete`
- `GET /school/status` — requires `can_view_school_status` (past due red, due soon flagged)
- `GET|POST /school/tasks/create` — school-origin create when `can_create_school_tasks`

School creators **cannot** edit/delete district-origin definitions or instances.

## District Admin dashboard & CRUD

Protected by `auth` + `district.admin` middleware. District Admin (`dc_user.is_district_admin`) may read and write. District View (`dc_user.is_district_view`) may open the same screens and is blocked from mutations on the server, including school-task create even when the user also holds a create-school-tasks role. Write controls are hidden for District View. Uses the shared Blade layout with logo and favicon. On/off settings use toggle switches; school multi-select stays checkboxes.

| Route | Purpose |
| --- | --- |
| `GET /admin` | School tiles (due ≤7 days + past due; **red** if any past due, else **green**) and schools × tasks status grid |
| `GET /admin/schools/{school}` | School page opened from the school name: users associated with that school and their roles. A school may have no manager. If a manager is set, that user must be District Admin or District View. |
| `GET /admin/schools/{school}/print` | Printable uncompleted pending / due-soon / past-due report |
| `GET /admin/users/{user}` | User detail page: identity, District Admin / District View / Disabled, and assigned roles |
| `/admin/schools`, `/admin/tasks`, `/admin/users`, `/admin/roles`, `/admin/assignments` | CRUD (soft deactivate/disable where applicable) |
| `GET|PUT /admin/branding` | Logo and favicon path or upload → `dc_setting.logo_path` / `dc_setting.favicon_path` |
| `GET|POST /admin/import`, `GET /admin/import/template/{kind}` | CSV import for schools, users, district tasks, and role assignments |

Task create/update goes through `TaskDefinitionService` (materializes instances).

CSV headers (case-insensitive; UTF-8; comma or semicolon):

- **Schools:** required `name`; optional `code`, `is_active`, `sort_order`. Match existing rows by `code` when present, otherwise exact `name`.
- **Users:** required `first_name`, `last_name`, `email`; optional `display_name`, `title`, `is_disabled`, `is_district_admin`, `is_district_view`. Match by email. Do **not** include Entra object IDs. District Admin and District View are app-managed flags and cannot both be set. If the `title` column is absent, existing titles are left unchanged.
- **District tasks:** required `title`, `target_role`, `completion_mode`, `school_target_mode`, `anchor_due_date`, `recurrence`; optional `description`, `school_codes` (semicolon-separated), `recurrence_end_date`, `horizon_months`, `is_active`. Each valid row creates a district-origin definition and materializes instances. The Add district task screen also accepts this CSV.
- **Role assignments:** required `email`, `role`; optional `school_code`, `is_active`. Match the user by email and the role by name. School-scoped roles require `school_code`; district-scoped roles must leave it empty. Do **not** include Entra object IDs.

Valid rows are saved. Invalid rows are skipped and listed with the CSV line number.

## SharePoint Option B — SPFx + `GET /api/me/tasks`

The SPFx package lives in **`sharepoint/`** (same repo). The web part acquires an Entra token via `AadHttpClient` and calls:

```http
GET /api/me/tasks
Authorization: Bearer <access_token>
```

Middleware: `App\Http\Middleware\ValidateEntraJwt` → `App\Services\EntraJwtVerifier`

### JWT / policy notes

- **Production path:** RS256 signature verified against tenant JWKS (`AZURE_AD_JWKS_URI`) using `firebase/php-jwt` — **no client secret** required for verification.
- Enforce **audience**, **issuer** (v2.0 and `sts.windows.net/{tenant}/` accepted), **tenant (`tid`)**, **exp/nbf**; map identity by **email / preferred_username / upn** only.
- **Never** trust a client-supplied user id; bind to `dc_user` the same way as web SSO.
- Returns the caller’s **assigned open** tasks with the same rules as My tasks (`display_status`, due-soon ≤7 days, past-due styling).
- `AZURE_AD_ALLOW_UNVERIFIED_JWT=true` is for local stubs / PHPUnit only — never in production.
- CORS: set `CORS_ALLOWED_ORIGINS` to the flcoe.org SharePoint host(s) and local workbench (`https://localhost:4321`).

Response shape:

```json
{
  "user": { "id": 1, "email": "...", "display_name": "...", "title": "...", "is_district_admin": false, "capabilities": {} },
  "tasks": [ { "id": 1, "title": "...", "due_date": "2026-03-15", "display_status": "due_soon", "school": { "id": 1, "name": "..." } } ],
  "meta": { "contract": "GET /api/me/tasks", "timezone": "America/New_York", "due_soon_days": 7 }
}
```

### Entra app registration (flcoe.org tenant)

Use **two** app registrations (or one API + one SPFx client):

1. **District Checklist API** (Laravel)
   - Expose an Application ID URI, e.g. `api://{api-client-id}`.
   - Add a delegated scope such as `access_as_user` (“Access District Checklist as the signed-in user”).
   - Set `AZURE_AD_API_AUDIENCE` to that Application ID URI (or the API client ID if that is what tokens use for `aud`).
   - Keep web SSO (`AZURE_AD_CLIENT_ID` / secret) configured for the Blade app as usual.
2. **SharePoint / SPFx client**
   - The SPFx solution requests `webApiPermissionRequests` for resource **District Checklist API** / scope **access_as_user** (see `sharepoint/config/package-solution.json`).
   - After deploying the `.sppkg`, a SharePoint admin must **approve** the API permission in the SharePoint admin center (API access).

Optional: reuse one registration for web + API if your tenant policy allows; still expose an API scope and set audience accordingly.

### CORS

```env
CORS_ALLOWED_ORIGINS=https://flcoe.sharepoint.com,https://localhost:4321
# Optional patterns, e.g. #^https://.*\.sharepoint\.com$#
CORS_ALLOWED_ORIGIN_PATTERNS=
```

### Deploy SPFx to the flcoe.org tenant

Requirements: Node **22.x** (see `sharepoint/package.json` engines), gulp toolchain.

```bash
cd sharepoint
npm install
npm run build          # gulp bundle
npm run build:ship     # gulp bundle --ship && gulp package-solution --ship
```

Artifact (from the SPFx project root): `sharepoint/solution/district-checklist-spfx.sppkg` → repo path `sharepoint/sharepoint/solution/district-checklist-spfx.sppkg`.

1. Upload the `.sppkg` to the tenant **App Catalog**.
2. Enable the app / deploy for the organization (tenant-scoped; `skipFeatureDeployment: true`).
3. Approve **District Checklist API** → `access_as_user` under SharePoint admin → API access.
4. Add the **My District Checklist tasks** web part to a page.
5. Edit web part properties:
   - **API base URL** — Laravel origin, e.g. `https://checklist.flcoe.org` (no trailing slash)
   - **API resource** — Application ID URI, e.g. `api://{api-client-id}`

More detail: [`sharepoint/README.md`](sharepoint/README.md).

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

## Project layout

| Path | Role |
| --- | --- |
| `app/Http/Controllers/Auth/EntraOidcController.php` | OIDC redirect/callback/logout |
| `app/Http/Controllers/Api/MeTasksController.php` | `/api/me/tasks` |
| `app/Http/Controllers/School/*` | My tasks, school status, create school task |
| `app/Http/Controllers/Admin/*` | District Admin dashboard, CRUD, print, branding |
| `app/Http/Middleware/EnsureDistrictAdmin.php` | `district.admin` gate |
| `app/Services/Admin/AdminDashboardService.php` | Tiles, status grid, print report |
| `app/Services/Tasks/*` | Task engine |
| `app/Console/Commands/MaterializeTaskInstancesCommand.php` | `dc:materialize-tasks` |
| `app/Console/Commands/SendReminderDigestsCommand.php` | `dc:send-reminder-digests` |
| `app/Services/Notifications/*` | Digest assembler + send + buckets |
| `app/Mail/ReminderDigestMail.php` | Branded daily digest (logo) |
| `app/Mail/Transport/MicrosoftGraphTransport.php` | Graph `sendMail` transport |
| `app/Http/Middleware/ValidateEntraJwt.php` | Bearer JWT gate (JWKS) |
| `app/Services/EntraJwtVerifier.php` | RS256 verify via Entra JWKS |
| `app/Services/EntraOidcClient.php` | Authorize URL + code exchange |
| `config/cors.php` | SharePoint origin allowlist for `/api/*` |
| `sharepoint/` | SPFx My Tasks web part (Option B) |
| `app/Services/Branding.php` | Logo URL resolution |
| `config/entra.php` / `config/branding.php` | Env-backed config |
| `database/migrations/2026_03_01_*` | `dc_*` schema |

## Reminder email digests

- **One email per person per day** (not one per task).
- Incomplete assigned tasks: buckets **d7 / d3 / d1** (exactly 7 / 3 / 1 day before due) and **overdue** (every day after due until complete).
- Dedupe via **`dc_notification_log`** unique on `(user_id, task_instance_id, reminder_bucket, digest_date)`.
- Logo from `Branding` / `dc_setting.logo_path` in `emails/reminder-digest`.
- Disabled users and already-completed (for that person) tasks are excluded.

## SharePoint package location

SPFx source is under `sharepoint/` in this repository (not a sibling package) so API contract and embed UI version together.
