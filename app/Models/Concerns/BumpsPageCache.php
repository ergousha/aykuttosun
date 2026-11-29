<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\PageCache\PageCache;

/**
 * Model kaydedildiğinde, silindiğinde veya geri yüklendiğinde tam sayfa önbelleğini geçersiz kılar
 * (TG-APP-24). HasPublication bunu içerir; menü, iletişim kanalı gibi siteye yansıyan modeller de kullanır.
 */
trait BumpsPageCache
{
    public static function bootBumpsPageCache(): void
    {
        $bump = static function (): void {
            PageCache::bump();
        };

        static::saved($bump);
        static::deleted($bump);
        static::registerModelEvent('restored', $bump);
    }
}
