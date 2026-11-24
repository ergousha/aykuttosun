<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentType;
use App\Domain\Writings\WritingOrder;

/**
 * Makale (İG §4.2). Liste varsayılan olarak tarihe göre sıralanır (eski sitedeki gibi yeniden eskiye).
 * Alanlar ve davranış: App\Models\Writing.
 */
class Article extends Writing
{
    public static function contentType(): ContentType
    {
        return ContentType::Makale;
    }

    public static function defaultOrder(): WritingOrder
    {
        return WritingOrder::Date;
    }
}
