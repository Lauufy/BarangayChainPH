<?php

return [
    'xendit' => [
        'secret_key' => preg_match('/\Axnd_development_\S+\z/', (string) env('XENDIT_SECRET_KEY'))
            ? env('XENDIT_SECRET_KEY') : null,
        'webhook_token' => env('XENDIT_WEBHOOK_TOKEN'),
        'channels' => array_values(array_intersect(
            ['GCASH', 'PAYMAYA', 'CARDS', 'QRPH'],
            array_map('trim', explode(',', (string) env('XENDIT_ENABLED_CHANNELS', '')))
        )),
    ],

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

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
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

    'recaptcha' => [
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'textbee' => [
        'key' => env('TEXTBEE_API_KEY'),
        'device' => env('TEXTBEE_DEVICE_ID'),
    ],

    'tesseract' => [
        'path' => env('TESSERACT_PATH', '/usr/bin/tesseract'),
    ],

];
