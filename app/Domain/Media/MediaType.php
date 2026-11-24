<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Medya kütüphanesindeki dosya türleri (İG 5: fotoğraf/kapak, ses, PDF).
 */
enum MediaType: string
{
    case Image = 'image';
    case Audio = 'audio';
    case Pdf = 'pdf';

    public function label(): string
    {
        return match ($this) {
            self::Image => 'Görsel',
            self::Audio => 'Ses',
            self::Pdf => 'PDF',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
