<?php

declare(strict_types=1);

namespace App\Support\Writings;

use App\Domain\Content\ContentType;
use App\Domain\Writings\Neighbours;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Models\Writing;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Makale/deneme sayfalarının sorguları (denetleyiciler sorgu yazmaz, K-A1-03). Yalnızca ziyaretçiye görünen
 * kayıtlar (HasPublication::visible, çöp kutusu hariç); önizleme bunun tek istisnasıdır.
 */
final readonly class WritingCatalog
{
    /**
     * @return class-string<Writing>
     */
    public static function modelFor(ContentType $type): string
    {
        return match ($type) {
            ContentType::Makale => Article::class,
            ContentType::Deneme => Essay::class,
            default => throw new InvalidArgumentException($type->value.' bir yazı türü değil.'),
        };
    }

    /**
     * Liste sayfası: görünür yazılar, türün sırasıyla, medyalarıyla (iki sorgu).
     *
     * @return Collection<int, Writing>
     */
    public function list(ContentType $type): Collection
    {
        return self::modelFor($type)::query()->visible()->forList()->siteOrdered()->get();
    }

    public function count(ContentType $type): int
    {
        return self::modelFor($type)::query()->visible()->count();
    }

    public function findVisible(ContentType $type, string $slug): ?Writing
    {
        return self::modelFor($type)::query()->visible()->where('slug', $slug)->with('media')->first();
    }

    /**
     * Önizleme: taslak, zamanlanmış, arşiv ve çöp kutusundaki kayıt da açılır (K-A2-03).
     */
    public function findForPreview(ContentType $type, int $id): ?Writing
    {
        return self::modelFor($type)::query()->withTrashed()->whereKey($id)->with('media')->first();
    }

    /**
     * Aynı türde listedeki önceki ve sonraki yazı.
     *
     * @return Neighbours<Writing>
     */
    public function neighbours(Writing $writing): Neighbours
    {
        $items = $writing::query()->visible()->select(['id', 'slug', 'title'])->siteOrdered()->get()->all();

        return Neighbours::find(array_values($items), static fn (Writing $item): bool => $item->id === $writing->id);
    }

    /**
     * "Yazılar" sayfasındaki şiir kartının sayısı: görünür şiirler (C3, K-C3-10).
     */
    public function poemCount(): int
    {
        return Poem::query()->visible()->count();
    }

    /**
     * "Yazılar" sayfasındaki Basında Yayımlananlar kartının sayısı: görünür yayınlar (#127).
     */
    public function pressCount(): int
    {
        return PressPublication::query()->visible()->count();
    }
}
