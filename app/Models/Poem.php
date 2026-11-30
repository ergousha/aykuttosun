<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Poetry\PoemCategory;
use App\Domain\Poetry\PoemExcerpt;
use App\Domain\Poetry\PoemParser;
use App\Domain\Poetry\PoemRenderer;
use App\Domain\Poetry\PoemText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Models\Contracts\ShowcaseContent;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Şiir (İG §4.3, TG-APP-10; içerik türü "siir", K-C0-01). Metin düz metindir: satır sonu mısra, boş satır kıta
 * ayırıcı. Kayıtta App\Domain\Poetry\PoemParser ile normalleştirilir (CRLF → LF, satır başı/sonu boşlukları, art
 * arda boş satırlar tek kıta ayırıcısı); mısralar hiçbir zaman birleştirilmez. İmza ayrı alandır ve ziyaretçi
 * sayfasında eski sitedeki gibi son kıta olarak çizilir. Ses (Sesli Dinle) ve PDF HasMedia ile bağlanır.
 *
 * Ziyaretçi sorguları: Poem::forListing()->get() (liste), Poem::visible()->count() (Yazılar sayfasındaki sayı),
 * Poem::visible()->withSlug($slug)->first() (okuma sayfası).
 *
 * @property int $id
 * @property PoemCategory $category
 * @property string $title
 * @property string $body
 * @property string|null $signature
 * @property CarbonImmutable|null $written_at
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Table(name: 'poems')]
#[Fillable(['category', 'title', 'slug', 'body', 'signature', 'written_at', 'status', 'published_at', 'sort_order'])]
class Poem extends Model implements ShowcaseContent
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    #[\Override]
    protected $attributes = [
        'category' => PoemCategory::Siir->value,
        'body' => '',
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $poem): void {
            $poem->body = PoemParser::normalize($poem->body);
            $signature = PoemParser::normalize($poem->signature);
            $poem->signature = $signature === '' ? null : $signature;
        });

        // Sırası verilmeden eklenen şiir listenin sonuna eklenir (eski sitede yeni şiir sondaydı).
        static::creating(static function (self $poem): void {
            if ($poem->sort_order === 0) {
                $max = $poem->newQueryWithoutScopes()->max('sort_order');
                $poem->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });
    }

    public function searchableText(): string
    {
        return $this->title."\n".$this->fullText()->toText();
    }

    /**
     * Şiir metni (imza hariç), kıtalar ve mısralar.
     */
    public function poem(): PoemText
    {
        return PoemParser::parse($this->body);
    }

    public function signatureText(): ?PoemText
    {
        $signature = PoemParser::parse($this->signature);

        return $signature->isEmpty() ? null : $signature;
    }

    /**
     * Eski sitedeki gövdenin karşılığı: şiir + imza (son kıta).
     */
    public function fullText(): PoemText
    {
        $signature = $this->signatureText();

        return $signature instanceof PoemText ? $this->poem()->append($signature) : $this->poem();
    }

    /**
     * <div class="prose poem"> içeriği (kaçışlanmış, eski işaretleme).
     */
    public function renderedPoem(): string
    {
        return PoemRenderer::render($this->poem(), $this->signatureText());
    }

    public function excerpt(): string
    {
        return PoemExcerpt::listExcerpt($this->fullText());
    }

    public function metaDescription(): string
    {
        return PoemExcerpt::description($this->fullText());
    }

    public function structuredText(): string
    {
        return PoemExcerpt::structuredText($this->fullText());
    }

    /**
     * Yazılış tarihi Türkçe ("16 Kasım 2026"); yoksa null.
     */
    public function writtenAtLabel(): ?string
    {
        $date = $this->written_at?->locale('tr');

        return $date instanceof CarbonInterface ? $date->translatedFormat('j F Y') : null;
    }

    public function path(): string
    {
        return '/siir/'.$this->slug;
    }

    /**
     * Listede (görünür şiirler, sırayla) bir önceki şiir.
     */
    public function previousVisible(): ?self
    {
        return $this->neighbourQuery('<')->orderByDesc('sort_order')->orderByDesc('id')->first();
    }

    public function nextVisible(): ?self
    {
        return $this->neighbourQuery('>')->orderBy('sort_order')->orderBy('id')->first();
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
     * Ziyaretçi listesi: görünür şiirler, panel sırasıyla; ses göstergesi için medya önceden yüklenir (N+1 yok).
     * Kategori verilirse yalnızca o bölümün kayıtları döner.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forListing(Builder $query, ?PoemCategory $category = null): void
    {
        $query->visible()->ordered()->with('media.variants');

        if ($category instanceof PoemCategory) {
            $query->where($this->qualifyColumn('category'), $category->value);
        }
    }

    /**
     * Nutuklar ve Hikmetler Divânı görünümü: hem Nutuklar hem Hikmetler tek sorguda (N+1 yok).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forDivanListing(Builder $query): void
    {
        $query->visible()
            ->whereIn($this->qualifyColumn('category'), array_map(static fn (PoemCategory $category): string => $category->value, PoemCategory::divanCases()))
            ->ordered()
            ->with('media.variants');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inCategory(Builder $query, PoemCategory $category): void
    {
        $query->where($this->qualifyColumn('category'), $category->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withSlug(Builder $query, string $slug): void
    {
        $query->where($this->qualifyColumn('slug'), $slug)->with('media.variants');
    }

    /**
     * Önizleme: çöp kutusunda olmayan her şiir (taslak, zamanlanmış, arşiv dahil).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forPreview(Builder $query, int $id): void
    {
        $query->whereKey($id)->with('media.variants');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => PoemCategory::class,
            'written_at' => 'immutable_date',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return Builder<self>
     */
    private function neighbourQuery(string $direction): Builder
    {
        $order = $this->qualifyColumn('sort_order');

        return self::query()
            ->visible()
            ->where($this->qualifyColumn('category'), $this->category->value)
            ->where(fn (Builder $query): Builder => $query->where($order, $direction, $this->sort_order)
                ->orWhere(fn (Builder $same): Builder => $same->where($order, $this->sort_order)->where($this->qualifyColumn('id'), $direction, $this->id)));
    }

    // Ana sayfa vitrini kartı (C1 K-C1-06, entegrasyon K-CE-03).
    public function showcaseTitle(): string
    {
        return (string) $this->title;
    }

    public function showcaseExcerpt(int $length): string
    {
        return PoemExcerpt::excerpt($this->fullText()->toText(), $length);
    }

    public function showcaseUrl(): string
    {
        return $this->path();
    }
}
