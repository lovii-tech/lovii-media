<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Service Tokens (one prod service serves stg + prod)
    |--------------------------------------------------------------------------
    |
    | Each token maps to a contour env. Requests authenticate via
    | `Authorization: Bearer <token>` and the resolved env selects the storage
    | prefix (stg/ or prod/) and the `env` field persisted on media records.
    | Tokens must be distinct; never cross contours.
    |
    */
    'tokens' => [
        'stg' => env('MEDIA_TOKEN_STG', ''),
        'prod' => env('MEDIA_TOKEN_PROD', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Storage
    |--------------------------------------------------------------------------
    */
    'storage_disk' => env('STORAGE_DISK', 'local'),
    'storage_root' => env('STORAGE_LOCAL_ROOT', storage_path('app/media')),
    'public_base_url' => rtrim((string) env('MEDIA_PUBLIC_BASE_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/media'), '/'),

    /*
    |--------------------------------------------------------------------------
    | Upload / Processing
    |--------------------------------------------------------------------------
    */
    'max_upload_bytes' => (int) env('MEDIA_MAX_UPLOAD_BYTES', 10 * 1024 * 1024), // 10 MB
    'allowed_mimes' => ['image/jpeg', 'image/png', 'image/webp'],
    'allowed_purposes' => ['catalog_product', 'merchant_logo'],

    'image' => [
        'max_width' => 1200,
        'max_height' => 1200,
        'format' => 'webp',
        'quality' => 82,
    ],

    /*
    |--------------------------------------------------------------------------
    | Import (remote fetch)
    |--------------------------------------------------------------------------
    */
    'import_timeout_seconds' => (int) env('MEDIA_IMPORT_TIMEOUT', 5),
    'import_max_bytes' => (int) env('MEDIA_IMPORT_MAX_BYTES', 5 * 1024 * 1024), // 5 MB
    // Hostname must match one of these suffixes (leading dot = subdomain match).
    'import_allowed_host_suffixes' => [
        '.moysklad.ru',
        'moysklad.ru',
    ],
];
