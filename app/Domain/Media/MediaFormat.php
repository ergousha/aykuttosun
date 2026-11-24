<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * İzinli dosya biçimleri (TG-SEC-11): JPEG, PNG, WebP, AVIF, PDF, MP3, M4A. Biçim, dosya içeriğinden
 * fileinfo ile bulunan MIME türünden belirlenir; uzantıya ve tarayıcının bildirdiği türe bakılmaz.
 * Saklanan dosyanın uzantısı da buradan gelir.
 */
enum MediaFormat: string
{
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Webp = 'webp';
    case Avif = 'avif';
    case Pdf = 'pdf';
    case Mp3 = 'mp3';
    case M4a = 'm4a';

    /**
     * fileinfo MIME türü → biçim. video/mp4 yalnızca ses izi olup görüntü izi olmayan dosyada M4A
     * sayılır (FileInspector bunu ayrıca denetler).
     */
    public static function fromDetectedMime(string $mime): ?self
    {
        return match (strtolower($mime)) {
            'image/jpeg', 'image/pjpeg' => self::Jpeg,
            'image/png' => self::Png,
            'image/webp' => self::Webp,
            'image/avif' => self::Avif,
            'application/pdf' => self::Pdf,
            'audio/mpeg', 'audio/mp3', 'audio/mpeg3', 'audio/x-mpeg' => self::Mp3,
            'audio/x-m4a', 'audio/m4a', 'audio/mp4', 'video/mp4' => self::M4a,
            default => null,
        };
    }

    public function type(): MediaType
    {
        return match ($this) {
            self::Jpeg, self::Png, self::Webp, self::Avif => MediaType::Image,
            self::Pdf => MediaType::Pdf,
            self::Mp3, self::M4a => MediaType::Audio,
        };
    }

    /**
     * Saklanan dosyanın standart MIME türü (Apache uzantıdan aynı türü gönderir).
     */
    public function mimeType(): string
    {
        return match ($this) {
            self::Jpeg => 'image/jpeg',
            self::Png => 'image/png',
            self::Webp => 'image/webp',
            self::Avif => 'image/avif',
            self::Pdf => 'application/pdf',
            self::Mp3 => 'audio/mpeg',
            self::M4a => 'audio/mp4',
        };
    }

    public function extension(): string
    {
        return match ($this) {
            self::Jpeg => 'jpg',
            self::Png => 'png',
            self::Webp => 'webp',
            self::Avif => 'avif',
            self::Pdf => 'pdf',
            self::Mp3 => 'mp3',
            self::M4a => 'm4a',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Jpeg => 'JPEG',
            self::Png => 'PNG',
            self::Webp => 'WebP',
            self::Avif => 'AVIF',
            self::Pdf => 'PDF',
            self::Mp3 => 'MP3',
            self::M4a => 'M4A',
        };
    }

    /**
     * Ana görselin yayımlandığı biçim. AVIF her sunucuda kodlanamadığı için WebP'ye çevrilir.
     */
    public function publishedImageFormat(): self
    {
        return $this === self::Avif ? self::Webp : $this;
    }

    /**
     * Yükleme alanının tarayıcıya bildirdiği türler (yalnızca kullanım kolaylığı; asıl denetim sunucuda).
     *
     * @return list<string>
     */
    public static function acceptedMimeTypes(?MediaType $type = null): array
    {
        $mimes = [];

        foreach (self::cases() as $case) {
            if (! $type instanceof MediaType || $case->type() === $type) {
                $mimes[] = $case->mimeType();
            }
        }

        if (! $type instanceof MediaType || $type === MediaType::Audio) {
            $mimes[] = 'audio/x-m4a';
            $mimes[] = 'audio/mp3';
        }

        return $mimes;
    }
}
