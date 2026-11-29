<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Text\TurkishSlugger;

/**
 * Türkçe kısa adres (TG-APP-08). Slug boşsa kaynak alandan (varsayılan "title") üretilir; editör slug
 * girerse o değer slug kurallarına göre düzeltilir. Tabloda (çöp kutusundakiler dahil) benzersizdir.
 * Kayıtlı bir slug başlık değişince DEĞİŞMEZ (yayınlanmış adresler bozulmaz).
 *
 * Benzersizlik sorgusu global scope'suzdur; SoftDeletes kullanan modelde çöp kutusundakiler de sayılır.
 *
 * Özelleştirme: slugSource(), slugColumn(), slugFallback().
 */
trait HasTurkishSlug
{
    public static function bootHasTurkishSlug(): void
    {
        static::saving(static function (self $model): void {
            $model->fillSlug();
        });
    }

    public function slugSource(): string
    {
        return 'title';
    }

    public function slugColumn(): string
    {
        return 'slug';
    }

    public function slugFallback(): string
    {
        return 'icerik';
    }

    public function slugExists(string $slug): bool
    {
        $query = $this->newQueryWithoutScopes()->where($this->slugColumn(), $slug);

        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }

        return $query->exists();
    }

    protected function fillSlug(): void
    {
        $column = $this->slugColumn();
        $current = $this->getAttribute($column);
        $hasSlug = is_string($current) && trim($current) !== '';

        if ($hasSlug && $this->exists && ! $this->isDirty($column)) {
            return;
        }

        $source = $hasSlug ? $current : $this->getAttribute($this->slugSource());
        $slug = TurkishSlugger::slugify(is_scalar($source) ? (string) $source : '', $this->slugFallback());

        $this->setAttribute($column, TurkishSlugger::unique($slug, $this->slugExists(...)));
    }
}
