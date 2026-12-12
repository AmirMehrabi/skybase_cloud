<?php

return [

    'invoice_pdf' => ['browser' => env('INVOICE_PDF_BROWSER', '/usr/bin/google-chrome')],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'hostnames' => array_values(array_filter(array_map('trim', explode(',', (string) env('TURNSTILE_HOSTNAMES', parse_url(env('APP_URL', 'https://skybase.app'), PHP_URL_HOST) ?: 'skybase.app'))))),
    ],

    'golestan' => [
        'enabled' => env('GOLESTAN_ENABLED', false),
        'username' => env('GOLESTAN_USERNAME'),
        'password' => env('GOLESTAN_PASSWORD'),
    ],

    'sbuk_erp' => [
        'enabled' => env('SBUK_ERP_ENABLED', false),
        'base_url' => env('SBUK_ERP_BASE_URL', 'https://erp.uk.ac.ir'),
        'service_id' => env('SBUK_ERP_SERVICE_ID', 2112),
        'token' => env('SBUK_ERP_TOKEN'),
        'connect_timeout' => env('SBUK_ERP_CONNECT_TIMEOUT', 10),
        'timeout' => env('SBUK_ERP_TIMEOUT', 120),
    ],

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

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'leads_chat_id' => env('TELEGRAM_LEADS_CHAT_ID'),
    ],

];
