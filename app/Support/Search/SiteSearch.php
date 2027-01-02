<?php

declare(strict_types=1);

namespace App\Support\Search;

use App\Domain\Content\ContentType;
use App\Domain\Poetry\PoemExcerpt;
use App\Domain\Text\ExcerptGenerator;
use App\Domain\Text\TurkishNormalizer;
use App\Models\Book;
use App\Models\Contracts\ShowcaseContent;
use App\Models\Hadith;
use App\Models\Poem;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\Content\ContentModels;
use Illuminate\Database\Eloquent\Model;

/**
 * Site geneli arama (TG-APP-22, TG-DB-06, İG §7; docs/kararlar.md K-CE-05). Her içerik türünde
 * HasSearchText::scopeSearch() (search_text FULLTEXT; sorguya da TurkishNormalizer uygulanır) ve yalnızca
 * ziyaretçiye görünen kayıtlar (visible(): eserde serisi de yayında olmalı). Tür başına en çok PER_TYPE sonuç,
 * yayın tarihine göre en yeni önce; tür başına tek sorgu ve yalnızca gereken kolonlar (risale gövdesi ve arama
 * metni okunmaz).
 */
final readonly class SiteSearch
{
    public const int PER_TYPE = 10;

    public const int MAX_QUERY_LENGTH = 100;

    private const int EXCERPT_LENGTH = 160;

    /** Sonuç gruplarının sırası ve her türün okunan kolonları. */
    private const array COLUMNS = [
        'makale' => ['id', 'slug', 'title', 'excerpt', 'auto_excerpt'],
        'deneme' => ['id', 'slug', 'title', 'excerpt', 'auto_excerpt'],
        'siir' => ['id', 'slug', 'category', 'title', 'body', 'signature'],
        'basinda' => ['id', 'slug', 'title', 'medium', 'publication_name', 'published_on', 'issue_info', 'excerpt', 'auto_excerpt'],
        'eser' => ['id', 'slug', 'title', 'subtitle', 'series_id'],
        'kulliyat-serisi' => ['id', 'slug', 'title', 'description'],
        'sohbet' => ['id', 'slug', 'title', 'summary', 'description'],
        'sayfa' => ['id', 'slug', 'title', 'template', 'subtitle', 'meta_description'],
        'soz' => ['id', 'slug', 'text'],
        'ayet' => ['id', 'slug', 'text', 'surah_name', 'surah_number', 'ayah'],
        'hadis' => ['id', 'slug', 'intro', 'text', 'source'],
    ];

    public function __construct(private ContentModels $models) {}

    /**
     * Sorgu aranabilir mi (normalleştirilince en az bir harf/rakam kalıyor mu)?
     */
    public static function isSearchable(string $query): bool
    {
        return TurkishNormalizer::tokens(self::clip($query)) !== [];
    }

    public static function clip(string $query): string
    {
        return mb_substr(trim($query), 0, self::MAX_QUERY_LENGTH);
    }

    /**
     * @return list<SearchGroup> yalnızca sonucu olan türler, COLUMNS sırasıyla
     */
    public function search(string $query): array
    {
        $query = self::clip($query);

        if (! self::isSearchable($query)) {
            return [];
        }

        $groups = [];

        foreach (self::COLUMNS as $value => $columns) {
            $type = ContentType::from($value);
            $class = $this->models->classFor($type);

            if ($class === null) {
                continue;
            }

            $builder = $class::query();
            $model = $builder->getModel();
            $records = $builder
                ->select(array_map($model->qualifyColumn(...), $columns))
                ->scopes(['visible', 'search' => [$query]])
                ->reorder()
                ->orderByDesc($model->qualifyColumn('published_at'))
                ->orderByDesc($model->qualifyColumn('id'))
                ->limit(self::PER_TYPE + 1)
                ->get();

            if ($records->isEmpty()) {
                continue;
            }

            $hits = array_map(fn (Model $record): SearchHit => $this->hit($type, $record), $records->take(self::PER_TYPE)->all());
            $groups[] = new SearchGroup($type, array_values($hits), $records->count() > self::PER_TYPE);
        }

        return $groups;
    }

    private function hit(ContentType $type, Model $record): SearchHit
    {
        return match (true) {
            $record instanceof Verse => new SearchHit($record->reference()->format(), (string) $record->text),
            $record instanceof Hadith => new SearchHit((string) $record->source, (string) $record->text),
            $record instanceof Saying => new SearchHit('Söz', (string) $record->text, '/sozler'),
            $record instanceof Poem => new SearchHit($record->title, PoemExcerpt::excerpt($record->fullText()->toText(), self::EXCERPT_LENGTH), $record->path()),
            $record instanceof Book => new SearchHit($record->title, (string) $record->subtitle, $record->showcaseUrl()),
            $record instanceof ShowcaseContent => new SearchHit($record->showcaseTitle(), $record->showcaseExcerpt(self::EXCERPT_LENGTH), $record->showcaseUrl()),
            default => new SearchHit($type->label().' #'.$record->getKey(), ExcerptGenerator::generate((string) $record->getAttribute('title'), self::EXCERPT_LENGTH)),
        };
    }
}
