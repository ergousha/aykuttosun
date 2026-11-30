<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\Block;
use App\Domain\Blocks\BlockDocument;
use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\BlockText;
use App\Domain\Blocks\BlockType;
use App\Domain\Blocks\InlineMarkup;
use App\Domain\Blocks\RenderOptions;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Blocks\TocEntry;
use App\Domain\Kulliyat\PdfSections;
use App\Domain\Kulliyat\SeriesNumbering;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Text\ExcerptGenerator;
use App\Domain\Text\ReadingTime;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\DraftableFromPdf;
use App\Models\Contracts\ShowcaseContent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Eser / risale (İG §4.5; ContentType::Eser, morph takma adı "eser"). Gövde içerik bloklarıdır ve okuyucuda
 * RenderOptions::risale() ile çizilir (h2.r-h bölüm başlıkları, blockquote.r-q kaynaklı alıntı, p.r-v beyit,
 * p.r-sign imza); içindekiler aynı çapalarla TableOfContents'ten gelir (TG-APP-12). Kapak, tam metin PDF ve
 * isteğe bağlı ses mediables'tadır (MediaRole::Cover, Pdf, Audio).
 *
 * Görünürlük: eserin kendisi yayında VE serisi yayında olmalıdır (visible() ikisini de denetler).
 * Seri sıra numarası seri içinde benzersizdir; boş bırakılırsa sıradaki numara verilir (SeriesNumbering).
 *
 * @property int $id
 * @property int $series_id
 * @property int $series_number
 * @property string $title
 * @property string|null $subtitle
 * @property list<array<string, mixed>>|null $body
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $deleted_at
 * @property-read BookSeries|null $series
 */
#[Fillable(['series_id', 'series_number', 'title', 'subtitle', 'body', 'slug', 'status', 'published_at', 'sort_order'])]
class Book extends Model implements DraftableFromPdf, ShowcaseContent
{
    use Auditable;
    use HasMedia;
    use HasPublication {
        scopeVisible as protected scopeOwnVisible;
        isVisible as protected isOwnVisible;
    }
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /**
     * Arama metni üst sınırı (karakter). search_text MEDIUMTEXT'tir (16 MB); risaleler onlarca KB'tır, sınır
     * olağan dışı büyük bir gövdenin kaydı bozmasını önler.
     */
    public const int SEARCH_TEXT_MAX_LENGTH = 1_000_000;

    #[\Override]
    protected $attributes = [
        'sort_order' => 0,
    ];

    /**
     * Gövdeden türetilen değerlerin önbelleği (çizilmiş HTML, içindekiler, düz metin). Hangi ham gövdeden
     * üretildiği saklanır; gövde nasıl değişirse değişsin (atama, refresh(), sürüm geri yükleme,
     * setRawAttributes) eski değer kullanılmaz.
     *
     * @var array<string, mixed>
     */
    private array $bodyMemo = [];

    private mixed $bodyMemoSource = null;

    protected static function booted(): void
    {
        static::saving(static function (self $book): void {
            if ((int) $book->series_number < SeriesNumbering::FIRST && $book->series_id > 0) {
                $book->series_number = self::nextNumberFor($book->series_id);
            }
        });

        // Sırası verilmeden eklenen eser, seri numarasının yerine (yoksa sona) yerleşir.
        static::creating(static function (self $book): void {
            if ($book->sort_order === 0) {
                $book->sort_order = $book->series_number;
            }
        });
    }

    protected function blockContentAttribute(): string
    {
        return 'body';
    }

    /**
     * @return BelongsTo<BookSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(BookSeries::class, 'series_id');
    }

    /**
     * Ziyaretçiye görünen eserler: yayında ve serisi de yayında (çöp kutusunda değil).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visible(Builder $query): void
    {
        $this->scopeOwnVisible($query);
        $query->whereHas('series', static function (Builder $series): void {
            $series->scopes(['visible']);
        });
    }

    public function isVisible(): bool
    {
        return $this->isOwnVisible() && $this->series instanceof BookSeries && ! $this->series->trashed() && $this->series->isVisible();
    }

    /**
     * Seri içindeki sıra (gösterim, önceki/sonraki).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inReadingOrder(Builder $query): void
    {
        $query->orderBy($this->qualifyColumn('sort_order'))
            ->orderBy($this->qualifyColumn('series_number'))
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Serideki sıradaki boş numara (çöp kutusundakiler dahil dolu sayılır).
     */
    public static function nextNumberFor(?int $seriesId): int
    {
        if ($seriesId === null || $seriesId < 1) {
            return SeriesNumbering::FIRST;
        }

        return SeriesNumbering::next(self::query()->withTrashed()->where('series_id', $seriesId)->pluck('series_number')->all());
    }

