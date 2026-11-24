<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

enum MenuLinkType: string implements HasLabel
{
    /** Site içi yol (/makaleler) veya dış adres (https://…). */
    case Url = 'url';

    /** Adlandırılmış site rotası (ör. "home"). Rota yoksa öğe gösterilmez. */
    case Route = 'route';

    /** Bağlantısız grup başlığı; alt öğeleri altında listelenir (yalnızca yan menü). */
    case Group = 'group';

    public function getLabel(): string
    {
        return match ($this) {
            self::Url => 'Adres',
            self::Route => 'Site sayfası',
            self::Group => 'Grup başlığı (bağlantısız)',
        };
    }
}
