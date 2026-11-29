<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Bir içeriğin medyayı hangi amaçla kullandığı (mediables.role, docs/uygulama-plani.md §3).
 */
enum MediaRole: string
{
    case Cover = 'cover';
    case Audio = 'audio';
    case Pdf = 'pdf';
    case Portrait = 'portrait';
    case Image = 'image';

    public function label(): string
    {
        return match ($this) {
            self::Cover => 'Kapak görseli',
            self::Audio => 'Ses dosyası',
            self::Pdf => 'PDF dosyası',
            self::Portrait => 'Portre',
            self::Image => 'Görsel',
        };
    }

    /**
     * Bu rolde kullanılabilecek dosya türü.
     */
    public function mediaType(): MediaType
    {
        return match ($this) {
            self::Cover, self::Portrait, self::Image => MediaType::Image,
            self::Audio => MediaType::Audio,
            self::Pdf => MediaType::Pdf,
        };
    }

    /**
     * Image (galeri/içerik görselleri) birden çok dosya alır; diğer roller tek dosyalıktır.
     */
    public function allowsMultiple(): bool
    {
        return $this === self::Image;
    }
}
