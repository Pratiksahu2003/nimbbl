<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Nimbbl API Credentials
    |--------------------------------------------------------------------------
    |
    | Get your access_key and access_secret from Nimbbl Command Center:
    | https://docs.nimbbl.tech/command-center/developer-settings/credentials/
    |
    */

    'access_key' => env('NIMBBL_ACCESS_KEY'),

    'access_secret' => env('NIMBBL_ACCESS_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | API Settings
    |--------------------------------------------------------------------------
    |
    | Base URL and API version for Nimbbl REST APIs.
    | See: https://docs.nimbbl.tech/api-reference/introduction/
    |
    */

    'base_url' => env('NIMBBL_BASE_URL', 'https://api.nimbbl.tech/api/'),

    'api_version' => env('NIMBBL_API_VERSION', 'v3'),

    /*
    |--------------------------------------------------------------------------
    | Merchant Token Cache
    |--------------------------------------------------------------------------
    |
    | Merchant tokens are valid for 20 minutes. Cache them to avoid
    | generating a new token on every server-side API call.
    |
    */

    'merchant_token_cache_key' => env('NIMBBL_MERCHANT_TOKEN_CACHE_KEY', 'nimbbl.merchant_token'),

    'merchant_token_cache_ttl' => (int) env('NIMBBL_MERCHANT_TOKEN_CACHE_TTL', 1140),

    /*
    |--------------------------------------------------------------------------
    | Payload Encryption
    |--------------------------------------------------------------------------
    |
    | Optional AES-GCM payload encryption. Contact Nimbbl support to enable
    | this on your account before turning it on.
    |
    */

    'encrypt_payload' => (bool) env('NIMBBL_ENCRYPT_PAYLOAD', false),

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    */

    'log_file' => env('NIMBBL_LOG_FILE'),

    /*
    |--------------------------------------------------------------------------
    | Webhook & Callback Routes
    |--------------------------------------------------------------------------
    |
    | Set register_routes to false if you prefer to define routes yourself.
    | Middleware can include 'api', 'web', or custom webhook verification.
    |
    */

    'register_routes' => (bool) env('NIMBBL_REGISTER_ROUTES', true),

    'webhook_path' => env('NIMBBL_WEBHOOK_PATH', 'nimbbl/webhook'),

    'callback_path' => env('NIMBBL_CALLBACK_PATH', 'nimbbl/callback'),

    'route_middleware' => ['api'],

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    */

    'currency' => env('NIMBBL_CURRENCY', 'INR'),

    /*
    |--------------------------------------------------------------------------
    | Database Logging
    |--------------------------------------------------------------------------
    |
    | Store payment records and a separate activity log table for every API
    | call, webhook, callback, refund, and status change.
    |
    */

    'database' => [
        'enabled' => (bool) env('NIMBBL_DATABASE_LOGGING', true),
        'payments_table' => env('NIMBBL_PAYMENTS_TABLE', 'nimbbl_payments'),
        'logs_table' => env('NIMBBL_LOGS_TABLE', 'nimbbl_payment_logs'),
        'user_model' => env('NIMBBL_USER_MODEL', 'App\\Models\\User'),
        'user_foreign_key' => env('NIMBBL_USER_FOREIGN_KEY', 'user_id'),
        'auth_guard' => env('NIMBBL_AUTH_GUARD'),
        'hidden_log_keys' => [
            'token',
            'order_token',
            'access_secret',
            'access_key',
            'otp',
            'card_number',
            'cvv',
        ],
    ],

];
