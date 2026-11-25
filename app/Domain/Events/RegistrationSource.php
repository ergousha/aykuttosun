<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasLabel;

/**
 * Başvurunun nereden geldiği (kaynak bilgisi; IP, çerez, tarayıcı bilgisi SAKLANMAZ — TG-APP-25 ruhu, KVKK).
 */
enum RegistrationSource: string implements HasLabel
{
    /** Sitedeki katılım talebi formu. */
    case Form = 'form';

    /** Editörün elle eklediği kişi (telefonla / yüz yüze ulaşan, İG §4.7.3). */
    case Panel = 'panel';

    /** Önceki haftanın etkinliğinden aktarılan katılımcı (transferred_from_id dolu). */
    case Transfer = 'transfer';

    /** Toplu içe aktarma (veri aktarımı). */
    case Import = 'import';

    public function getLabel(): string
    {
        return match ($this) {
            self::Form => 'Site formu',
            self::Panel => 'Elle eklendi',
            self::Transfer => 'Önceki etkinlikten aktarıldı',
            self::Import => 'İçe aktarıldı',
        };
    }
}
