<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use Filament\Support\Contracts\HasLabel;

/**
 * Zoom etkinliğinin katılım biçimi (#66, Epic #41).
 *
 * - ApiEmbedded: Zoom Server-to-Server OAuth ile toplantı açılır, onaylı üye site içi gömülü odadan katılır (önerilen).
 * - ManualShared: Mevcut ortak bağlantı akışı; Zoom API erişilemediğinde acil durum yedeği (TG-DB-02).
 */
enum ZoomMode: string implements HasLabel
{
    case ManualShared = 'manual_shared';
    case ApiEmbedded = 'api_embedded';

    public function getLabel(): string
    {
        return match ($this) {
            self::ApiEmbedded => 'Site içi gömülü oda (Zoom API — önerilen)',
            self::ManualShared => 'Elle paylaşılan bağlantı (acil durum yedeği)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::ApiEmbedded => 'Gömülü oda (API)',
            self::ManualShared => 'Elle bağlantı',
        };
    }

    public function isApiEmbedded(): bool
    {
        return $this === self::ApiEmbedded;
    }

    public function isManualShared(): bool
    {
        return $this === self::ManualShared;
    }

    public static function defaultFor(bool $apiEnabled): self
    {
        return $apiEnabled ? self::ApiEmbedded : self::ManualShared;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::ApiEmbedded->value => self::ApiEmbedded->getLabel(),
            self::ManualShared->value => self::ManualShared->getLabel(),
        ];
    }
}
