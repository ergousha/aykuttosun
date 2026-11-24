<?php

declare(strict_types=1);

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
    | Giden HTTP istekleri yalnızca bu adreslere yapılabilir (TG-SEC-16, docs/uygulama-plani.md §4.10).
    | App\Support\Http\OutboundAllowlist uygular; biçimler o sınıfın açıklamasındadır. Yeni bir dış servis
    | ekleyen modül adresini buraya gerekçesiyle ekler. OUTBOUND_ALLOWLIST_EXTRA (virgülle ayrılmış) yalnızca
    | ortama özel adresler içindir (ör. yerel taklit sunucular).
    */
    'outbound_allowlist' => array_values(array_filter([
        // Parola sızıntı denetimi (TG-SEC-01): Password::uncompromised(), k-anonimlik aralık sorgusu.
        'api.pwnedpasswords.com',
        ...explode(',', (string) env('OUTBOUND_ALLOWLIST_EXTRA', '')),
    ])),

];
