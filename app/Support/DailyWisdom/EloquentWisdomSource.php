<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\DailyWisdom\WisdomSource;
use App\Models\DailyWisdomEntry;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Takvim çözümleyicisinin (App\Domain\DailyWisdom\CalendarResolver) veritabanı kaynağı. Her yöntem tek
 * sorgudur ve yalnızca ziyaretçiye görünen (scopeVisible, çöp kutusunda olmayan) kayıtları döndürür.
 */
final class EloquentWisdomSource implements WisdomSource
{
    public function assigned(WisdomKind $kind, string $date): ?int
    {
        return $this->visibleIdFrom(
            $kind,
            DailyWisdomEntry::query()->whereDate('date', $date)->select(DailyWisdomEntry::foreignKeyFor($kind)),
        );
    }

    public function latestAssignedBefore(WisdomKind $kind, string $date): ?int
    {
        $column = DailyWisdomEntry::foreignKeyFor($kind);
        $model = $this->modelFor($kind);

        $id = DailyWisdomEntry::query()
            ->whereDate('date', '<', $date)
            ->whereNotNull($column)
            ->whereIn($column, $model::query()->visible()->select($model->getKeyName()))
            ->orderByDesc('date')
            ->value($column);

        return is_numeric($id) ? (int) $id : null;
    }

    public function latestPublished(WisdomKind $kind): ?int
    {
        $id = $this->modelFor($kind)::query()->visible()->orderByDesc('published_at')->orderByDesc('id')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    public function pool(WisdomKind $kind): array
    {
        return array_values(array_map(intval(...), $this->modelFor($kind)::query()->visible()->orderBy('id')->pluck('id')->all()));
    }

    /**
     * @param  Builder<DailyWisdomEntry>  $ids
     */
    private function visibleIdFrom(WisdomKind $kind, Builder $ids): ?int
    {
        $id = $this->modelFor($kind)::query()->visible()->whereIn('id', $ids)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @return Verse|Hadith|Saying
     */
    private function modelFor(WisdomKind $kind): Model
    {
        return match ($kind) {
            WisdomKind::Verse => new Verse,
            WisdomKind::Hadith => new Hadith,
            WisdomKind::Saying => new Saying,
        };
    }
}
