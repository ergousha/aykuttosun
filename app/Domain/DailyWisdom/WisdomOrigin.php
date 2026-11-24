<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Günün içeriğinin nereden geldiği (takvim çözümleyicisinin yedek sırası, K-C1-02).
 */
enum WisdomOrigin: string
{
    /** O gün için takvimde atanmış. */
    case Assigned = 'assigned';

    /** O güne atama yok; takvimdeki en yakın önceki atama sürüyor (âyet/hadis). */
    case Earlier = 'earlier';

    /** Takvimde hiç geçerli atama yok; en son yayımlanan kayıt (âyet/hadis). */
    case Latest = 'latest';

    /** Söz atanmamış; sözler havuzundan günün tohumuyla seçildi. */
    case Pool = 'pool';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Takvimde atanmış',
            self::Earlier => 'Önceki atama sürüyor',
            self::Latest => 'Son yayımlanan',
            self::Pool => 'Sözler havuzundan',
        };
    }
}
