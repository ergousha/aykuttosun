<?php

declare(strict_types=1);

namespace App\Domain\Media;

use RuntimeException;

/**
 * Yüklenen dosya kabul edilmedi. Mesaj Türkçedir ve doğrudan kullanıcıya gösterilir.
 */
final class RejectedUpload extends RuntimeException
{
    public static function empty(): self
    {
        return new self('Dosya boş.');
    }

    public static function unreadable(): self
    {
        return new self('Dosya okunamadı.');
    }

    public static function svg(): self
    {
        return new self('SVG dosyaları güvenlik nedeniyle yüklenemez.');
    }

    public static function notAllowed(string $mime): self
    {
        return new self(sprintf(
            'Bu dosya türü yüklenemez (%s). İzinli türler: JPEG, PNG, WebP, AVIF, PDF, MP3, M4A.',
            $mime,
        ));
    }

    public static function wrongType(MediaType $expected, MediaType $actual): self
    {
        return new self(sprintf('Burada yalnızca %s dosyası kullanılabilir; yüklenen dosya: %s.', $expected->label(), $actual->label()));
    }

    public static function tooLarge(MediaType $type, int $size, int $max): self
    {
        return new self(sprintf(
            'Dosya çok büyük (%s). %s dosyaları en fazla %s olabilir.',
            FileSize::human($size),
            $type->label(),
            FileSize::human($max),
        ));
    }

    public static function embeddedCode(): self
    {
        return new self('Dosyanın içinde betik veya HTML kodu bulundu; güvenlik nedeniyle yüklenemez.');
    }

    public static function invalidImage(): self
    {
        return new self('Görsel okunamadı; dosya bozuk veya uzantısıyla içeriği uyuşmuyor olabilir.');
    }

    public static function imageTooLarge(int $width, int $height, int $maxPixels, int $maxSide): self
    {
        return new self(sprintf(
            'Görsel çok büyük (%d × %d piksel). En fazla %d megapiksel ve kenar başına %d piksel olabilir.',
            $width,
            $height,
            intdiv($maxPixels, 1_000_000),
            $maxSide,
        ));
    }

    public static function invalidAudio(): self
    {
        return new self('Ses dosyası okunamadı; yalnızca MP3 ve M4A (AAC) dosyaları yüklenebilir.');
    }

    public static function videoTrack(): self
    {
        return new self('Görüntü içeren dosyalar yüklenemez; yalnızca ses (M4A) dosyası yükleyin.');
    }

    public static function invalidPdf(): self
    {
        return new self('PDF dosyası okunamadı; dosya bozuk olabilir.');
    }
}
