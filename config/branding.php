<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Organization branding
    |--------------------------------------------------------------------------
    |
    | Logo is used in the web UI header and email templates.
    | Prefer an absolute URL (CDN/storage) or a path under public/.
    | Runtime override: dc_setting.logo_path (admin-configurable later).
    |
    */

    'logo_path' => env('BRANDING_LOGO_PATH', 'images/logo-placeholder.svg'),
    'favicon_path' => env('BRANDING_FAVICON_PATH', env('BRANDING_LOGO_PATH', 'images/logo-placeholder.svg')),
    'logo_alt' => env('BRANDING_LOGO_ALT', 'District Checklist'),
    'organization_name' => env('BRANDING_ORG_NAME', env('APP_NAME', 'District Checklist')),
    'application_name' => env('BRANDING_APP_NAME', env('APP_NAME', 'District Checklist')),
    'school_district_term' => env('BRANDING_SCHOOL_DISTRICT_TERM', 'School district'),

];
