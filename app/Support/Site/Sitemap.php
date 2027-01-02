<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Domain\Pages\PageTemplate;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Press\PressMedium;
use App\Models\Article;
use App\Models\Book;
use App\Models\BookSeries;
use App\Models\Contracts\ShowcaseContent;
use App\Models\Essay;
use App\Models\Page;
use App\Models\Poem;
use App\Models\PressPublication;
use App\Models\TalkSeries;
use App\Support\Events\EventCatalog;
use App\Support\PageCache\PageCache;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * /sitemap.xml (docs/kararlar.md K-CE-08): eski sitenin statik sitemap.xml'inin sırasıyla sabit sayfalar ve bütün
 * modüllerin ziyaretçiye görünen kayıtları; adresler eğik çizgisiz ve mutlak (APP_URL). Taslak, zamanlanmış,
 * çöp kutusundaki kayıt, önizleme ve test adresleri yoktur. Çıktı önbellekte tam sayfa önbelleğinin sürümüyle
 * anahtarlanır: içerik kaydedilince (PageCache::bump) veya zamanlanmış yayının anı gelince (bumpAt) yenilenir.
 */
final readonly class Sitemap
{
    private const int TTL = 86_400;

    public function __construct(
        private SiteShell $shell,
        private PageCache $pageCache,
        private CacheRepository $cache,
        private EventCatalog $events,
    ) {}

    public function xml(): string
    {
        $key = 'sitemap:'.$this->pageCache->version();
        $xml = $this->cache->get($key);

        if (! is_string($xml)) {
            $xml = $this->render();
            $this->cache->put($key, $xml, self::TTL);
        }

        return $xml;
    }

    /**
     * @return list<array{path: string, priority: string, lastmod: string|null}>
     */
    public function entries(): array
    {
        $entries = [$this->entry('/', '1.0')];
        $system = Page::query()->visible()->whereIn('template', array_map(static fn (PageTemplate $template): string => $template->value, PageTemplate::systemCases()))->get(['id', 'slug', 'template', 'updated_at'])->keyBy(static fn (Page $page): string => $page->template->value);

        array_push($entries, ...$this->page($system->get(PageTemplate::Biography->value)));
        array_push($entries, ...$this->page($system->get(PageTemplate::Tefekkurilik->value)));
        array_push($entries, ...$this->details(Page::query()->visible()->where('template', PageTemplate::TefekkurilikAlt->value)->orderBy('sort_order')->orderBy('id'), ['id', 'slug', 'template', 'updated_at']));
        $entries[] = $this->entry('/sohbetler');
        array_push($entries, ...$this->details(TalkSeries::query()->visible()->scopes(['ordered']), ['id', 'slug', 'updated_at']));
        $entries[] = $this->entry('/podcastler');
        // Etkinlikler (D1, K-D1-01): liste ve yaklaşan etkinliklerin sayfaları; biten etkinlik haritadan düşer
        // (bitiş anı PageCache::bumpAt ile sürümü artırır). Yalnızca adres ve tarih: Zoom bilgisi yok (TG-APP-14).
        $entries[] = $this->entry('/etkinlikler');

        foreach ($this->events->sitemapEntries() as $event) {
            $entries[] = $this->entry($event['path'], '0.6', $event['updated_at']);
        }

        $entries[] = $this->entry('/kitaplar');

        foreach (BookSeries::query()->visible()->scopes(['ordered'])->get(['id', 'slug', 'updated_at'])->slice(1) as $series) {
            $entries[] = $this->entry('/kitaplar/'.$series->slug, '0.6', $series->updated_at);
        }

        array_push($entries, ...$this->details(Book::query()->visible()->scopes(['inReadingOrder']), ['id', 'slug', 'series_id', 'updated_at']));
        $entries[] = $this->entry('/yazilar');
        $entries[] = $this->entry('/makaleler');
        array_push($entries, ...$this->details(Article::query()->visible()->scopes(['siteOrdered']), ['id', 'slug', 'updated_at']));
        $entries[] = $this->entry('/denemeler');
        array_push($entries, ...$this->details(Essay::query()->visible()->scopes(['siteOrdered']), ['id', 'slug', 'updated_at']));
        $entries[] = $this->entry(PressMedium::ALL_PATH);
        $entries[] = $this->entry(PressMedium::Magazine->listPath());
        $entries[] = $this->entry(PressMedium::Newspaper->listPath());
        array_push($entries, ...$this->details(PressPublication::query()->visible()->scopes(['siteOrdered']), ['id', 'slug', 'updated_at']));
        $entries[] = $this->entry('/siirler');
        $entries[] = $this->entry(PoemCategory::DIVAN_PATH);
        $entries[] = $this->entry(PoemCategory::Nutuk->listPath());
        $entries[] = $this->entry(PoemCategory::Hikmet->listPath());
        array_push($entries, ...$this->details(Poem::query()->visible()->scopes(['ordered']), ['id', 'slug', 'updated_at']));
        $entries[] = $this->entry('/sozler');
        array_push($entries, ...$this->page($system->get(PageTemplate::Contact->value)));
        array_push($entries, ...$this->page($system->get(PageTemplate::AppGuide->value)));
        array_push($entries, ...$this->details(Page::query()->visible()->where('template', PageTemplate::General->value)->orderBy('sort_order')->orderBy('id'), ['id', 'slug', 'template', 'updated_at']));

        return $entries;
    }

    private function render(): string
    {
        $lines = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];

        foreach ($this->entries() as $entry) {
            $loc = htmlspecialchars($this->shell->canonicalUrl($entry['path']), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $lastmod = $entry['lastmod'] === null ? '' : '<lastmod>'.$entry['lastmod'].'</lastmod>';
            $lines[] = '  <url><loc>'.$loc.'</loc>'.$lastmod.'<priority>'.$entry['priority'].'</priority></url>';
        }

        $lines[] = '</urlset>';

        return implode("\n", $lines)."\n";
    }

    /**
     * Sistem sayfası görünürse girişi (taslağa alınmışsa yok).
     *
     * @return list<array{path: string, priority: string, lastmod: string|null}>
     */
    private function page(?Page $page): array
    {
        return $page instanceof Page ? [$this->entry($page->showcaseUrl(), '0.6', $page->updated_at)] : [];
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $columns
     * @return list<array{path: string, priority: string, lastmod: string|null}>
     */
    private function details(Builder $query, array $columns): array
    {
        $model = $query->getModel();
        $entries = [];

        foreach ($query->get(array_map($model->qualifyColumn(...), $columns)) as $record) {
            if ($record instanceof ShowcaseContent) {
                $entries[] = $this->entry($record->showcaseUrl(), '0.8', $record->getAttribute('updated_at'));
            }
        }

        return $entries;
    }

    /**
     * @return array{path: string, priority: string, lastmod: string|null}
     */
    private function entry(string $path, string $priority = '0.6', mixed $lastmod = null): array
    {
        return [
            'path' => $path,
            'priority' => $priority,
            'lastmod' => $lastmod instanceof DateTimeInterface ? $lastmod->format('Y-m-d') : null,
        ];
    }
}
