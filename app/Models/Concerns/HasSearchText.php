<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Text\TurkishNormalizer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Arama (TG-DB-06). Model searchableText() ile aranacak metni verir; kayıt anında
 * TurkishNormalizer::searchable() ile normalleştirilip search_text kolonuna (FULLTEXT indeksli) yazılır.
 * scopeSearch() sorguya AYNI normalleştirmeyi uygular:
 *   - 3 ve daha uzun kelimeler: MATCH … AGAINST ('+kelime* …' IN BOOLEAN MODE) — önek eşleşmesi
 *   - 1–2 harfli kelimeler (InnoDB FULLTEXT en kısa kelime 3): search_text LIKE '%kelime%'
 * Tüm kelimeler bulunmalıdır (VE).
 */
trait HasSearchText
{
    public const int FULLTEXT_MIN_TOKEN = 3;

    abstract public function searchableText(): string;

    public static function bootHasSearchText(): void
    {
        static::saving(static function (self $model): void {
            $model->setAttribute($model->searchTextColumn(), TurkishNormalizer::searchable($model->searchableText()));
        });
    }

    public function searchTextColumn(): string
    {
        return 'search_text';
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        $tokens = array_values(array_unique(TurkishNormalizer::tokens($term ?? '')));

        if ($tokens === []) {
            return;
        }

        $column = $this->qualifyColumn($this->searchTextColumn());
        $long = array_values(array_filter($tokens, static fn (string $token): bool => mb_strlen($token) >= self::FULLTEXT_MIN_TOKEN));
        $short = array_values(array_diff($tokens, $long));

        $query->where(static function (Builder $query) use ($column, $long, $short): void {
            if ($long !== []) {
                $query->whereFullText(
                    $column,
                    implode(' ', array_map(static fn (string $token): string => '+'.$token.'*', $long)),
                    ['mode' => 'boolean'],
                );
            }

            foreach ($short as $token) {
                $query->where($column, 'like', '%'.$token.'%');
            }
        });
    }
}
