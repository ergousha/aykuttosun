<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

use App\Domain\Content\ContentType;

/**
 * Günlük hikmetin üç parçası: günün âyeti, günün hadîs-i şerîfi, günün sözü (İG §4.1).
 */
enum WisdomKind: string
{
    case Verse = 'ayet';
    case Hadith = 'hadis';
    case Saying = 'soz';

    public function contentType(): ContentType
    {
        return match ($this) {
            self::Verse => ContentType::Ayet,
            self::Hadith => ContentType::Hadis,
            self::Saying => ContentType::Soz,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Verse => 'Günün Âyeti',
            self::Hadith => 'Günün Hadîs-i Şerîfi',
            self::Saying => 'Günün Sözü',
        };
    }
}
