<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Blocks\BlockText;
use App\Domain\Pages\AppGuideFields;
use App\Domain\Pages\BiographyFields;
use App\Domain\Pages\ContactFields;
use App\Domain\Pages\FieldValues;
use App\Domain\Pages\PageFields;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\SystemPageProtected;
use App\Domain\Text\ExcerptGenerator;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Sabit sayfa (C7, İG §4.8; ContentType::Sayfa, morph takma adı "sayfa"). Şablon (PageTemplate) sayfanın
 * görünümünü ve alanlarını belirler (docs/kararlar.md K-C7-01):
 *
 *   - Sistem sayfaları (biyografi /aykut-tosun, iletişim /iletisim, uygulama rehberi /uygulama): şablon başına tek
 *     kayıt; kısa adı her zaman eski sitedeki adıdır, şablonu değişmez, silinemez (K-C7-03).
 *   - Genel sayfalar: panelden eklenir, /sayfa/{slug} adresinde, gövdesi içerik bloklarıdır (K-C7-02).
 *
 * Şablona özgü alanlar "fields" JSON'undadır; tipli okuma: biography(), contact(), appGuide().
 *
 * @property int $id
 * @property PageTemplate $template
 * @property string $title
 * @property string|null $nav_label
 * @property string|null $subtitle
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property array<string, mixed>|null $fields
 * @property list<array<string, mixed>>|null $body
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['template', 'title', 'nav_label', 'subtitle', 'meta_title', 'meta_description', 'fields', 'body', 'slug', 'status', 'published_at', 'sort_order'])]
class Page extends Model implements ShowcaseContent
{
    use Auditable;

    /** @use HasFactory<PageFactory> */
    use HasFactory;

    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug {
        fillSlug as protected fillTurkishSlug;
        slugExists as protected turkishSlugExists;
    }
    use SoftDeletes;
    use TracksAuthors;

    #[\Override]
    protected $attributes = [
        'template' => 'genel',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $page): void {
            $page->guardTemplate();
            $page->normalizeFields();
        });

        static::deleting(static function (self $page): void {
            if ($page->isSystem()) {
                throw SystemPageProtected::deletion($page->template);
            }
        });
    }

    protected function blockContentAttribute(): string
    {
        return 'body';
    }

    public function isSystem(): bool
    {
        return $this->template->isSystem();
    }

    /**
     * Ziyaretçi adresi: sistem sayfasında eski adres, genel sayfada /sayfa/{slug}.
     */
    public function path(): string
    {
        return $this->template->path($this->slug);
    }

    /** Yol izinde ve menüde kullanılan kısa ad; boşsa başlık. */
    public function navLabel(): string
    {
        $label = trim((string) $this->nav_label);

        return $label !== '' ? $label : $this->title;
    }

    public function biography(): BiographyFields
    {
        return BiographyFields::fromArray($this->fields ?? []);
    }

    public function contact(): ContactFields
    {
        return ContactFields::fromArray($this->fields ?? []);
    }

    public function appGuide(): AppGuideFields
    {
        return AppGuideFields::fromArray($this->fields ?? []);
    }

    public function templateFields(): ?PageFields
    {
        return $this->template->fields($this->fields ?? []);
    }

    public function searchableText(): string
    {
        return FieldValues::join([
            $this->title,
            (string) $this->nav_label,
            (string) $this->subtitle,
            (string) $this->meta_title,
            (string) $this->meta_description,
            $this->templateFields()?->plainText() ?? '',
            BlockText::plain($this->body),
        ]);
    }

    /**
     * Genel sayfa sistem sayfalarının kısa adlarını alamaz (iletisim → iletisim-2).
     */
    public function slugExists(string $slug): bool
    {
        if (! $this->isSystem() && in_array($slug, PageTemplate::reservedSlugs(), true)) {
            return true;
        }

        return $this->turkishSlugExists($slug);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofTemplate(Builder $query, PageTemplate $template): void
    {
        $query->where($this->qualifyColumn('template'), $template->value);
    }

    /**
     * Tefekkürîlik bölümünün tüm sekmeleri: kök sistem sayfası ilk sırada, ardından alt sekmeler sort_order, id sırasıyla.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function tefekkurilikTabs(Builder $query): void
    {
        $query->whereIn($this->qualifyColumn('template'), [
            PageTemplate::Tefekkurilik->value,
            PageTemplate::TefekkurilikAlt->value,
        ])
            ->orderByRaw('CASE WHEN pages.template = ? THEN 0 ELSE 1 END', [PageTemplate::Tefekkurilik->value])
            ->orderBy($this->qualifyColumn('sort_order'))
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function bySlug(Builder $query, string $slug): void
    {
        $query->where($this->qualifyColumn('slug'), $slug);
    }

    /**
     * Önizlenecek sayfa: yayın durumu ve çöp kutusundan bağımsız.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function previewable(Builder $query, int $id): void
    {
        $query->withoutGlobalScope(SoftDeletingScope::class)->whereKey($id);
    }

    /**
     * Sistem sayfasının kısa adı her zaman eski sitedeki adıdır: panelde veya kodda değiştirilse de geri yazılır.
     */
    protected function fillSlug(): void
    {
        $systemSlug = $this->template->systemSlug();

        if ($systemSlug !== null) {
            $this->setAttribute($this->slugColumn(), $systemSlug);

            return;
        }

        $this->fillTurkishSlug();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template' => PageTemplate::class,
            'fields' => 'array',
            'body' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Şablon kayıttan sonra değişmez; sistem şablonundan (çöp kutusu dahil) yalnızca bir kayıt olabilir.
     *
     * @throws ValidationException
     */
    private function guardTemplate(): void
    {
        if ($this->exists && $this->isDirty('template')) {
            throw ValidationException::withMessages(['template' => 'Sayfanın şablonu sonradan değiştirilemez.']);
        }

        if (! $this->isSystem()) {
            return;
        }

        $duplicate = self::query()->withTrashed()
            ->ofTemplate($this->template)
            ->when($this->exists, fn (Builder $query): Builder => $query->whereKeyNot($this->getKey()))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'template' => sprintf('“%s” bir sistem sayfasıdır ve zaten var; ikinci bir tane oluşturulamaz.', $this->template->getLabel()),
            ]);
        }
    }

    /**
     * Şablon alanları tipli değer nesnesinden geçirilerek kaydedilir (kırpılmış, boş öğeler atılmış); genel
     * sayfanın şablon alanı, sistem sayfasının gövdesi yoktur.
     */
    private function normalizeFields(): void
    {
        $fields = $this->templateFields();
        $this->fields = $fields?->toArray();

        if (! $this->template->hasBody()) {
            $this->body = null;
        }
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        $text = trim((string) $this->meta_description);

        return ExcerptGenerator::generate($text !== '' ? $text : (string) $this->subtitle, $length);
    }

    public function showcaseUrl(): string
    {
        return $this->path();
    }
}
