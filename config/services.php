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

    'notifications' => [
        'admin_email' => env('ADMIN_NOTIFICATION_EMAIL'),
    ],

    'ai' => [
        'url' => env('PYTHON_AI_SERVICE_URL'),
        'secret' => env('PYTHON_AI_SERVICE_SECRET'),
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
        'webhook_secret' => trim((string) env('WHATSAPP_WEBHOOK_SECRET', '')) ?: env('WHATSAPP_GATEWAY_SECRET'),
        'admin_group_jid' => env('WHATSAPP_ADMIN_GROUP_JID'),
        'timeout' => env('WHATSAPP_TIMEOUT', 5),
        'fake' => env('WHATSAPP_FAKE_GATEWAY', false),
    ],

    /*
    |----------------------------------------------------------------------
    | Bot Dispatcher Internal (Telegram & Email per cabang, tugas 7.1)
    |----------------------------------------------------------------------
    |
    | Notifikasi internal dikirim hanya ke grup Telegram dan email PIC
    | cabang terkait. Token bot dan chat ID tidak boleh di-hardcode.
    |
    */
    'telegram' => [
        'enabled' => env('TELEGRAM_ENABLED', false),
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
        'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
        'timeout' => (int) env('TELEGRAM_TIMEOUT', 5),
        'branch_chat_ids' => array_filter([
            1 => env('TELEGRAM_BRANCH_1_CHAT_ID'),
            2 => env('TELEGRAM_BRANCH_2_CHAT_ID'),
            3 => env('TELEGRAM_BRANCH_3_CHAT_ID'),
            4 => env('TELEGRAM_BRANCH_4_CHAT_ID'),
        ], fn (?string $value): bool => $value !== null && trim($value) !== ''),
    ],

    /*
    |----------------------------------------------------------------------
    | Cloudflare Turnstile (Anti-Bot Managed Mode)
    |----------------------------------------------------------------------
    */
    'turnstile' => [
        'enabled' => env('TURNSTILE_ENABLED', false),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
        'timeout' => (float) env('TURNSTILE_TIMEOUT', 4.0),
    ],

    /*
    |----------------------------------------------------------------------
    | Pengaman Kuota Email Harian & Lonjakan Reservasi (Anti-Spam)
    |----------------------------------------------------------------------
    */
    'email_budget' => [
        'daily_soft_limit' => (int) env('MAIL_DAILY_SOFT_LIMIT', 80),
        'per_recipient_daily' => (int) env('MAIL_DAILY_RECIPIENT_LIMIT', 3),
    ],

    'booking_protection' => [
        'max_active_per_identity' => (int) env('BOOKING_MAX_ACTIVE_PER_IDENTITY', 2),
        'circuit_breaker_window_minutes' => (int) env('BOOKING_CB_WINDOW_MINUTES', 10),
        'circuit_breaker_threshold' => (int) env('BOOKING_CB_THRESHOLD', 6),
        'circuit_breaker_unpaid_ratio' => (float) env('BOOKING_CB_UNPAID_RATIO', 0.5),
        'circuit_breaker_ttl_minutes' => (int) env('BOOKING_CB_TTL_MINUTES', 60),
        'stale_pending_hours' => (int) env('BOOKING_STALE_PENDING_HOURS', 24),
        'stale_pending_before_start_hours' => (int) env('BOOKING_STALE_BEFORE_START_HOURS', 2),
    ],

    'uploads' => [
        'max_private_bytes' => (int) env('UPLOADS_MAX_PRIVATE_BYTES', 1_073_741_824),
        'min_free_bytes' => (int) env('UPLOADS_MIN_FREE_BYTES', 1_500_000_000),
    ],

];
