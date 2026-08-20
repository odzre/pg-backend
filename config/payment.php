<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Upstream Payment Provider (SNAP) Configuration
    |--------------------------------------------------------------------------
    |
    | Default values are read from the environment. These can be overridden at
    | runtime from the admin panel (stored in the `provider_settings` table),
    | which allows switching sandbox/production without a redeploy.
    |
    | NOTE: the provider's brand name is intentionally omitted from public
    | facing code, routes and responses. Internal identifiers are generic.
    |
    */

    'provider' => [
        'environment' => env('PAYMENT_PROVIDER_ENV', 'sandbox'),

        // Base URL (sandbox/production) — overridable from admin panel.
        'base_url' => env('PAYMENT_PROVIDER_BASE_URL', 'https://rising-dev.pakailink.id'),

        'client_id' => env('PAYMENT_PROVIDER_CLIENT_ID'),
        'client_secret' => env('PAYMENT_PROVIDER_CLIENT_SECRET'),
        'partner_id' => env('PAYMENT_PROVIDER_PARTNER_ID'),
        'channel_id' => env('PAYMENT_PROVIDER_CHANNEL_ID'),

        // RSA private key used for the asymmetric signature (access token).
        'private_key' => env('PAYMENT_PROVIDER_PRIVATE_KEY'),

        // RSA public key registered with the provider (used for verification).
        'public_key' => env('PAYMENT_PROVIDER_PUBLIC_KEY'),

        // HTTP client behaviour.
        'timeout' => env('PAYMENT_PROVIDER_TIMEOUT', 30),
        'connect_timeout' => env('PAYMENT_PROVIDER_CONNECT_TIMEOUT', 10),

        // Access-token caching.
        'token_cache_key' => 'payment:access_token',
        'token_ttl_buffer' => env('PAYMENT_PROVIDER_TOKEN_TTL_BUFFER', 60),

        // SNAP endpoints (called server-to-server only, never exposed to clients).
        'endpoints' => [
            'access_token' => '/snap/v1.0/access-token/b2b',
            'generate_qris' => '/snap/v1.0/qr/qr-mpm-generate',
            'inquiry_qris' => '/snap/v1.0/qr/qr-mpm-status',
            'create_va' => '/snap/v1.0/transfer-va/create-va',
            'inquiry_va' => '/snap/v1.0/transfer-va/create-va-status',
            'create_emoney' => '/snap/v1.0/payment/emoney',
            'inquiry_emoney' => '/snap/v1.0/payment/emoney-status',
        ],

        // Response codes considered successful (prefix match). Confirm the exact
        // codes against the provider's latest documentation.
        'success_codes' => ['200'],

        // Service code per SNAP (confirm the exact value for each method).
        'service_codes' => [
            'qris' => '54',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Internal Admin Fee
    |--------------------------------------------------------------------------
    |
    | The fee charged on top of the provider's own fee. Type is either
    | "percentage" or "fixed". Overridable from the admin panel.
    |
    */

    'fee' => [
        'type' => env('PAYMENT_ADMIN_FEE_TYPE', 'percentage'),
        'value' => env('PAYMENT_ADMIN_FEE_VALUE', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | QRIS
    |--------------------------------------------------------------------------
    */

    'qris' => [
        'expiry_minutes' => env('PAYMENT_QRIS_EXPIRY_MINUTES', 15),
        'inquiry_after_minutes' => env('PAYMENT_QRIS_INQUIRY_AFTER_MINUTES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Callback (our own webhook endpoints)
    |--------------------------------------------------------------------------
    */

    'callback' => [
        'base_url' => env('PAYMENT_CALLBACK_BASE_URL', env('APP_URL')),

        // Webhook tunggal (API v2) untuk semua channel: qris, va, emoney.
        'path' => '/api/v2/webhook',

        // Legacy (API v1) — per-channel callback paths.
        'qris_path' => '/api/v1/webhook/qris/callback',
        'va_path' => '/api/v1/webhook/va/callback',
        'emoney_path' => '/api/v1/webhook/emoney/callback',
    ],

    /*
    |--------------------------------------------------------------------------
    | Settlement
    |--------------------------------------------------------------------------
    |
    | Internal T+1 settlement of funds to the user. Scheduled via the console
    | scheduler; the schedule time can be configured from the admin panel.
    |
    */

    'settlement' => [
        'cycle' => env('PAYMENT_SETTLEMENT_CYCLE', 'T+1'),
        'schedule_time' => env('PAYMENT_SETTLEMENT_SCHEDULE_TIME', '01:00'),
        'timezone' => env('PAYMENT_SETTLEMENT_TIMEZONE', 'Asia/Jakarta'),
    ],

];
