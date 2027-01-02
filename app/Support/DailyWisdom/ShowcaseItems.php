<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;
use App\Models\HomeFeaturedItem;
use App\Support\Content\ContentModels;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ana sayfanın başka modüllere ait bölümleri (C1, docs/kararlar.md K-C1-06): "Okuma Köşesi" öne çıkarmaları
 * (home_featured_items, çok biçimli başvuru), son yazılar, sohbet serileri ve risaleler. Modeller
 * ContentModels'tan çözülür: modül henüz yoksa (sınıf yok) liste boş döner ve bölüm gizlenir. Her tür TEK
 * sorguyla, yalnızca görünen kayıtlar (scopeVisible) ve medya ilişkisi önceden yüklenerek okunur (N+1 yok);
 * silinen, görünmeyen veya adresi çözülemeyen başvuru sessizce atlanır.
 */
final readonly class ShowcaseItems
{
    /** Okuma Köşesi'nde öne çıkarılabilen türler. */
    public const array FEATURABLE = [
        ContentType::Makale,
        ContentType::Deneme,
        ContentType::Siir,
        ContentType::Basinda,
        ContentType::Eser,
        ContentType::KulliyatSerisi,
        ContentType::Sohbet,
        ContentType::Sayfa,
    ];

    /** Öne çıkarma yoksa Okuma Köşesi eski sitedeki gibi her türün en yenisini gösterir. */
    public const array LATEST_WRITINGS = [ContentType::Makale, ContentType::Deneme, ContentType::Siir];

    public const int MAX_FEATURED = 6;

    public function __construct(private ContentModels $models) {}

    /**
     * Öne çıkarılan kartlar, paneldeki sırayla. Hiç öne çıkarma yoksa son yazılar (eski site: en yeni makale,
     * deneme ve şiir).
     *
     * @return list<ShowcaseCard>
     */
    public function readingCorner(): array
    {
        $references = array_values(array_map(
            static fn (HomeFeaturedItem $item): ShowcaseReference => $item->reference(),
            HomeFeaturedItem::query()->orderBy('sort_order')->orderBy('id')->get()->all(),
        ));

        return $references === [] ? $this->latestWritings() : array_slice($this->cards($references), 0, self::MAX_FEATURED);
    }

    /**
     * @param  list<ShowcaseReference>  $references
     * @return list<ShowcaseCard>
     */
    public function cards(array $references): array
    {
        $loaded = [];

        foreach (ShowcaseReference::idsByType($references) as $type => $ids) {
            $contentType = ContentType::from($type);
            $query = $this->visibleQuery($contentType);

            if (! $query instanceof Builder) {
                continue;
            }

            foreach ($query->whereKey($ids)->get() as $record) {
                $loaded[$type.':'.$record->getKey()] = $record;
            }
        }

        $cards = [];

        foreach ($references as $reference) {
            $record = $loaded[$reference->key()] ?? null;
            $card = $record instanceof Model ? ShowcaseCard::fromModel($reference->type, $record) : null;

            if ($card instanceof ShowcaseCard) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * @return list<ShowcaseCard>
     */
    public function latestWritings(): array
    {
        $cards = [];

        foreach (self::LATEST_WRITINGS as $type) {
            $record = $this->visibleQuery($type)?->reorder()->orderByDesc('published_at')->orderByDesc('id')->first();
            $card = $record instanceof Model ? ShowcaseCard::fromModel($type, $record) : null;

            if ($card instanceof ShowcaseCard) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * Bir türün görünen kayıtları sırasıyla (sort_order, sonra yayın tarihi): sohbet serileri, risaleler.
     *
     * @return list<ShowcaseCard>
     */
    public function listOf(ContentType $type, int $limit, int $excerptLength = 130): array
    {
        $query = $this->visibleQuery($type);

        if (! $query instanceof Builder) {
            return [];
        }

        $cards = [];

        foreach ($query->limit($limit)->get() as $record) {
            $card = ShowcaseCard::fromModel($type, $record, $excerptLength);

            if ($card instanceof ShowcaseCard) {
                $cards[] = $card;
            }
        }

        return $cards;
    }

    /**
     * Panelde öne çıkarma seçimi: türün aranan başlıktaki kayıtları (taslaklar dahil, çöp kutusu hariç).
     *
     * @return array<string, string> "tür:kimlik" → "Başlık"
     */
    public function searchOptions(ContentType $type, string $search, int $limit = 20): array
    {
        $class = $this->models->classFor($type);

        if ($class === null) {
            return [];
        }

        $query = $class::query();

        if ($search !== '' && method_exists($class, 'scopeSearch')) {
            $query->scopes(['search' => [$search]]);
        }

        $options = [];

        foreach ($query->limit($limit)->get() as $record) {
            $label = ShowcaseCard::fromModel($type, $record)->title ?? '#'.$record->getKey();
            $options[$type->value.':'.$record->getKey()] = $label;
        }

        return $options;
    }

    /**
     * Seçili başvurunun panelde gösterilecek adı ("Makale: Başlık"); kayıt yoksa "(silinmiş #12)".
     */
    public function label(ShowcaseReference $reference): string
    {
        $class = $this->models->classFor($reference->type);
        $record = $class === null ? null : $class::query()->whereKey($reference->id)->first();
        $title = $record instanceof Model ? (ShowcaseCard::fromModel($reference->type, $record)->title ?? '#'.$reference->id) : '(bulunamadı #'.$reference->id.')';

        return $reference->type->label().': '.$title;
    }

    /**
     * Modülü (sınıfı) olan öne çıkarılabilir türler.
     *
     * @return array<string, string> tür değeri → Türkçe ad
     */
    public function availableTypes(): array
    {
        $types = [];

        foreach (self::FEATURABLE as $type) {
            if ($this->models->classFor($type) !== null) {
                $types[$type->value] = $type->label();
            }
        }

        return $types;
    }

    /**
     * @return Builder<Model>|null
     */
    private function visibleQuery(ContentType $type): ?Builder
    {
        $class = $this->models->classFor($type);

        if ($class === null) {
            return null;
        }

        $query = $class::query();

        // Modelin kendi görünürlük kuralı (ör. eser: serisi de yayında olmalı, öznitelikli #[Scope]).
        if ($query->getModel()->hasNamedScope('visible')) {
            $query->scopes(['visible']);
        }

        if (method_exists($class, 'media')) {
            $query->with('media.variants');
        }

        $model = $query->getModel();

        // İçerik tablolarının hepsinde sort_order vardır (ContentColumns, TG-DB-04).
        return $query->orderBy($model->qualifyColumn('sort_order'))->orderByDesc($model->qualifyColumn($model->getKeyName()));
    }
}
