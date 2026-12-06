<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\BlockText;
use App\Domain\Content\ContentType;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Pdf\PdfDraftFailed;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Settings\Settings;
use App\Domain\Text\ExcerptGenerator;
use App\Domain\Text\ReadingTime;
use App\Domain\Writings\TurkishDate;
use App\Domain\Writings\WritingOrder;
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
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Makale ve denemenin ortak tabanı (C2, İG §4.2; docs/kararlar.md K-C2-01). Alt sınıflar yalnızca türü
 * (ContentType) ve varsayılan liste sırasını verir; her türün kendi tablosu vardır (articles, essays).
 *
 * - Kayıt anında: slug (HasTurkishSlug), arama metni (başlık, alt başlık, özet, tüm blok metinleri), otomatik
 *   özet (auto_excerpt, ExcerptGenerator) ve okuma süresi (reading_time, 200 kelime/dk) hesaplanır (TG-APP-08).
 * - Ziyaretçiye görünürlük HasPublication::scopeVisible(); liste sırası tür ayarına göre siteOrdered()
 *   (WritingOrder: tarih veya elle sıra).
 * - PDF'ten taslak (TG-APP-09): createDraftFromPdf() her zaman Taslak oluşturur; MAX_DRAFT_BLOCKS'tan uzunu reddeder.
 *
 * @property int $id
 * @property string $title
 * @property string|null $subtitle
 * @property string|null $excerpt
 * @property string|null $auto_excerpt
 * @property list<array<string, mixed>>|null $body
 * @property CarbonImmutable|null $signed_at
 * @property int $reading_time
 * @property string $slug
 * @property string|null $search_text
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Fillable(['title', 'slug', 'subtitle', 'excerpt', 'body', 'signed_at', 'status', 'published_at', 'sort_order'])]
abstract class Writing extends Model implements DraftableFromPdf, ShowcaseContent
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions {
        revisionExcluded as baseRevisionExcluded;
    }
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /** Listede gösterilen ve sıralamada kullanılan kolonlar (gövde ve arama metni yüklenmez). */
    /**
     * PDF taslağında en çok blok: makale/deneme tek formda düzenlenir; daha uzun PDF Türkçe iletiyle reddedilir,
     * bölümlü eser olarak aktarılması önerilir (K-CD-11; 200 blokluk düzenleme sayfası ~40 MB, Livewire yükü
     * 1 MB sınırının altında).
     */
    public const int MAX_DRAFT_BLOCKS = 200;

    public const array LIST_COLUMNS = ['id', 'title', 'slug', 'subtitle', 'excerpt', 'auto_excerpt', 'signed_at', 'reading_time', 'status', 'published_at', 'sort_order'];

    #[\Override]
    protected $attributes = [
        'sort_order' => 0,
        'reading_time' => 1,
    ];

    abstract public static function contentType(): ContentType;

    /**
     * Tür ayarı yoksa kullanılan liste sırası.
     */
    abstract public static function defaultOrder(): WritingOrder;

    protected static function booted(): void
    {
        static::saving(static function (self $writing): void {
            $writing->fillDerivedFields();
        });
    }

    protected function blockContentAttribute(): string
    {
        return 'body';
    }

    /**
     * Ziyaretçi listesinin sırası (tür başına ayar, WritingOrder).
     */
    public static function listOrder(): WritingOrder
    {
        return WritingOrder::tryFrom(app(Settings::class)->string(static::orderSettingKey())) ?? static::defaultOrder();
    }

    public static function setListOrder(WritingOrder $order): void
    {
        app(Settings::class)->set(static::orderSettingKey(), $order->value);
    }

    public static function orderSettingKey(): string
    {
        return 'writings.'.static::contentType()->value.'.order';
    }

    /**
     * Okuma sayfasının adresi: /makale/{slug} veya /deneme/{slug} (eski adresler, plan §4.12).
     */
    public static function readerPathPrefix(): string
    {
        return '/'.static::contentType()->value;
    }

    /**
     * Liste sayfasının adresi: /makaleler veya /denemeler.
     */
    public static function listPath(): string
    {
        return '/'.static::contentType()->value.'ler';
    }

    /**
     * PDF'ten taslak (TG-APP-09, K-C0-09): bloklar gövdeye, başlık başlığa yazılır; durum her zaman Taslak.
     *
     * @param  array<string, mixed>  $options
     */
    public static function createDraftFromPdf(PdfDraft $draft, Media $pdf, User $user, array $options): Model
    {
        if (count($draft->blocks) > self::MAX_DRAFT_BLOCKS) {
            throw PdfDraftFailed::tooLong(count($draft->blocks), self::MAX_DRAFT_BLOCKS, mb_strtolower(static::contentType()->label()));
        }

        return static::query()->create([
            'title' => $draft->title,
            'body' => $draft->blocks,
            'status' => ContentStatus::Draft,
        ]);
    }

    public function path(): string
    {
        return static::readerPathPrefix().'/'.$this->slug;
    }

    /**
     * Ziyaretçiye gösterilen özet: editörün özeti, yoksa metnin başından üretilen.
     */
    public function summary(): string
    {
        $excerpt = trim((string) $this->excerpt);

        return $excerpt !== '' ? $excerpt : trim((string) $this->auto_excerpt);
    }

    /**
     * Eski sitenin biçimiyle yayın/imza tarihi ("25 Ağustos 2026"); tarih girilmemişse null.
     */
    public function signedDate(): ?string
    {
        return $this->signed_at instanceof DateTimeInterface ? TurkishDate::long($this->signed_at) : null;
    }

    /**
     * JSON-LD datePublished: yayın/imza tarihi, yoksa yayın anının İstanbul günü.
     */
    public function publicationDate(): ?string
    {
        if ($this->signed_at instanceof DateTimeInterface) {
            return $this->signed_at->format('Y-m-d');
        }

        $timezone = config('app.display_timezone');

        return $this->published_at?->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('Y-m-d');
    }

    public function wordCount(): int
    {
        return ReadingTime::words(BlockText::plain($this->body));
    }

    public function searchableText(): string
    {
        return implode("\n", [$this->title, (string) $this->subtitle, (string) $this->excerpt, BlockText::plain($this->body)]);
    }

    public function sortDateKey(): int
    {
        $date = $this->signed_at?->format('Ymd')
            ?? $this->published_at?->utc()->format('Ymd');

        return $date !== null ? (int) $date : 0;
    }

    public function sortTimestamp(): int
    {
        return $this->published_at?->getTimestamp() ?? 0;
    }

    /**
     * Liste sırası (WritingOrder; verilmezse tür ayarı).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function siteOrdered(Builder $query, ?WritingOrder $order = null): void
    {
        if (($order ?? static::listOrder()) === WritingOrder::Manual) {
            $query->orderBy($this->qualifyColumn('sort_order'));
        }

        $query->orderByRaw('COALESCE(signed_at, DATE(published_at)) DESC')
            ->orderByDesc($this->qualifyColumn('published_at'))
            ->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * Liste için hafif sorgu: gövdesiz kolonlar ve medya (kart göstergesi, N+1 yok).
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function forList(Builder $query): void
    {
        $query->select(array_map($this->qualifyColumn(...), self::LIST_COLUMNS))->with('media');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body' => 'array',
            'signed_at' => 'immutable_date',
            'reading_time' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Türetilen alanlar sürüm geçmişine girmez (gövdeden yeniden hesaplanır).
     *
     * @return list<string>
     */
    protected function revisionExcluded(): array
    {
        return [...$this->baseRevisionExcluded(), 'auto_excerpt', 'reading_time'];
    }

    private function fillDerivedFields(): void
    {
        if (! $this->exists || $this->isDirty('body') || $this->auto_excerpt === null) {
            $this->auto_excerpt = ExcerptGenerator::generate(BlockText::prose($this->body));
            $this->reading_time = ReadingTime::minutes(BlockText::plain($this->body));
        }

        if (is_string($this->subtitle) && trim($this->subtitle) === '') {
            $this->subtitle = null;
        }

        if (is_string($this->excerpt) && trim($this->excerpt) === '') {
            $this->excerpt = null;
        }
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        return ExcerptGenerator::generate($this->summary(), $length);
    }

    public function showcaseUrl(): string
    {
        return $this->path();
    }
}
