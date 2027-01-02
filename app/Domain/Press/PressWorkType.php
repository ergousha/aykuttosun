<?php

declare(strict_types=1);

namespace App\Domain\Press;

use Filament\Support\Contracts\HasLabel;

/**
 * Basında yayımlanan çalışmanın türü (Makale, Deneme, Şiir, Röportaj, Diğer).
 */
enum PressWorkType: string implements HasLabel
{
    case Article = 'makale';
    case Essay = 'deneme';
    case Poem = 'siir';
    case Interview = 'roportaj';
    case Other = 'diger';

    public function getLabel(): string
    {
        return $this->label();
    }

    public function label(): string
    {
        return match ($this) {
            self::Article => 'Makale',
            self::Essay => 'Deneme',
            self::Poem => 'Şiir',
            self::Interview => 'Röportaj',
            self::Other => 'Diğer',
        };
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Article => 'primary',
            self::Essay => 'success',
            self::Poem => 'warning',
            self::Interview => 'info',
            self::Other => 'gray',
        };
    }
}
