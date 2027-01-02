<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Domain\Content\ContentType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Menüleri veritabanından okuyup şablon için NavItem ağacına çevirir. Tüm menüler tek seferde (iki sorgu)
 * yüklenir; "etkin" öğe verilen yola göre işaretlenir. Etkin olmayan, adresi güvensiz veya rotası olmayan
 * öğeler gösterilmez.
 *
 * İçeriğe giden öğeler (ör. /sohbet/mesnevi, /risale/insan, /aykut-tosun) içerik ziyaretçiye görünmüyorsa (taslak,
 * zamanlanmış, arşiv, çöp kutusu) gösterilmez; bağlantı 404'e gitmez (K-CD-07). Adres site rotasıyla eşlenir;
 * her içerik türü için iki sorgu (var olan ve görünen kısa adlar). Kaydı hiç olmayan adres olduğu gibi kalır
 * (menü içerikten önce kurulabilir).
 */
final class SiteNavigation
{
    /**
     * Ayrıntı rotası → içerik türü ({slug} parametresiyle).
     *
     * @var array<string, ContentType>
     */
    private const array DETAIL_ROUTES = [
        'site.sohbet' => ContentType::Sohbet,
        'site.makale' => ContentType::Makale,
        'site.deneme' => ContentType::Deneme,
        'site.basinda.show' => ContentType::Basinda,
        'site.siir' => ContentType::Siir,
        'site.risale' => ContentType::Eser,
        'site.kitaplar.seri' => ContentType::KulliyatSerisi,
        'site.sayfa' => ContentType::Sayfa,
        'site.tefekkurilik.alt' => ContentType::Sayfa,
    ];

    /** @var array<string, Collection<int, MenuItem>>|null konum → üst düzey öğeler (alt öğeleri yüklü) */
    private ?array $menus = null;

    /** @var array<string, true> görünmeyen içeriğe giden iç yollar */
    private array $hiddenPaths = [];

    /** Gizlenecek yollar önbellekte bir gün durur; anahtar tam sayfa önbelleği sürümünü içerir. */
    private const int HIDDEN_TTL = 86_400;

    public function __construct(
        private readonly Router $router,
        private readonly UrlGenerator $url,
        private readonly PageCache $pageCache,
        private readonly CacheRepository $cache,
    ) {}

    /**
     * @return list<NavItem>
     */
    public function items(MenuLocation $location, string $currentPath): array
    {
        $roots = $this->menus()[$location->value] ?? null;

        if ($roots === null) {
            return [];
        }

        $current = LinkUrl::normalizePath($currentPath);
        $items = [];

        foreach ($roots as $root) {
            $item = $this->toNavItem($root, $current, $location->supportsChildren());

            if ($item instanceof NavItem) {
                $items[] = $item;
            }
        }

        $max = $location->maxItems();

        return $max === null ? $items : array_slice($items, 0, $max);
    }

    /**
     * @return array<string, Collection<int, MenuItem>>
     */
    private function menus(): array
    {
        if ($this->menus !== null) {
            return $this->menus;
        }

        $menus = Menu::query()->get(['id', 'location'])->keyBy('id');
        $items = MenuItem::query()
            ->where('is_active', true)
            ->whereIn('menu_id', $menus->keys())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $byParent = $items->groupBy(static fn (MenuItem $item): int => $item->parent_id ?? 0);
        $result = [];

        foreach ($menus as $menu) {
            $roots = $items->filter(static fn (MenuItem $item): bool => $item->menu_id === $menu->id && $item->parent_id === null)->values();

            foreach ($roots as $root) {
                $root->setRelation('children', $byParent->get($root->id, collect())->values());
            }

            $result[$menu->location->value] = $roots;
        }

        $this->hiddenPaths = $this->cachedHiddenPaths($items);

        return $this->menus = $result;
    }

    /**
     * İçerik kaydedilince, silinince veya zamanlanmış yayının anı gelince PageCache sürümü artar; menü öğeleri
     * değişirse yol listesi değişir. İkisi de anahtardadır, bu yüzden önbellekli sonuç bayatlamaz ve sayfa
     * başına sorgu eklenmez.
     *
     * @param  Collection<int, MenuItem>  $items
     * @return array<string, true>
     */
    private function cachedHiddenPaths(Collection $items): array
    {
        $targets = [];

        foreach ($items as $item) {
            $href = $item->link_type === MenuLinkType::Group ? null : $this->href($item);

            if ($href !== null && LinkUrl::isInternal($href)) {
                $targets[] = $this->visibilityKey($href);
            }
        }

        $targets = array_values(array_unique($targets));
        $key = 'site-nav-hidden:'.$this->pageCache->version().':'.hash('xxh128', implode("\n", $targets));
        $hidden = $this->cache->get($key);

        if (! is_array($hidden)) {
            $hidden = $this->hiddenContentPaths($targets);
            $this->cache->put($key, $hidden, self::HIDDEN_TTL);
        }

        /** @var array<string, true> $hidden */
        return $hidden;
    }

