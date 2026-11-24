<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\DailyWisdom\ResolvedWisdom;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;

/**
 * Bir gün için ana sayfanın günlük hikmet kayıtları (yüklenmiş modeller; sözün sesi ->with('media.variants')).
 */
final readonly class HomeWisdom
{
    public function __construct(
        public ResolvedWisdom $resolved,
        public ?Verse $verse,
        public ?Hadith $hadith,
        public ?Saying $saying,
    ) {}
}
