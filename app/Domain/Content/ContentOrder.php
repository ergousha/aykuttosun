<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Domain\Settings\Settings;
use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Sözler ve Şiirler/Divân listelerinin site ve panel varsayılan sırası.
 *
 *   Date    yeniden eskiye (tarih ve eklenme/yayınlanma sırasına göre en yeni en üstte)
 *   Manual  editörün sürükle-bırak sırası (sort_order küçükten büyüğe)
 */
enum ContentOrder: string implements HasDescription, HasLabel
{
    case Date = 'date';
    case Manual = 'manual';

    public static function fromSetting(string $key, self $default = self::Date): self
    {
        return self::tryFrom(app(Settings::class)->string($key)) ?? $default;
    }

    public static function isManual(string $key, self $default = self::Date): bool
    {
        return self::fromSetting($key, $default) === self::Manual;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Date => 'Tarihe göre (yeniden eskiye)',
            self::Manual => 'Elle belirlenen sıra',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Date => 'En yeni yayımlanan veya eklenen kayıt en üstte görünür.',
            self::Manual => 'Tablodaki "Sırala" düğmesiyle sürükleyip bıraktığınız sıra kullanılır.',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Date => 'tarih',
            self::Manual => 'elle',
        };
    }
}
