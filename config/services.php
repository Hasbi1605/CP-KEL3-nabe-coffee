<?php

return [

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

    'ai' => [
        'url' => env('PYTHON_AI_SERVICE_URL'),
        'connect_timeout' => (float) env('PYTHON_AI_CONNECT_TIMEOUT', 2.0),
        'timeout' => (float) env('PYTHON_AI_TIMEOUT', 4.0),
    ],

    /*
    |----------------------------------------------------------------------
    | Gateway WhatsApp (Baileys, tugas 7.3)
    |----------------------------------------------------------------------
    |
    | 'enabled' false berarti tidak ada pesan yang dikirim; pengiriman
    | dicatat sebagai gagal beserta tautan wa.me sebagai fallback.
    | Service Node.js Baileys berjalan terpisah, lihat docs/whatsapp-baileys.md.
    |
    */
    'whatsapp' => [
        'enabled' => env('WHATSAPP_ENABLED', false),
        'gateway_url' => env('WHATSAPP_GATEWAY_URL', 'http://127.0.0.1:3001'),
        'secret' => env('WHATSAPP_GATEWAY_SECRET'),
        'timeout' => env('WHATSAPP_TIMEOUT', 5),
        'fake' => env('WHATSAPP_FAKE_GATEWAY', false),
    ],

];
