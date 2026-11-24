<?php

declare(strict_types=1);

namespace App\Filament\Tables;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Support\PageCache\PageCache;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Filament tablo sıralaması (->reorderable()) kayıtları tek bir sorgu-oluşturucu UPDATE'iyle yazar; model olayları
 * çalışmaz. Bu yüzden ne denetim kaydı (TG-SEC-06) düşer ne de tam sayfa önbelleği (TG-APP-24) yenilenir.
 * Sıralanabilir her tablo şunu ekler (K-BD-04):
 *
 *     ->reorderable('sort_order')
 *     ->afterReordering(AuditedReordering::for(ContactChannel::class))
 */
final class AuditedReordering
{
    /**
     * @param  class-string<Model>  $model
     * @return Closure(array<int|string>): void
     */
    public static function for(string $model): Closure
    {
        return static function (array $order) use ($model): void {
            app(AuditLogger::class)->log(
                AuditAction::Update,
                new $model,
                ['reorder' => array_values(array_map(static fn (int|string $key): int|string => is_numeric($key) ? (int) $key : $key, $order))],
            );

            PageCache::bump();
        };
    }
}
