<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Eski adresin yeni sitedeki karşılığının türü (LegacyUrlMap).
 */
enum LegacyUrlKind: string
{
    case Page = 'sayfa';
    case Asset = 'dosya';
    case Redirect = 'yonlendirme';
    case Route = 'rota';
    case Removed = 'kaldirildi';
    case Unmapped = 'eslenmedi';

    public function label(): string
    {
        return match ($this) {
            self::Page => 'sayfa',
            self::Asset => 'statik dosya',
            self::Redirect => 'yönlendirme',
            self::Route => 'rota',
            self::Removed => 'kaldırıldı',
            self::Unmapped => 'eşlenmedi',
        };
    }
}
