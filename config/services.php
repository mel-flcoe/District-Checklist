<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Microsoft Entra ID — prefer config/entra.php for app code.
    | Mirrored here for Laravel conventions / future Socialite wiring.
    */
    'azure' => [
        'client_id' => env('AZURE_AD_CLIENT_ID'),
        'client_secret' => env('AZURE_AD_CLIENT_SECRET'),
        'redirect' => env('AZURE_AD_REDIRECT_URI', env('APP_URL').'/auth/entra/callback'),
        'tenant' => env('AZURE_AD_TENANT_ID'),
    ],

    /*
    | Microsoft Graph sendMail — used when MAIL_MAILER=microsoft-graph.
    | App registration needs application permission Mail.Send (admin consent).
    | Sender mailbox is MAIL_FROM_ADDRESS (must be a real user/shared mailbox).
    */
    'microsoft_graph' => [
        'tenant_id' => env('MICROSOFT_GRAPH_TENANT_ID', env('AZURE_AD_TENANT_ID')),
        'client_id' => env('MICROSOFT_GRAPH_CLIENT_ID', env('AZURE_AD_CLIENT_ID')),
        'client_secret' => env('MICROSOFT_GRAPH_CLIENT_SECRET', env('AZURE_AD_CLIENT_SECRET')),
        'save_to_sent_items' => env('MICROSOFT_GRAPH_SAVE_TO_SENT_ITEMS', false),
    ],

];
