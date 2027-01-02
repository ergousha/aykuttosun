<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Content\ContentType;
use App\Domain\Pages\PageTemplate;
use App\Models\Page;
use App\Support\Content\ContentModels;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Routing\Route;

/**
 * Ziyaretçi rotasından okunan içeriği bulur (TG-APP-25, docs/kararlar.md K-D3-01). Sayılan sayfalar içeriklerin
 * kendi sayfalarıdır (listeler, ana sayfa, arama sayılmaz):
 *
 *   site.makale, site.deneme, site.siir, site.risale, site.sohbet, site.sayfa, site.etkinlik  → {slug}
 *   site.biyografi, site.tefekkurilik, site.iletisim, site.uygulama                            → sistem sayfası
 *
 * Kısa ad → kimlik eşlemesi önbellekte tam sayfa önbelleğinin sürümüyle tutulur: önbellekten sunulan sayfada
 * da veritabanına yalnızca sayaç yazılır; içerik kaydedilince sürüm arttığından eşleme bayatlamaz. Yeni bir
 * içerik sayfası rotası buraya eklenir; tests/Feature/Statistics/PageViewSubjectsTest bunu denetler.
 */
final readonly class PageViewSubjects
{
    /** Rota adı → içerik türü ({slug} parametreli içerik sayfaları). */
    public const array SLUG_ROUTES = [
        'site.makale' => ContentType::Makale,
        'site.deneme' => ContentType::Deneme,
        'site.basinda.show' => ContentType::Basinda,
        'site.siir' => ContentType::Siir,
        'site.risale' => ContentType::Eser,
        'site.kitaplar.seri' => ContentType::KulliyatSerisi,
        'site.sohbet' => ContentType::Sohbet,
        'site.sayfa' => ContentType::Sayfa,
        'site.tefekkurilik.alt' => ContentType::Sayfa,
        'site.etkinlik' => ContentType::Etkinlik,
    ];

    public const int CACHE_SECONDS = 86_400;

    public function __construct(
        private ContentModels $models,
        private PageCache $pageCache,
        private CacheRepository $cache,
    ) {}

    /**
     * @return list<string> okunma sayılan rota adları
     */
    public static function routeNames(): array
    {
        $names = array_keys(self::SLUG_ROUTES);

        foreach (PageTemplate::systemCases() as $template) {
            $names[] = $template->routeName();
        }

        return $names;
    }

    public function forRoute(?Route $route): ?PageViewSubject
    {
        $name = $route?->getName();

        if (! $route instanceof Route || $name === null) {
            return null;
        }

        $type = self::SLUG_ROUTES[$name] ?? null;

        if ($type instanceof ContentType) {
            $slug = $route->parameter('slug');

            return is_string($slug) && $slug !== '' ? $this->resolve($name, $slug, fn (): ?int => $this->idForSlug($type, $slug), $type) : null;
        }

        foreach (PageTemplate::systemCases() as $template) {
            if ($template->routeName() === $name) {
                return $this->resolve($name, $template->value, static function () use ($template): ?int {
                    $id = Page::ofTemplate($template)->value('id');

                    return is_numeric($id) ? (int) $id : null;
                }, ContentType::Sayfa);
            }
        }

        return null;
    }

    /**
     * @param  callable(): ?int  $lookup
     */
    private function resolve(string $route, string $slug, callable $lookup, ContentType $type): ?PageViewSubject
    {
        $key = 'page-views:subject:'.$this->pageCache->version().':'.$route.':'.$slug;

        /** @var int|string|null $id */
        $id = $this->cache->remember($key, self::CACHE_SECONDS, static fn (): int => $lookup() ?? 0);

        return is_numeric($id) && (int) $id > 0 ? new PageViewSubject($type, (int) $id) : null;
    }

    private function idForSlug(ContentType $type, string $slug): ?int
    {
        $class = $this->models->classFor($type);

        if ($class === null) {
            return null;
        }

        $id = $class::query()->where('slug', $slug)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
}
