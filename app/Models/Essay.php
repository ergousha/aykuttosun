<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentType;
use App\Domain\Writings\WritingOrder;

/**
 * Deneme (İG §4.2). Eski denemelerin tarihi yoktu; liste varsayılan olarak editörün sırasıyladır.
 * Alanlar ve davranış: App\Models\Writing.
 */
class Essay extends Writing
{
    public static function contentType(): ContentType
    {
        return ContentType::Deneme;
    }

    public static function defaultOrder(): WritingOrder
    {
        return WritingOrder::Manual;
    }
}
