<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasLabel;

/**
 * Etkinliğin başvuru onay biçimi (İG §4.7.3 "Gelen Başvuruları Otomatik Onayla", #65).
 * Otomatikte başvuru alınınca hemen onaylanır ve onay e-postası kuyruğa alınır.
 */
enum ApprovalMode: string implements HasLabel
{
    case Manual = 'manual';
    case Automatic = 'automatic';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manual => 'Editör onaylar',
            self::Automatic => 'Gelen başvuruları otomatik onayla',
        };
    }
}
