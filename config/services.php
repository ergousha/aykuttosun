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

    /*
    | Katılım talebi formunun bot doğrulaması: Cloudflare Turnstile (TG-APP-15, docs/kararlar.md K-D1-04).
    | driver: "cloudflare" (gerçek parçacık + siteverify) veya "fake" (dış istek yok; APP_ENV=testing varsayılanı,
    | senaryo ve Pest testleri, TG-TST-06). Üretimde "fake" yok sayılır. Üretim dışında anahtar verilmezse
    | Cloudflare'in her zaman geçen test anahtarları kullanılır (gerçek koruma sağlamaz).
    */
    'turnstile' => [
        'driver' => env('TURNSTILE_DRIVER', env('APP_ENV', 'production') === 'testing' ? 'fake' : 'cloudflare'),
        'site_key' => env('TURNSTILE_SITE_KEY', env('APP_ENV', 'production') === 'production' ? null : '1x00000000000000000000AA'),
        'secret_key' => env('TURNSTILE_SECRET_KEY', env('APP_ENV', 'production') === 'production' ? null : '1x0000000000000000000000000000000AA'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    | Yönetim › İş Kuyruğu ve Özet bileşeni için herkese açık GitHub deposunun salt okunur REST API erişimi
    | (docs/kararlar.md K-ED-09). Test ortamında (APP_ENV=testing) varsayılan kapalıdır (TG-TST-06); testler
    | açıkça etkinleştirip Http::fake() ile taklit eder.
    */
    'github' => [
        'enabled' => (bool) env('GITHUB_ISSUES_ENABLED', env('APP_ENV', 'production') !== 'testing'),
        'repository' => (string) env('GITHUB_REPOSITORY', 'ergousha/aykuttosun'),
        'cache_ttl' => (int) env('GITHUB_ISSUES_CACHE_TTL', 300),
        'stale_ttl' => (int) env('GITHUB_ISSUES_STALE_TTL', 86_400),
        'timeout' => (int) env('GITHUB_ISSUES_TIMEOUT', 5),
        'max_pages' => (int) env('GITHUB_ISSUES_MAX_PAGES', 5),
        'refresh_cooldown' => (int) env('GITHUB_ISSUES_REFRESH_COOLDOWN', 30),
    ],

    /*
    | Zoom Server-to-Server OAuth + Meeting SDK (#66, Epic #41).
    | Birincil kaynak paneldeki şifreli `settings` tablosudur (Site › Zoom Ayarları, TG-CFG-09);
    | aşağıdaki ortam değişkenleri .env yedeği olarak kullanılır.
    */
    'zoom' => [
        'enabled' => (bool) env('ZOOM_ENABLED', false),
        'account_id' => env('ZOOM_ACCOUNT_ID'),
        'client_id' => env('ZOOM_CLIENT_ID'),
        'client_secret' => env('ZOOM_CLIENT_SECRET'),
        'host_user_id' => (string) env('ZOOM_HOST_USER_ID', 'me'),
        'sdk_client_id' => env('ZOOM_SDK_CLIENT_ID'),
        'sdk_client_secret' => env('ZOOM_SDK_CLIENT_SECRET'),
        'webhook_secret_token' => env('ZOOM_WEBHOOK_SECRET_TOKEN'),
        'join_window_minutes' => (int) env('ZOOM_JOIN_WINDOW_MINUTES', 15),
        'oauth_base_url' => (string) env('ZOOM_OAUTH_BASE_URL', 'https://zoom.us'),
        'api_base_url' => (string) env('ZOOM_API_BASE_URL', 'https://api.zoom.us'),
        'timeout' => (int) env('ZOOM_TIMEOUT', 10),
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
        // Katılım talebi formunun bot doğrulaması (TG-APP-15): Cloudflare Turnstile siteverify (K-D1-04).
        'challenges.cloudflare.com',
        // Yönetim › İş Kuyruğu (K-ED-09): herkese açık deponun salt okunur GitHub Issues listesi.
        'api.github.com',
        // Zoom Server-to-Server OAuth ve Meetings/Registrants API (#66, TG-SEC-16).
        'zoom.us',
        'api.zoom.us',
        ...explode(',', (string) env('OUTBOUND_ALLOWLIST_EXTRA', '')),
    ])),

];
