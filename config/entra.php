<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Microsoft Entra ID (Azure AD) OIDC
    |--------------------------------------------------------------------------
    |
    | Confidential client for the web app (authorization code flow).
    | Users are bound by email claim (or email-shaped UPN) to dc_user.
    | Do NOT store Entra object IDs on dc_user.
    | On login, first name, last name, display name, and title are read from ID-token
    | claims when present, otherwise from Microsoft Graph GET /me using a User.Read
    | access token. Silent SSO often omits optional ID-token claims; User.Read is
    | required for that path. A missing field leaves the stored dc_user value unchanged.
    |
    */

    'tenant_id' => env('AZURE_AD_TENANT_ID'),
    'client_id' => env('AZURE_AD_CLIENT_ID'),
    'client_secret' => env('AZURE_AD_CLIENT_SECRET'),
    'redirect_uri' => env('AZURE_AD_REDIRECT_URI', env('APP_URL').'/auth/entra/callback'),

    /*
    | Scopes requested during interactive and silent login.
    | EntraOidcClient always adds Graph User.Read so /me can return names and jobTitle
    | when the ID token omits those claims (common on silent SSO).
    */
    'scopes' => array_filter(array_map('trim', explode(' ', env(
        'AZURE_AD_SCOPES',
        'openid profile email offline_access User.Read'
    )))),

    /*
    |--------------------------------------------------------------------------
    | API (SharePoint Option B / SPFx)
    |--------------------------------------------------------------------------
    |
    | SPFx acquires an Entra access token and calls GET /api/me/tasks with
    | Authorization: Bearer <token>. Validate issuer, audience, tenant,
    | signature (JWKS), and expiry, then map identity by email claim only.
    |
    */

    'api' => [
        'audience' => env('AZURE_AD_API_AUDIENCE', env('AZURE_AD_CLIENT_ID')),
        'issuer' => env(
            'AZURE_AD_ISSUER',
            env('AZURE_AD_TENANT_ID')
                ? 'https://login.microsoftonline.com/'.env('AZURE_AD_TENANT_ID').'/v2.0'
                : null
        ),
        'jwks_uri' => env(
            'AZURE_AD_JWKS_URI',
            env('AZURE_AD_TENANT_ID')
                ? 'https://login.microsoftonline.com/'.env('AZURE_AD_TENANT_ID').'/discovery/v2.0/keys'
                : null
        ),
        /*
        | When true, middleware skips JWKS cryptographic verification and
        | audience/issuer checks (local stub / PHPUnit only). Keep false in
        | production — EntraJwtVerifier verifies RS256 against JWKS.
        */
        'allow_unverified_jwt' => (bool) env('AZURE_AD_ALLOW_UNVERIFIED_JWT', false),
    ],

    'authorize_url' => env(
        'AZURE_AD_AUTHORIZE_URL',
        env('AZURE_AD_TENANT_ID')
            ? 'https://login.microsoftonline.com/'.env('AZURE_AD_TENANT_ID').'/oauth2/v2.0/authorize'
            : null
    ),

    'token_url' => env(
        'AZURE_AD_TOKEN_URL',
        env('AZURE_AD_TENANT_ID')
            ? 'https://login.microsoftonline.com/'.env('AZURE_AD_TENANT_ID').'/oauth2/v2.0/token'
            : null
    ),

];
