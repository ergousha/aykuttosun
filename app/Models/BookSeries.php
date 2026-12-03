<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Text\ExcerptGenerator;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Külliyat serisi (İG §4.5; ContentType::KulliyatSerisi, morph takma adı "kulliyat-serisi"). Görünür eseri yoksa
 * /kitaplar sayfasında "Yakında" etiketiyle gösterilir (ör. "İlmî ve Tasavvufî Eserler").
 *
 *     BookSeries::query()->visible()->ordered()->get();
 *
 * @property int $id
 * @property string $title
 * @property string|null $description
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['title', 'description', 'slug', 'status', 'published_at', 'sort_order'])]
#[Table(name: 'book_series')]
class BookSeries extends Model implements ShowcaseContent
{
    use Auditable;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /** Eski sitedeki külliyat adı (okuyucu üst etiketi, /kitaplar alt başlığı, JSON-LD alternateName). */
    public const string COLLECTION_NAME = 'Tefekkür Denizi İrfan Külliyatı';

    #[\Override]
    protected $attributes = [
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        // Sırası verilmeden eklenen seri sona eklenir.
        static::creating(static function (self $series): void {
            if ($series->sort_order === 0) {
                $max = self::query()->withTrashed()->max('sort_order');
                $series->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });

        // Eseri olan seri silinmez (toplu işlemler dahil; policy düğmeyi zaten gizler): çöp kutusuna atmak eserleri
        // sitede gizlerdi, kalıcı silme yabancı anahtarı bozardı.
        static::deleting(static fn (self $series): bool => ! ($series->isForceDeleting() ? $series->hasAnyBooks() : $series->hasActiveBooks()));
    }

    /**
     * Serinin eserleri (seri içindeki sırayla). Ziyaretçi için ->visible() eklenir.
     *
     * @return HasMany<Book, $this>
     */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class, 'series_id')->orderBy('sort_order')->orderBy('series_number')->orderBy('id');
    }

    /**
     * @return HasMany<Book, $this>
     */
    public function visibleBooks(): HasMany
    {
        return $this->books()->scopes(['visible']);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('sort_order'))->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Çöp kutusundakiler dahil eseri var mı? (varsa kalıcı silinemez)
     */
    public function hasAnyBooks(): bool
    {
        return Book::query()->withTrashed()->where('series_id', $this->id)->exists();
    }

    /**
     * Çöp kutusunda olmayan eseri var mı? (varsa çöp kutusuna atılamaz)
     */
    public function hasActiveBooks(): bool
    {
        return Book::query()->where('series_id', $this->id)->exists();
    }

    public function searchableText(): string
    {
        return $this->title."\n".$this->description;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        return ExcerptGenerator::generate((string) $this->description, $length);
    }

    public function tabPath(?self $defaultSeries = null): string
    {
        return $defaultSeries instanceof self && $this->is($defaultSeries)
            ? '/kitaplar'
            : '/kitaplar/'.$this->slug;
    }

    public function showcaseUrl(): string
    {
        return '/kitaplar/'.$this->slug;
    }
}
