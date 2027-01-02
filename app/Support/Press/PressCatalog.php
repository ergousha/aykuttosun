<?php

declare(strict_types=1);

namespace App\Support\Press;

use App\Domain\Press\PressMedium;
use App\Domain\Writings\Neighbours;
use App\Models\PressPublication;
use Illuminate\Database\Eloquent\Collection;

/**
 * Basında Yayımlananlar sayfalarının sorguları (denetleyiciler sorgu yazmaz, K-A1-03).
 * Yalnızca ziyaretçiye görünen kayıtlar (HasPublication::visible, çöp kutusu hariç); önizleme tek istisnadır.
 */
final readonly class PressCatalog
{
    /**
     * Liste sayfası: görünür kayıtlar, seçili medya türü (veya tümü), aktif site sırasıyla, medyalarıyla.
     *
     * @return Collection<int, PressPublication>
     */
    public function list(?PressMedium $medium = null): Collection
    {
        $query = PressPublication::query()->visible()->forList()->siteOrdered();

        if ($medium instanceof PressMedium) {
            $query->inMedium($medium);
        }

        return $query->get();
    }

    public function count(?PressMedium $medium = null): int
    {
        $query = PressPublication::query()->visible();

        if ($medium instanceof PressMedium) {
            $query->inMedium($medium);
        }

        return $query->count();
    }

    public function findVisible(string $slug): ?PressPublication
    {
        return PressPublication::query()
            ->visible()
            ->where('slug', $slug)
            ->with('media.variants')
            ->first();
    }

    /**
     * Önizleme: taslak, zamanlanmış, arşiv ve çöp kutusundaki kayıt da açılır (K-A2-03).
     */
    public function findForPreview(int $id): ?PressPublication
    {
        return PressPublication::query()
            ->withTrashed()
            ->whereKey($id)
            ->with('media.variants')
            ->first();
    }

    /**
     * Aynı yayın ortamında (Dergi veya Gazete) listedeki önceki ve sonraki görünür kayıt.
     *
     * @return Neighbours<PressPublication>
     */
    public function neighbours(PressPublication $publication): Neighbours
    {
        $items = PressPublication::query()
            ->visible()
            ->inMedium($publication->medium)
            ->select(['id', 'slug', 'title'])
            ->siteOrdered()
            ->get()
            ->all();

        return Neighbours::find(array_values($items), static fn (PressPublication $item): bool => $item->id === $publication->id);
    }
}
