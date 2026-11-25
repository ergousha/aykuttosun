<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Events\PhoneMasker;

/**
 * WhatsApp Cloud API hatası (Graph API "error" nesnesi veya webhook "errors" öğesi) ve sınıflandırması.
 *
 * Yeniden denenebilir: hız sınırları (130429 verim sınırı, 131056 aynı kişiye çok sık mesaj, 80007 hesap hız sınırı,
 * 4 ve 17 uygulama/kullanıcı çağrı sınırı, 131048 spam hız sınırı), geçici hatalar (1, 2, 131000), HTTP 5xx ve
 * bağlantı kurulamaması. Diğerleri kalıcıdır: aynı istek tekrarlanınca düzelmez (numara WhatsApp kullanmıyor —
 * 131026, şablon/parametre hataları — 132xxx, 131008/131009, yetki — 190/10/200 …).
 *
 * Belirsiz sonuç (istek gönderildi ama yanıt alınamadı) yeniden denenmez: mesaj gitmiş olabilir ve iki kez gitmesi
 * gönderilmemesinden kötüdür (en çok bir kez; docs/kararlar.md K-D2-05).
 */
final readonly class GraphError
{
    /** Hız sınırı kodları: geri çekilerek yeniden denenir. */
    public const array RATE_LIMIT_CODES = [4, 17, 80007, 130429, 131048, 131056];

    /** Geçici sunucu hataları: yeniden denenir. */
    public const array TRANSIENT_CODES = [1, 2, 131000];

    /** Erişim anahtarı / yetki / hesap ayarı: Admin müdahalesi gerekir. */
    public const array CONFIGURATION_CODES = [0, 3, 10, 190, 200, 131005, 131031, 131045, 133010];

    /** Bağlantı kurulamadı (istek Meta'ya ulaşmadı): güvenle yeniden denenir. */
    public const int NETWORK = -1;

    /** İstek gönderildi, yanıt alınamadı (zaman aşımı): sonuç belirsiz, yeniden denenmez. */
    public const int UNKNOWN_OUTCOME = -2;

    /** Yerel denetimler (rıza yok, engelli numara, onaylı değil …): Meta'ya hiç gitmedi. */
    public const int LOCAL = -3;

    /** Türkçe açıklamalar (panelde "neden" sütunu). */
    public const array REASONS = [
        1 => 'WhatsApp servisi geçici olarak yanıt vermedi.',
        2 => 'WhatsApp servisi geçici olarak kullanılamıyor.',
        4 => 'Uygulamanın istek sınırı aşıldı.',
        10 => 'Erişim izni yok (uygulama izinleri).',
        17 => 'Kullanıcının istek sınırı aşıldı.',
        100 => 'Geçersiz istek parametresi.',
        190 => 'Erişim anahtarı geçersiz veya süresi dolmuş.',
        200 => 'İzin hatası (erişim anahtarının yetkisi yok).',
        368 => 'Hesap politika ihlali nedeniyle geçici olarak engellendi.',
        80007 => 'WhatsApp hesabının hız sınırı aşıldı.',
        130429 => 'Gönderim hızı sınırı aşıldı.',
        130472 => 'Kişi bir deneme kapsamında; mesaj gönderilmedi.',
        131000 => 'WhatsApp tarafında bilinmeyen bir hata oluştu.',
        131005 => 'Erişim reddedildi.',
        131008 => 'Zorunlu bir şablon parametresi eksik.',
        131009 => 'Şablon parametresinin değeri geçersiz.',
        131021 => 'Alıcı ile gönderen numara aynı.',
        131026 => 'Numara WhatsApp kullanmıyor veya mesaj iletilemiyor.',
        131031 => 'WhatsApp hesabı kilitlendi.',
        131045 => 'Gönderen telefon numarası kayıtlı değil.',
        131047 => 'Son mesajın üzerinden 24 saatten fazla geçti; yalnızca şablon gönderilebilir.',
        131048 => 'Spam sınırına takıldı; bir süre sonra yeniden denenecek.',
        131049 => 'Meta bu mesajı iletmemeyi seçti (kişi başına sınır).',
        131050 => 'Kişi pazarlama mesajlarını almayı durdurmuş.',
        131051 => 'Desteklenmeyen mesaj türü.',
        131052 => 'Medya indirilemedi.',
        131053 => 'Medya yüklenemedi.',
        131056 => 'Aynı kişiye kısa sürede çok fazla mesaj; bir süre sonra yeniden denenecek.',
        132000 => 'Şablon parametre sayısı uyuşmuyor.',
        132001 => 'Şablon bu adla veya dilde bulunamadı.',
        132005 => 'Doldurulmuş şablon metni çok uzun.',
        132007 => 'Şablon biçimi Meta politikasına uymuyor.',
        132012 => 'Şablon parametre biçimi uyuşmuyor.',
        132015 => 'Şablon duraklatıldı (düşük kalite).',
        132016 => 'Şablon devre dışı bırakıldı.',
        132018 => 'Şablon parametresinde geçersiz karakter var.',
        133010 => 'Telefon numarası WhatsApp Business hesabına kayıtlı değil.',
        self::NETWORK => 'WhatsApp servisine bağlanılamadı.',
        self::UNKNOWN_OUTCOME => 'Yanıt alınamadı; mesaj gitmiş olabilir. Gerekirse "Yeniden Gönder" kullanın.',
    ];

    public function __construct(
        public int $code,
        public string $title = '',
        public string $message = '',
        public ?string $details = null,
        public ?int $subcode = null,
        public ?int $httpStatus = null,
        public ?int $retryAfter = null,
    ) {}

    /**
     * Graph API hata yanıtından ({"error": {...}}). Biçim bozuksa HTTP durumundan türetilir.
     *
     * @param  array<mixed>|null  $body
     */
    public static function fromResponse(?array $body, int $httpStatus, ?int $retryAfter = null): self
    {
        $error = is_array($body['error'] ?? null) ? $body['error'] : [];
        $data = is_array($error['error_data'] ?? null) ? $error['error_data'] : [];
        $code = is_numeric($error['code'] ?? null) ? (int) $error['code'] : ($httpStatus >= 500 ? 2 : 0);

        return new self(
            code: $code,
            title: self::text($error['error_user_title'] ?? $error['type'] ?? ''),
            message: self::text($error['message'] ?? ''),
            details: self::text($data['details'] ?? $error['error_user_msg'] ?? '') ?: null,
            subcode: is_numeric($error['error_subcode'] ?? null) ? (int) $error['error_subcode'] : null,
            httpStatus: $httpStatus,
            retryAfter: $retryAfter,
        );
    }

    /**
     * Webhook "errors" öğesinden ({code, title, message, error_data: {details}}).
     *
     * @param  array<mixed>  $error
     */
    public static function fromWebhook(array $error): self
    {
        $data = is_array($error['error_data'] ?? null) ? $error['error_data'] : [];

        return new self(
            code: is_numeric($error['code'] ?? null) ? (int) $error['code'] : 0,
            title: self::text($error['title'] ?? ''),
            message: self::text($error['message'] ?? ''),
            details: self::text($data['details'] ?? '') ?: null,
        );
    }

    public static function network(string $message): self
    {
        return new self(self::NETWORK, 'Bağlantı hatası', $message);
    }

    public static function unknownOutcome(string $message): self
    {
        return new self(self::UNKNOWN_OUTCOME, 'Zaman aşımı', $message);
    }

    public function isRateLimit(): bool
    {
        return in_array($this->code, self::RATE_LIMIT_CODES, true) || $this->httpStatus === 429;
    }

    public function isRetryable(): bool
    {
        if ($this->code === self::UNKNOWN_OUTCOME) {
            return false;
        }

        return $this->isRateLimit()
            || $this->code === self::NETWORK
            || in_array($this->code, self::TRANSIENT_CODES, true)
            || ($this->httpStatus !== null && $this->httpStatus >= 500);
    }

    /**
     * Ayar sorunu (Admin'in erişim anahtarını/hesabı düzeltmesi gerekir).
     */
    public function isConfigurationProblem(): bool
    {
        return in_array($this->code, self::CONFIGURATION_CODES, true) || $this->httpStatus === 401;
    }

    /**
     * Paneldeki Türkçe neden.
     */
    public function reason(): string
    {
        return self::REASONS[$this->code] ?? ($this->title !== '' ? $this->title : 'WhatsApp hatası');
    }

    /**
     * Meta'nın ayrıntı metni (numara içerebilir) maskelenmiş ve kısaltılmış hâliyle (TG-SEC-13); boşsa null.
     */
    public function maskedDetail(int $length = 500): ?string
    {
        $text = trim($this->details ?? $this->message);

        return $text === '' ? null : mb_substr(PhoneMasker::maskText($text), 0, $length);
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
