<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\BlockText;
use App\Domain\Content\ContentOrder;
use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;
use App\Domain\Settings\Settings;
use App\Domain\Text\ExcerptGenerator;
use App\Domain\Writings\TurkishDate;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use App\Support\Site\LinkUrl;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Basında Yayımlananlar: dergi ve gazetelerde yayımlanan çalışmalar (#127).
 *
 * Gövde metni (body) isteğe bağlıdır: yalnızca yayın görseli (kupür/kapak), PDF nüshası veya orijinal yayın
 * bağlantısı ile de kayıt eklenebilir. Yayın görseli MediaRole::Cover, PDF MediaRole::Pdf üzerinden bağlanır.
 *
 * @property int $id
 * @property string $title
 * @property PressMedium $medium
 * @property string $publication_name
 * @property CarbonImmutable|null $published_on
 * @property string|null $issue_info
 * @property PressWorkType $work_type
 * @property string|null $external_url
 * @property string|null $excerpt
 * @property string|null $auto_excerpt
 * @property list<array<string, mixed>>|null $body
 * @property string $slug
 * @property string|null $search_text
 * @property int $sort_order
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
#[Table(name: 'press_publications')]
#[Fillable([
    'title',
    'slug',
    'medium',
    'publication_name',
    'published_on',
    'issue_info',
    'work_type',
    'external_url',
    'excerpt',
    'body',
    'status',
    'published_at',
    'sort_order',
])]
class PressPublication extends Model implements ShowcaseContent
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions {
        revisionExcluded as baseRevisionExcluded;
    }
    use HasSearchText;
    use HasTurkishSlug {
        slugExists as baseSlugExists;
    }
    use SoftDeletes;
    use TracksAuthors;

    public const string ORDER_SETTING_KEY = 'press_publications.order';

    public const ContentOrder DEFAULT_ORDER = ContentOrder::Date;

    /** Sekme yollarıyla çakışmaması için ayrılmış kısa adresler (/basinda/dergiler, /basinda/gazeteler). */
    public const array RESERVED_SLUGS = ['dergiler', 'gazeteler'];

    /** Liste sorgularında okunan hafif kolonlar (gövde ve arama metni yüklenmez). */
    public const array LIST_COLUMNS = [
        'id',
        'title',
        'slug',
        'medium',
        'publication_name',
        'published_on',
        'issue_info',
        'work_type',
        'external_url',
        'excerpt',
        'auto_excerpt',
        'status',
        'published_at',
        'sort_order',
    ];

    #[\Override]
    protected $attributes = [
        'medium' => PressMedium::Magazine->value,
        'work_type' => PressWorkType::Article->value,
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $publication): void {
            $publication->fillDerivedFields();
        });
    }

    protected function blockContentAttribute(): string
    {
        return 'body';
    }

    public function slugExists(string $slug): bool
    {
        return in_array($slug, self::RESERVED_SLUGS, true) || $this->baseSlugExists($slug);
    }

    public static function defaultOrder(): ContentOrder
    {
        return self::DEFAULT_ORDER;
    }

    public static function listOrder(): ContentOrder
    {
        return ContentOrder::fromSetting(self::ORDER_SETTING_KEY, self::defaultOrder());
    }

    public static function setListOrder(ContentOrder $order): void
    {
        app(Settings::class)->set(self::ORDER_SETTING_KEY, $order->value);
    }

    public static function orderSettingKey(): string
    {
        return self::ORDER_SETTING_KEY;
    }

    public function path(): string
    {
        return PressMedium::ALL_PATH.'/'.$this->slug;
    }

    /**
     * Yayın tarihi Türkçe ("2 Ocak 2027"); yoksa null.
     */
    public function publishedOnLabel(): ?string
    {
        return $this->published_on instanceof DateTimeInterface ? TurkishDate::long($this->published_on) : null;
    }

    /**
     * JSON-LD datePublished: yayın tarihi, yoksa yayın anının İstanbul günü.
     */
    public function publicationDate(): ?string
    {
        if ($this->published_on instanceof DateTimeInterface) {
            return $this->published_on->format('Y-m-d');
        }

        $timezone = config('app.display_timezone');

        return $this->published_at?->setTimezone(is_string($timezone) ? $timezone : 'Europe/Istanbul')->format('Y-m-d');
    }

    /**
     * Güvenli dış bağlantı (yalnızca http:// veya https://); güvensiz/boşsa null.
     */
    public function safeExternalUrl(): ?string
    {
        $url = trim((string) $this->external_url);

        if ($url === '' || ! LinkUrl::isSafe($url)) {
            return null;
        }

        return preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }

    /**
     * Yayın künyesi: "Dergi · {Yayın Adı} · {Sayı/Sayfa} · {Tarih}".
     */
    public function citationLine(): string
    {
        return implode(' · ', array_filter([
            $this->medium->label(),
            trim((string) $this->publication_name),
            $this->issue_info !== null ? trim($this->issue_info) : null,
            $this->publishedOnLabel(),
        ], static fn (?string $part): bool => $part !== null && $part !== ''));
    }

    /**
     * Ziyaretçiye gösterilen özet: editörün özeti, yoksa gövdeden üretilen özet, yoksa künye satırı.
     */
    public function summary(): string
    {
        $excerpt = trim((string) $this->excerpt);

        if ($excerpt !== '') {
            return $excerpt;
        }

        $auto = trim((string) $this->auto_excerpt);

        return $auto !== '' ? $auto : $this->citationLine();
    }

    public function hasBodyContent(): bool
    {
        return BlockText::plain($this->body) !== '';
    }

    public function searchableText(): string
    {
        return implode("\n", array_filter([
            $this->title,
            $this->publication_name,
            (string) $this->issue_info,
            $this->medium->label(),
            $this->medium->pluralLabel(),
            $this->work_type->label(),
            (string) $this->excerpt,
            BlockText::plain($this->body),
        ], static fn (string $part): bool => trim($part) !== ''));
    }

    public function sortDateKey(): int
    {
        $date = $this->published_on?->format('Ymd')
            ?? $this->published_at?->format('Ymd');

        return $date !== null ? (int) $date : 0;
    }

    public function sortTimestamp(): int
    {
        return $this->published_at?->getTimestamp() ?? 0;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inMedium(Builder $query, PressMedium $medium): void
    {
        $query->where($this->qualifyColumn('medium'), $medium->value);
    }

    /**
     * Liste sırası (ContentOrder; verilmezse ayarlanan varsayılan).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function siteOrdered(Builder $query, ?ContentOrder $order = null): void
    {
        if (($order ?? self::listOrder()) === ContentOrder::Manual) {
            $query->orderBy($this->qualifyColumn('sort_order'));
        }

        $query->orderByRaw('COALESCE(published_on, DATE(published_at)) DESC')
            ->orderByDesc($this->qualifyColumn('published_at'))
            ->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * Liste için hafif sorgu: gövdesiz kolonlar ve medya (kapak + PDF, N+1 yok).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forList(Builder $query): void
    {
        $query->select(array_map($this->qualifyColumn(...), self::LIST_COLUMNS))->with('media.variants');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medium' => PressMedium::class,
            'work_type' => PressWorkType::class,
            'published_on' => 'immutable_date',
            'body' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return list<string>
     */
    protected function revisionExcluded(): array
    {
        return [...$this->baseRevisionExcluded(), 'auto_excerpt'];
    }

    private function fillDerivedFields(): void
    {
        if (! $this->exists || $this->isDirty('body') || $this->auto_excerpt === null) {
            $prose = BlockText::prose($this->body);
            $this->auto_excerpt = $prose !== '' ? ExcerptGenerator::generate($prose) : null;
        }

        foreach (['issue_info', 'external_url', 'excerpt'] as $attribute) {
            $value = $this->getAttribute($attribute);

            if (is_string($value) && trim($value) === '') {
                $this->setAttribute($attribute, null);
            } elseif (is_string($value)) {
                $this->setAttribute($attribute, trim($value));
            }
        }
    }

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