    /**
     * Numara bu seride boş mu? (kendisi hariç; çöp kutusundakiler dolu sayılır)
     */
    public static function numberIsAvailable(int $seriesId, int $number, ?int $ignoreId = null): bool
    {
        $taken = self::query()->withTrashed()
            ->where('series_id', $seriesId)
            ->when($ignoreId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->pluck('series_number')
            ->all();

        return SeriesNumbering::isAvailable($number, $taken);
    }

    /** "İrfan Risaleleri – 1" */
    public function seriesLabel(): string
    {
        return SeriesNumbering::label((string) $this->series?->title, $this->series_number);
    }

    /** "İrfan Risaleleri 1" */
    public function seriesShortLabel(): string
    {
        return SeriesNumbering::shortLabel((string) $this->series?->title, $this->series_number);
    }

    /**
     * Okuyucu gövdesi (güvenli HTML; sarmalayıcı <div class="prose risale"> şablondadır).
     */
    public function renderedBody(): string
    {
        return $this->fromBody('rendered', fn (): string => (new BlockRenderer)->render($this->body, RenderOptions::risale()));
    }

    /**
     * İçindekiler: H2 bölüm başlıkları, BlockRenderer ile aynı çapalar (TG-APP-12).
     *
     * @return list<TocEntry>
     */
    public function tableOfContents(): array
    {
        return $this->fromBody('toc', fn (): array => TableOfContents::fromBlocks($this->body));
    }

    public function plainBody(): string
    {
        return $this->fromBody('plain', fn (): string => BlockText::plain($this->body));
    }

    public function readingMinutes(): int
    {
        return ReadingTime::minutes($this->plainBody());
    }

    public function wordCount(): int
    {
        return ReadingTime::words($this->plainBody());
    }

    /**
     * Arama motoru açıklaması: eski build.js'teki gibi "<Başlık> risalesi: <ilk paragraf>" (158 karakter).
     * Yalnızca ilk paragraf bloğu alınır; kısa bir ilk paragrafın arkasına ikincisi eklenmez.
     */
    public function metaDescription(): string
    {
        $first = array_find(BlockDocument::parse($this->body), static fn (Block $block): bool => $block->type === BlockType::Paragraph && $block->text() !== '');

        return ExcerptGenerator::legacy($this->title.' risalesi: '.($first instanceof Block ? InlineMarkup::plain($first->text()) : ''), 158);
    }

    public function searchableText(): string
    {
        $text = $this->title."\n".$this->subtitle."\n".$this->plainBody();

        return mb_strlen($text) > self::SEARCH_TEXT_MAX_LENGTH ? mb_substr($text, 0, self::SEARCH_TEXT_MAX_LENGTH) : $text;
    }

    public function mediaOwnerLabel(): string
    {
        return $this->series instanceof BookSeries ? $this->seriesLabel().': '.$this->title : $this->title;
    }

    /**
     * PDF'ten bölümlü taslak (TG-APP-09, İG §4.5): PDF'teki bölüm başlıkları H2 olur (içindekiler hemen oluşur).
     * Seri $options['series_id']'den, geçersizse ilk seriden; hiç seri yoksa taslak bir seri açılır. Numara
     * serideki sıradaki boş numaradır. Durum her zaman Taslak'tır (iş ayrıca zorlar).
     *
     * @param  array<string, mixed>  $options
     */
    public static function createDraftFromPdf(PdfDraft $draft, Media $pdf, User $user, array $options): Model
    {
        $series = self::draftSeries($options['series_id'] ?? null);

        return self::query()->create([
            'series_id' => $series->id,
            'series_number' => self::nextNumberFor($series->id),
            'title' => $draft->title,
            'body' => PdfSections::blocks($draft),
            'status' => ContentStatus::Draft,
        ]);
    }

    /**
     * Geri yüklemede seri ve numara korunur (eski sürüme dönmek eseri başka seriye taşımaz, numara çakışmaz).
     *
     * @return list<string>
     */
    protected function revisionRestoreExcluded(): array
    {
        return ['status', 'published_at', 'slug', 'sort_order', 'created_by', 'updated_by', 'series_id', 'series_number'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
            'series_id' => 'integer',
            'series_number' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $compute
     * @return T
     */
    private function fromBody(string $key, \Closure $compute): mixed
    {
        $source = $this->getAttributes()['body'] ?? null;

        if ($source !== $this->bodyMemoSource) {
            $this->bodyMemo = [];
            $this->bodyMemoSource = $source;
        }

        if (! array_key_exists($key, $this->bodyMemo)) {
            $this->bodyMemo[$key] = $compute();
        }

        return $this->bodyMemo[$key];
    }

    private static function draftSeries(mixed $seriesId): BookSeries
    {
        $series = is_numeric($seriesId) ? BookSeries::query()->find((int) $seriesId) : null;
        $series ??= BookSeries::query()->ordered()->first();

        return $series instanceof BookSeries ? $series : BookSeries::query()->create(['title' => 'Adsız seri']);
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        $subtitle = trim((string) $this->subtitle);

        return ExcerptGenerator::generate($subtitle !== '' ? $subtitle : $this->plainBody(), $length);
    }

    public function showcaseUrl(): string
    {
        return '/risale/'.$this->slug;
    }
}
