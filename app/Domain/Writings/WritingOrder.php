<?php

declare(strict_types=1);

namespace App\Domain\Writings;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Makale/deneme listelerinin sırası (İG §4.2 "yazılar tarihe veya editörün belirlediği sıraya göre dizilebilmelidir").
 * Tür başına bir ayardır (Writing::listOrder()); panelde liste sayfasındaki "Sıralama" işlemiyle değişir.
 *
 *   Date    yeniden eskiye: yayın/imza tarihi (yoksa yayın tarihinin günü), sonra yayın anı
 *   Manual  editörün sürükle-bırak sırası (sort_order küçükten büyüğe); eşitlikte tarih sırası, böylece henüz
 *           sıralanmamış yeni yazılar (sort_order 0) en üstte, kendi aralarında tarih sırasıyla görünür
 */
enum WritingOrder: string implements HasDescription, HasLabel
{
    case Date = 'date';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Date => 'Tarihe göre (yeniden eskiye)',
            self::Manual => 'Elle belirlenen sıra',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Date => 'Yayın/imza tarihi yeni olan üstte. Tarihi boş yazılarda yayın tarihi kullanılır.',
            self::Manual => 'Listedeki "Sırala" düğmesiyle sürükleyip bıraktığınız sıra. Henüz sıralanmamış yeni yazılar en üstte görünür.',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Date => 'tarih',
            self::Manual => 'elle',
        };
    }
}
