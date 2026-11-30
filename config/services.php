<?php

declare(strict_types=1);

use App\Domain\WhatsApp\WhatsAppSettings;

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
    | WhatsApp Business (Cloud API) ortam değişkeni yedekleri (TG §4 gizli bilgi tablosu: "sunucudaki .env"). Panelde
    | Site › WhatsApp Ayarları'ndan girilen değer (settings tablosu, şifreli; TG-CFG-09) her zaman önceliklidir;
    | ayar boşsa buradaki değer kullanılır (App\Support\WhatsApp\WhatsAppConfig, docs/kararlar.md K-D2-02).
    */
    'whatsapp' => [
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'graph_base_url' => env('WHATSAPP_GRAPH_BASE_URL'),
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
        // WhatsApp Cloud API (TG-APP-17): üretimde yalnızca graph.facebook.com; yerelde ve testte yalnızca taklit;
        // hazırlık ortamında hiçbiri (TG-CFG-10, docs/kararlar.md K-D2-03).
        ...WhatsAppSettings::outboundHostsFor((string) env('APP_ENV', 'production')),
        ...explode(',', (string) env('OUTBOUND_ALLOWLIST_EXTRA', '')),
    ])),

];
