<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * WhatsApp Business (Cloud API) ayarlarının anahtarları ve varsayılanları (settings tablosu). Gönderim modülü (D2)
 * ve operasyon ekranları (D3) yalnızca bu anahtarları kullanır. Hassas değerler (ENCRYPTED) uygulama anahtarıyla
 * şifreli saklanır (TG-CFG-09): settings()->set(WhatsAppSettings::ACCESS_TOKEN, $değer, encrypted: true).
 *
 * Gönderim kapalı başlar (TG §12 açık konu: mesaj ücreti). Hazırlık ortamı ve testler Meta'ya bağlanmaz; yerelde
 * ve testte grafik adresi WhatsApp taklidine (docker/whatsapp-mock) gider (TG-CFG-10, TG-TST-06). Üretimde
 * graph.facebook.com dış HTTP izin listesine (config/services.php outbound_allowlist) gönderim modülüyle eklenir.
 */
final class WhatsAppSettings
{
    /** Gönderim açık mı (varsayılan kapalı; SettingsSeeder'da zaten vardır). */
    public const string ENABLED = 'whatsapp.enabled';

    /** Cloud API telefon numarası kimliği (gönderen hat). */
    public const string PHONE_NUMBER_ID = 'whatsapp.phone_number_id';

    /** WhatsApp Business hesap kimliği (şablon listesi için). */
    public const string BUSINESS_ACCOUNT_ID = 'whatsapp.business_account_id';

    /** Kalıcı erişim anahtarı (şifreli). */
    public const string ACCESS_TOKEN = 'whatsapp.access_token';

    /** Meta uygulama sırrı: webhook X-Hub-Signature-256 doğrulaması (şifreli, TG-SEC-16). */
    public const string APP_SECRET = 'whatsapp.app_secret';

    /** Webhook kayıt doğrulama anahtarı (hub.verify_token; şifreli). */
    public const string WEBHOOK_VERIFY_TOKEN = 'whatsapp.webhook_verify_token';

    /** Graph API sürümü. */
    public const string API_VERSION = 'whatsapp.api_version';

    /** Graph API kök adresi (üretim: Meta; yerel/test: taklit). */
    public const string GRAPH_BASE_URL = 'whatsapp.graph_base_url';

    /** Şablon dili (Meta şablon dil kodu). */
    public const string TEMPLATE_LANGUAGE = 'whatsapp.template_language';

    /** Dakikada en çok gönderilecek mesaj (kuyruk işleri arasında hız sınırı, TG-APP-17). */
    public const string RATE_PER_MINUTE = 'whatsapp.rate_per_minute';

    /** Başarısız gönderimde en çok deneme sayısı. */
    public const string MAX_ATTEMPTS = 'whatsapp.max_attempts';

    /** Yeniden denemeler arasındaki bekleme, saniye (geri çekilme dizisi; son değer tekrarlanır). */
    public const string BACKOFF_SECONDS = 'whatsapp.backoff_seconds';

    /** Zamanlanmış Zoom bağlantısı gönderiminin etkinlikten kaç dakika önce olacağı (önerilen değer). */
    public const string DEFAULT_SEND_OFFSET_MINUTES = 'whatsapp.default_send_offset_minutes';

    public const string META_GRAPH_BASE_URL = 'https://graph.facebook.com';

    /** docker-compose.yml whatsapp-mock servisi (uygulama konteynerinden). */
    public const string MOCK_GRAPH_BASE_URL = 'http://whatsapp-mock:8090';

    /** @var list<string> şifreli saklanan anahtarlar */
    public const array ENCRYPTED = [self::ACCESS_TOKEN, self::APP_SECRET, self::WEBHOOK_VERIFY_TOKEN];

    /**
     * Ortamdan bağımsız varsayılanlar (GRAPH_BASE_URL hariç: ortama göre graphBaseUrlFor()).
     *
     * @var array<string, bool|int|string|list<int>>
     */
    public const array DEFAULTS = [
        self::ENABLED => false,
        self::PHONE_NUMBER_ID => '',
        self::BUSINESS_ACCOUNT_ID => '',
        self::ACCESS_TOKEN => '',
        self::APP_SECRET => '',
        self::WEBHOOK_VERIFY_TOKEN => '',
        self::API_VERSION => 'v23.0',
        self::TEMPLATE_LANGUAGE => 'tr',
        self::RATE_PER_MINUTE => 60,
        self::MAX_ATTEMPTS => 5,
        self::BACKOFF_SECONDS => [60, 300, 900, 3600],
        self::DEFAULT_SEND_OFFSET_MINUTES => 60,
    ];

    /** Meta Graph API ana makinesi (dış HTTP izin listesi biçimi: yalnızca https:443). */
    public const string META_GRAPH_HOST = 'graph.facebook.com';

    /**
     * Varsayılan grafik adresi: yalnızca üretim Meta'ya gider; diğer her ortam (local, testing, staging) taklide.
     */
    public static function graphBaseUrlFor(string $environment): string
    {
        return $environment === 'production' ? self::META_GRAPH_BASE_URL : self::MOCK_GRAPH_BASE_URL;
    }

    /**
     * Dış HTTP izin listesine (config/services.php outbound_allowlist) ortama göre eklenen WhatsApp adresleri
     * (TG-SEC-16, TG-CFG-10; docs/kararlar.md K-D2-03):
     *   - production: yalnızca graph.facebook.com
     *   - local, testing: yalnızca taklit (http://whatsapp-mock:8090)
     *   - staging ve diğerleri: hiçbiri — hazırlık ortamı gerçek numaralara mesaj gönderemez; ayar yanlışlıkla Meta'yı
     *     gösterse bile istek gönderilmeden reddedilir. Hazırlıkta bir taklit kullanılacaksa adresi
     *     OUTBOUND_ALLOWLIST_EXTRA ile verilir.
     *
     * @return list<string>
     */
    public static function outboundHostsFor(string $environment): array
    {
        return match ($environment) {
            'production' => [self::META_GRAPH_HOST],
            'local', 'testing' => [self::MOCK_GRAPH_BASE_URL],
            default => [],
        };
    }
}