    /**
     * @param  list<string>  $targets
     * @return array<string, true>
     */
    private function hiddenContentPaths(array $targets): array
    {
        $slugs = [];
        $templates = [];

        foreach ($targets as $target) {
            $path = LinkUrl::normalizePath($target);
            $fragment = parse_url($target, PHP_URL_FRAGMENT);
            $route = $this->matchRoute($path);
            $name = $route?->getName();

            if (! $route instanceof Route || $name === null) {
                continue;
            }

            if (isset(self::DETAIL_ROUTES[$name]) && is_string($slug = $route->parameter('slug'))) {
                $slugs[self::DETAIL_ROUTES[$name]->value][$slug][] = $target;
            } elseif ($name === 'site.kitaplar' && is_string($fragment) && $fragment !== '') {
                $slugs[ContentType::KulliyatSerisi->value][$fragment][] = $target;
            } elseif (is_string($template = $route->defaults['template'] ?? null) && PageTemplate::tryFrom($template)?->routeName() === $name) {
                $templates[$template][] = $target;
            }
        }

        $hidden = [];

        foreach ($slugs as $type => $pathsBySlug) {
            $class = ContentType::from($type)->modelClass();
            $existing = $this->slugsOf($class::query()->withoutGlobalScopes(), array_keys($pathsBySlug));
            $visible = $this->slugsOf($class::query()->scopes(['visible']), array_keys($pathsBySlug));

            foreach (array_diff($existing, $visible) as $slug) {
                foreach ($pathsBySlug[$slug] ?? [] as $path) {
                    $hidden[$path] = true;
                }
            }
        }

        if ($templates !== []) {
            $existing = $this->templatesOf(Page::query()->withoutGlobalScopes(), array_keys($templates));
            $visible = $this->templatesOf(Page::query()->visible(), array_keys($templates));

            foreach (array_diff($existing, $visible) as $template) {
                foreach ($templates[$template] ?? [] as $path) {
                    $hidden[$path] = true;
                }
            }
        }

        return $hidden;
    }

    /**
     * @param  Builder<Model>  $query
     * @param  list<string>  $slugs
     * @return list<string>
     */
    private function slugsOf(Builder $query, array $slugs): array
    {
        return array_values(array_map(strval(...), $query->whereIn('slug', $slugs)->pluck('slug')->all()));
    }

    /**
     * @param  Builder<Page>  $query
     * @param  list<string>  $templates
     * @return list<string>
     */
    private function templatesOf(Builder $query, array $templates): array
    {
        return array_values(array_map(
            static fn (mixed $template): string => $template instanceof PageTemplate ? $template->value : (string) $template,
            $query->whereIn('template', $templates)->pluck('template')->all(),
        ));
    }

    private function matchRoute(string $path): ?Route
    {
        try {
            return $this->router->getRoutes()->match(Request::create($this->url->to($path)));
        } catch (HttpException) {
            return null;
        }
    }

    private function toNavItem(MenuItem $item, string $current, bool $withChildren): ?NavItem
    {
        $children = [];

        if ($withChildren) {
            /** @var Collection<int, MenuItem> $childItems */
            $childItems = $item->getRelationValue('children') ?? collect();

            foreach ($childItems as $child) {
                $childItem = $this->toNavItem($child, $current, false);

                if ($childItem instanceof NavItem) {
                    $children[] = $childItem;
                }
            }
        }

        if ($item->link_type === MenuLinkType::Group) {
            // Alt öğesi kalmamış grup başlığı gösterilmez.
            return $children === [] ? null : new NavItem(
                label: $item->label,
                href: null,
                active: array_any($children, static fn (NavItem $child): bool => $child->active),
                children: $children,
            );
        }

        $href = $this->href($item);

        if ($href === null) {
            return null;
        }

        $isInternal = LinkUrl::isInternal($href);
        $path = $isInternal ? LinkUrl::normalizePath($href) : null;
        $visibilityKey = $isInternal ? $this->visibilityKey($href) : null;

        if ($visibilityKey !== null && isset($this->hiddenPaths[$visibilityKey])) {
            return null;
        }

        $isCurrent = $path !== null && ! str_contains($href, '#') && $path === $current;

        return new NavItem(
            label: $item->label,
            href: $href,
            active: $isCurrent || $this->matches($item, $path, $current),
            current: $isCurrent,
            newTab: $item->opens_in_new_tab,
            icon: $item->icon,
            children: $children,
        );
    }

    private function visibilityKey(string $href): string
    {
        $path = LinkUrl::normalizePath($href);
        $fragment = parse_url($href, PHP_URL_FRAGMENT);

        return is_string($fragment) && $fragment !== '' ? $path.'#'.$fragment : $path;
    }

    private function href(MenuItem $item): ?string
    {
        if ($item->link_type === MenuLinkType::Route) {
            $name = (string) $item->route_name;

            return $name !== '' && $this->router->has($name) ? $this->url->route($name, [], false) : null;
        }

        $url = trim((string) $item->url);

        return LinkUrl::isSafe($url) ? $url : null;
    }

    /**
     * Alt yollar (öğe "/sohbetler" iken "/sohbetler/x") ve match_paths önekleri öğeyi etkin yapar. Ana sayfa
     * ("/") yalnızca kendisinde etkindir.
     */
    private function matches(MenuItem $item, ?string $path, string $current): bool
    {
        $prefixes = $item->match_paths ?? [];

        if ($path !== null && $path !== '/') {
            $prefixes[] = $path;
        }

        foreach ($prefixes as $prefix) {
            $prefix = LinkUrl::normalizePath((string) $prefix);

            if ($prefix === '/') {
                continue;
            }

            if ($current === $prefix || str_starts_with($current, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
