<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Zoom API iletişim veya yapılandırma hatası (#66).
 * İletiler yalnızca güvenli Türkçe özet içerir; gizli anahtar, belirteç veya kişisel veri taşımaz.
 */
final class ZoomException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        private readonly bool $transient = false,
    ) {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('Zoom API ayarları eksik veya etkin değil. Site › Zoom Ayarları ekranını kontrol edin.');
    }

    public static function oauthFailed(?int $status = null): self
    {
        return new self(
            $status !== null
                ? "Zoom kimlik doğrulaması başarısız oldu (HTTP {$status}). Account ID, Client ID ve Client Secret bilgilerini kontrol edin."
                : 'Zoom kimlik doğrulama sunucusuna ulaşılamadı.',
            status: $status,
            transient: $status === null || $status === 429 || $status >= 500,
        );
    }

    public static function connectionFailed(string $operation): self
    {
        return new self(
            "Zoom {$operation} isteği sırasında bağlantı hatası oluştu.",
            transient: true,
        );
    }

    public static function apiFailed(string $operation, ?int $status = null, bool $transient = false): self
    {
        return new self(
            $status !== null
                ? "Zoom {$operation} isteği başarısız oldu (HTTP {$status})."
                : "Zoom {$operation} isteği sırasında bağlantı hatası oluştu.",
            status: $status,
            transient: $transient || $status === 429 || ($status !== null && $status >= 500),
        );
    }

    public static function invalidResponse(string $operation): self
    {
        return new self("Zoom {$operation} yanıtı beklenen biçimde değil.");
    }

    /**
     * Bağlantı/zaman aşımı, hız sınırı (429) veya sunucu (5xx) hataları kuyruk yedeğiyle yeniden denenebilir.
     */
    public function isTransient(): bool
    {
        return $this->transient || $this->status === 429 || ($this->status !== null && $this->status >= 500);
    }
}
