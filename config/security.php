<?php

declare(strict_types=1);

/*
| Güvenlik ayarları (Dalga B1). Gerekçeler: docs/kararlar.md K-B1-… kayıtları.
|
| Güvenlik başlıkları App\Http\Middleware\SecurityHeaders, HTTPS yönlendirmesi App\Http\Middleware\ForceHttps,
| hatalı giriş koruması App\Support\Auth\LoginThrottle tarafından okunur.
*/
return [

    /*
    | HTTP istekleri HTTPS'e yönlendirilir (TG-SEC-09). Varsayılan: yalnızca production ortamında.
    | Yerelde (http://localhost:8080) ve testlerde kapalıdır.
    */
    'force_https' => (bool) env('FORCE_HTTPS', env('APP_ENV', 'production') === 'production'),

    // Strict-Transport-Security: 1 yıl (TG-SEC-09). Yalnızca HTTPS yanıtlarına eklenir.
    'hsts' => [
        'max_age' => 31_536_000,
        'include_subdomains' => true,
    ],

    'permissions_policy' => 'accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), '
        .'microphone=(), payment=(), usb=(), interest-cohort=()',

    // Yalnızca site içi gömülü Zoom odası (/etkinlikler/tevhidhane/*/katil) için kamera/mikrofon izni (#66, TG-SEC-09).
    'zoom_embed_permissions_policy' => 'accelerometer=(), camera=(self), geolocation=(), gyroscope=(), magnetometer=(), '
        .'microphone=(self), payment=(), usb=(), interest-cohort=()',

    /*
    | Content-Security-Policy (TG-SEC-09, docs/uygulama-plani.md §4.6).
    | "{nonce}" her istekte App\Support\Csp\CspNonce değeriyle değiştirilir. Bir modül yeni bir kaynağa
    | ihtiyaç duyarsa (ör. bot doğrulama) buraya gerekçesiyle ekler ve docs/kararlar.md'ye yazar.
    */
    'csp' => [
        // Ziyaretçi sitesi ve panel dışındaki her yanıt: nonce tabanlı katı politika.
        'site' => [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", '{nonce}'],
            'style-src' => ["'self'", '{nonce}'],
            'img-src' => ["'self'", 'data:'],
            'font-src' => ["'self'"],
            'connect-src' => ["'self'"],
            'media-src' => ["'self'"],
            // Eski sitedeki YouTube oynatma listeleri tıklanınca youtube-nocookie iframe'i ile açılır.
            'frame-src' => ['https://www.youtube-nocookie.com'],
            'manifest-src' => ["'self'"],
            'worker-src' => ["'self'"],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
        ],

        /*
        | Yalnızca /panel altında site politikasının ÜZERİNE yazılan yönergeler. Her gevşetmenin gerekçesi
        | docs/kararlar.md K-B1-09'dadır; gerçek Chrome'da ihlal denetimi: tests/Browser/csp-probe.mjs.
        */
        'panel' => [
            // Alpine.js (Livewire/Filament) ifadeleri new Function ile derler. Livewire'ın CSP güvenli
            // yapısı (csp_safe) Filament 5 ile çalışmaz (@js() çıktısındaki JSON.parse, bileşen @script
            // blokları). Satır içi <script> yine yalnızca nonce ile çalışır; dış kaynak yalnızca 'self'.
            'script-src' => ["'self'", '{nonce}', "'unsafe-eval'"],
            // Filament şablonlarındaki nonce'suz <style> blokları ve style="…" öznitelikleri. Nonce ile
            // 'unsafe-inline' birlikte verilemez (tarayıcı 'unsafe-inline'ı yok sayar); bu yüzden nonce yok.
            'style-src' => ["'self'", "'unsafe-inline'"],
            // "Önizle" (App\Filament\Actions\PreviewAction) imzalı önizleme sayfasını aynı kökenden iframe'de açar;
            // önizleme rotası da yalnızca 'self' tarafından çerçevelenebilir (K-B3-13).
            'frame-src' => ["'self'"],
            // Dosya yükleme alanı (FilePond, medya kütüphanesi ve MediaPicker "+" penceresi) seçilen görselin
            // önizlemesini blob: adresinden çizer ve görseli blob: Web Worker'da işler (K-BD-06). Vite kökeni
            // geliştirmede yine eklenir.
            'img-src' => ["'self'", 'data:', 'blob:'],
            'worker-src' => ["'self'", 'blob:'],
        ],

        /*
        | Yalnızca katılım talebi formu sayfasında (GET /etkinlik/{slug}/katilim) site politikasına EKLENEN kaynaklar:
        | Cloudflare Turnstile betiği ve doğrulama çerçevesi (TG-APP-15, docs/kararlar.md K-D1-04). Ekleyen:
        | App\Http\Middleware\AllowBotChallenge; sahte sürücüde (testler) eklenmez. Diğer sayfalarda üçüncü taraf yok.
        */
        'bot_challenge' => [
            'script-src' => ['https://challenges.cloudflare.com'],
            'frame-src' => ['https://challenges.cloudflare.com'],
        ],

        /*
        | Yalnızca site içi gömülü Zoom odası sayfasında (GET /etkinlikler/tevhidhane/{slug}/katil) uygulanan
        | Zoom Meeting SDK kaynakları (#66, TG-SEC-09). Ekleyen: App\Http\Middleware\AllowZoomEmbed.
        | Sitenin geri kalanı ve /panel hiçbir biçimde etkilenmez.
        |
        | CSP'de https://*.zoom.us yalnızca alt alan adlarını eşler; SDK'nin oturum bilgisi çağrısı
        | (POST https://zoom.us/api/v1/wc/info) için kök https://zoom.us, bölgesel Zoom uç noktaları için
        | zoom.com / *.zoom.com ve yedek SDK varlık CDN'i için dmogdx0jrul3u.cloudfront.net ayrıca eklenir.
        */
        'zoom_embed' => [
            'script-src' => [
                'https://source.zoom.us',
                'https://zoom.us',
                'https://dmogdx0jrul3u.cloudfront.net',
                "'wasm-unsafe-eval'",
                'blob:',
            ],
            'style-src' => [
                "'self'",
                "'unsafe-inline'",
                'https://source.zoom.us',
                'https://zoom.us',
                'https://*.zoom.us',
                'https://*.zoom.com',
            ],
            'connect-src' => [
                'https://source.zoom.us',
                'https://zoom.us',
                'https://*.zoom.us',
                'wss://*.zoom.us',
                'https://zoom.com',
                'https://*.zoom.com',
                'wss://*.zoom.com',
                'https://dmogdx0jrul3u.cloudfront.net',
                'blob:',
                'data:',
            ],
            'img-src' => [
                'https://source.zoom.us',
                'https://zoom.us',
                'https://*.zoom.us',
                'https://*.zoom.com',
                'https://dmogdx0jrul3u.cloudfront.net',
                'blob:',
                'data:',
            ],
            'font-src' => [
                'https://source.zoom.us',
                'https://zoom.us',
                'https://*.zoom.us',
                'https://*.zoom.com',
                'data:',
            ],
            'media-src' => [
                'https://zoom.us',
                'https://*.zoom.us',
                'https://*.zoom.com',
                'https://dmogdx0jrul3u.cloudfront.net',
                'blob:',
                'data:',
            ],
            'worker-src' => [
                "'self'",
                'https://source.zoom.us',
                'https://dmogdx0jrul3u.cloudfront.net',
                'blob:',
            ],
            'frame-src' => [
                'https://zoom.us',
                'https://*.zoom.us',
                'https://*.zoom.com',
            ],
        ],
    ],

    /*
    | Hatalı giriş koruması (TG-SEC-02): hesap ve IP bazında kademeli bekleme.
    | Her "threshold" hatalı denemede bir sonraki bekleme süresi uygulanır: 5 → 1 dk, 10 → 5 dk,
    | 15 → 15 dk, 20 ve sonrası her 5 denemede → 60 dk. Son hatalı denemeden "reset_after" saniye
    | sonra sayaç sıfırlanır.
    */
    'login_throttle' => [
        'threshold' => 5,
        'lockout_minutes' => [1, 5, 15, 60],
        'reset_after' => 24 * 60 * 60,
    ],

];
