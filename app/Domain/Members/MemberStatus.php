<?php

declare(strict_types=1);

namespace App\Domain\Members;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Site üyesinin hesap durumu (panel rozeti ve süzgeci için).
 */
enum MemberStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Blocked = 'blocked';
    case Inactive = 'inactive';
    case Anonymized = 'anonymized';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Etkin',
            self::Blocked => 'Engelli',
            self::Inactive => 'Pasif',
            self::Anonymized => 'Anonimleştirildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Blocked => 'danger',
            self::Inactive => 'warning',
            self::Anonymized => 'gray',
        };
    }
}
