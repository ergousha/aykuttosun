<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

/**
 * İletişim sayfasının iki sütunu (İG 4.8). Sıra, sayfadaki sütun sırasıdır.
 */
enum ContactGroup: string implements HasLabel
{
    case School = 'okul';
    case Author = 'aykut';

    public function getLabel(): string
    {
        return match ($this) {
            self::School => 'Tefekkür Denizi İrfan Okulu',
            self::Author => 'Aykut Tosun',
        };
    }
}
