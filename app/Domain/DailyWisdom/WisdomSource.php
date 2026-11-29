<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Takvim çözümleyicisinin veri kaynağı. Bütün yöntemler yalnızca ZİYARETÇİYE GÖRÜNEN (yayımlanmış, çöp
 * kutusunda olmayan) kayıtların kimliklerini döndürür. Uygulamadaki karşılığı
 * App\Support\DailyWisdom\EloquentWisdomSource; birim testlerde bellek içi bir sahte kullanılır.
 */
interface WisdomSource
{
    /** O gün için takvimde atanmış (ve görünen) kaydın kimliği. */
    public function assigned(WisdomKind $kind, string $date): ?int;

    /** O günden ÖNCEKİ en yakın günde atanmış (ve görünen) kaydın kimliği. */
    public function latestAssignedBefore(WisdomKind $kind, string $date): ?int;

    /** En son yayımlanan görünen kaydın kimliği (yayın tarihi, sonra kimlik büyükten küçüğe). */
    public function latestPublished(WisdomKind $kind): ?int;

    /**
     * Görünen kayıtların kimlikleri (günün sözü havuzu).
     *
     * @return list<int>
     */
    public function pool(WisdomKind $kind): array;
}
