# District Checklist — SharePoint Option B (SPFx)

SPFx **1.21.1** React web part that shows the **signed-in user’s** District Checklist tasks.

Flow:

1. `AadHttpClient` acquires an Entra access token for the configured API resource (Application ID URI).
2. Browser calls Laravel `GET {apiBaseUrl}/api/me/tasks` with `Authorization: Bearer …`.
3. Laravel verifies the JWT against tenant JWKS, binds the user by **email/UPN** to `dc_user`, and returns that user’s tasks only (never a client-supplied user id).

## Prerequisites

- Node.js **22.14+** (&lt; 23) — see `package.json` `engines`
- Access to the flcoe.org tenant App Catalog
- Laravel API deployed with Entra API audience + CORS configured (root README)

## Configure Laravel

```env
AZURE_AD_TENANT_ID=<flcoe-tenant-guid>
AZURE_AD_API_AUDIENCE=api://<api-app-client-id>
# defaults usually fine:
# AZURE_AD_JWKS_URI=https://login.microsoftonline.com/<tenant>/discovery/v2.0/keys
AZURE_AD_ALLOW_UNVERIFIED_JWT=false

CORS_ALLOWED_ORIGINS=https://flcoe.sharepoint.com,https://localhost:4321
```

## Entra registration checklist

| Item | Value |
| --- | --- |
| API app display name | Must match `webApiPermissionRequests.resource` → **District Checklist API** |
| Application ID URI | e.g. `api://{api-client-id}` → web part **API resource** property |
| Exposed scope | `access_as_user` (delegated) |
| Token `aud` | Must equal `AZURE_AD_API_AUDIENCE` |
| Optional email claim | Ensure tokens include `email`, `preferred_username`, or email-shaped `upn` |

## Build & package

```bash
npm install
npm run build          # gulp bundle
npm run serve          # local workbench (HTTPS :4321)
npm run build:ship     # production bundle + .sppkg
```

Ship package path (after `build:ship`):

`sharepoint/solution/district-checklist-spfx.sppkg`

(relative to this `sharepoint/` project folder)

## Deploy to flcoe.org

1. Upload `.sppkg` to the tenant **App Catalog** → deploy / enable.
2. SharePoint admin center → **API access** → approve **District Checklist API** / `access_as_user`.
3. Add **My District Checklist tasks** to a modern page.
4. Set web part properties:
   - **API base URL** — e.g. `https://checklist.flcoe.org`
   - **API resource** — e.g. `api://{api-app-client-id}`

## UI rules

Matches school UX:

- Columns: title, school, due date, status
- `past_due` — red badge / row tint
- `due_soon` — amber badge (due within 7 days inclusive, America/New_York)
- `pending` — muted badge

## Scripts

| Script | Command |
| --- | --- |
| `npm run build` | `gulp bundle` |
| `npm run build:ship` | `gulp bundle --ship && gulp package-solution --ship` |
| `npm run package` | `gulp package-solution --ship` |
| `npm run serve` | `gulp serve` |
| `npm run clean` | `gulp clean` |
