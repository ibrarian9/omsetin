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

    'nine_router' => [
        'base_url' => env('NINEROUTER_BASE_URL', 'https://herbalcarebytasya.my.id/v1'),
        'api_key' => env('NINEROUTER_API_KEY', ''),
        'model' => env('NINEROUTER_MODEL', 'ag/gemini-2.5-flash'),
        'timeout' => (int) env('NINEROUTER_TIMEOUT', 45),
        'allow_private_urls' => filter_var(
            env('NINEROUTER_ALLOW_PRIVATE_URLS', false),
            FILTER_VALIDATE_BOOL
        ),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/auth/google/callback'),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', env('VITE_FIREBASE_PROJECT_ID')),
    ],

    'whatsapp_bridge' => [
        'enabled' => filter_var(env('WA_BRIDGE_ENABLED', true), FILTER_VALIDATE_BOOL),
        'url' => env('WA_BRIDGE_URL', 'http://127.0.0.1:3100'),
        'secret' => env('WA_BRIDGE_SECRET', 'omsetin-local-wa-bridge-secret'),
        'timeout' => (int) env('WA_BRIDGE_TIMEOUT', 25),
        'timezone' => env('WA_BRIDGE_TIMEZONE', 'Asia/Jakarta'),
    ],

];
