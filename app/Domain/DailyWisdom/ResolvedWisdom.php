<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Bir İstanbul gününde ana sayfada gösterilecek âyet, hadis ve söz (her biri yoksa null: bölüm gizlenir).
 */
final readonly class ResolvedWisdom
{
    public function __construct(
        public string $date,
        public ?WisdomPick $verse,
        public ?WisdomPick $hadith,
        public ?WisdomPick $saying,
    ) {}

    public function for(WisdomKind $kind): ?WisdomPick
    {
        return match ($kind) {
            WisdomKind::Verse => $this->verse,
            WisdomKind::Hadith => $this->hadith,
            WisdomKind::Saying => $this->saying,
        };
    }
}
