<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Routing\Router;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Collection;

/**
 * Menüleri veritabanından okuyup şablon için NavItem ağacına çevirir. Tüm menüler tek seferde (iki sorgu)
 * yüklenir; "etkin" öğe verilen yola göre işaretlenir. Etkin olmayan, adresi güvensiz veya rotası olmayan
 * öğeler gösterilmez.
 */
final class SiteNavigation
{
    /** @var array<string, Collection<int, MenuItem>>|null konum → üst düzey öğeler (alt öğeleri yüklü) */
    private ?array $menus = null;

    public function __construct(
        private readonly Router $router,
        private readonly UrlGenerator $url,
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

        return $this->menus = $result;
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

        $path = LinkUrl::isInternal($href) ? LinkUrl::normalizePath($href) : null;
        $isCurrent = $path !== null && $path === $current;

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
