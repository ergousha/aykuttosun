<?php

declare(strict_types=1);

use App\Domain\Poetry\PoemCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında:
 *   1. Masaüstü üst menüsünden (header) "Şiirler" öğesini kaldırır ve "Yazılar" öğesinin
 *      match_paths listesine /siir ve /siirler yollarını ekler.
 *   2. Mobil yan menüde (drawer) "Şiirler" öğesini grup başlığına çevirip altında "Şiirler"
 *      (/siirler) ve "Nutuklar ve Hikmetler Divânı" (/siirler/divan) alt bağlantılarını oluşturur.
 *
 * Yeni kurulumlarda SiteShellSeeder bu yapıyı doğrudan kurar. Idempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    private const array POETRY_MATCH_PATHS = ['/siir', '/siirler'];

    public function up(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->updateHeaderMenu();
        $this->updateDrawerMenu();
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->restoreHeaderMenu();
        $this->restoreDrawerMenu();
    }

    private function updateHeaderMenu(): void
    {
        $menuId = $this->menuId('header');

        if ($menuId === null) {
            return;
        }

        $deleted = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.siirler')
                    ->orWhereIn('url', ['/siirler', '/siirler/']);
            })
            ->delete();

        if ($deleted > 0) {
            $this->reindexRootItems($menuId);
        }

        $writings = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.yazilar')
                    ->orWhereIn('url', ['/yazilar', '/yazilar/']);
            })
            ->first(['id', 'match_paths']);

        if ($writings === null) {
            return;
        }

        $paths = $this->decodePaths($writings->match_paths);
        $merged = array_values(array_unique([...$paths, ...self::POETRY_MATCH_PATHS]));

        if ($merged !== $paths) {
            DB::table('menu_items')
                ->where('id', $writings->id)
                ->update([
                    'match_paths' => json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'updated_at' => Carbon::now(),
                ]);
        }
    }

    private function updateDrawerMenu(): void
    {
        $menuId = $this->menuId('drawer');

        if ($menuId === null) {
            return;
        }

        $group = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.siirler')
                    ->orWhereIn('url', ['/siirler', '/siirler/'])
                    ->orWhere(static function ($existingGroup): void {
                        $existingGroup->where('link_type', 'group')->where('label', 'Şiirler');
                    });
            })
            ->first(['id', 'link_type']);

        if ($group === null) {
            return;
        }

        $now = Carbon::now();

        if ($group->link_type !== 'group') {
            DB::table('menu_items')
                ->where('id', $group->id)
                ->update([
                    'label' => 'Şiirler',
                    'link_type' => 'group',
                    'url' => null,
                    'route_name' => null,
                    'match_paths' => null,
                    'opens_in_new_tab' => false,
                    'updated_at' => $now,
                ]);
        }

        $this->ensureDrawerChild(
            menuId: $menuId,
            parentId: (int) $group->id,
            label: 'Şiirler',
            routeName: 'site.siirler',
            legacyUrls: ['/siirler', '/siirler/'],
            matchPaths: null,
            sortOrder: 1,
            now: $now,
        );

        $this->ensureDrawerChild(
            menuId: $menuId,
            parentId: (int) $group->id,
            label: PoemCategory::DIVAN_TITLE,
            routeName: PoemCategory::DIVAN_ROUTE,
            legacyUrls: [PoemCategory::DIVAN_PATH, PoemCategory::DIVAN_PATH.'/'],
            matchPaths: [PoemCategory::Nutuk->listPath(), PoemCategory::Hikmet->listPath()],
            sortOrder: 2,
            now: $now,
        );
    }

    private function restoreHeaderMenu(): void
    {
        $menuId = $this->menuId('header');

        if ($menuId === null) {
            return;
        }

        $writings = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.yazilar')
                    ->orWhereIn('url', ['/yazilar', '/yazilar/']);
            })
            ->first(['id', 'sort_order', 'match_paths']);

        if ($writings !== null) {
            $paths = array_values(array_diff($this->decodePaths($writings->match_paths), self::POETRY_MATCH_PATHS));

            DB::table('menu_items')
                ->where('id', $writings->id)
                ->update([
                    'match_paths' => $paths === [] ? null : json_encode($paths, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                    'updated_at' => Carbon::now(),
                ]);
        }

        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.siirler')
                    ->orWhereIn('url', ['/siirler', '/siirler/']);
            })
            ->exists();

        if ($exists || $writings === null) {
            return;
        }

        $position = max(1, (int) $writings->sort_order + 1);

        DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('sort_order', '>=', $position)
            ->increment('sort_order');

        $now = Carbon::now();

        DB::table('menu_items')->insert([
            'menu_id' => $menuId,
            'parent_id' => null,
            'label' => 'Şiirler',
            'link_type' => 'route',
            'url' => null,
            'route_name' => 'site.siirler',
            'icon' => null,
            'match_paths' => json_encode(['/siir'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function restoreDrawerMenu(): void
    {
        $menuId = $this->menuId('drawer');

        if ($menuId === null) {
            return;
        }

        $group = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('link_type', 'group')
            ->where('label', 'Şiirler')
            ->first(['id']);

        if ($group === null) {
            return;
        }

        DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $group->id)
            ->delete();

        DB::table('menu_items')
            ->where('id', $group->id)
            ->update([
                'link_type' => 'route',
                'route_name' => 'site.siirler',
                'url' => null,
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * @param  list<string>  $legacyUrls
     * @param  list<string>|null  $matchPaths
     */
    private function ensureDrawerChild(
        int $menuId,
        int $parentId,
        string $label,
        string $routeName,
        array $legacyUrls,
        ?array $matchPaths,
        int $sortOrder,
        Carbon $now,
    ): void {
        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $parentId)
            ->where(static function ($query) use ($routeName, $legacyUrls): void {
                $query->where('route_name', $routeName)
                    ->orWhereIn('url', $legacyUrls);
            })
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('menu_items')->insert([
            'menu_id' => $menuId,
            'parent_id' => $parentId,
            'label' => $label,
            'link_type' => 'route',
            'url' => null,
            'route_name' => $routeName,
            'icon' => null,
            'match_paths' => $matchPaths === null ? null : json_encode($matchPaths, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function menuId(string $location): ?int
    {
        $id = DB::table('menus')->where('location', $location)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function reindexRootItems(int $menuId): void
    {
        $ids = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        foreach ($ids as $index => $id) {
            DB::table('menu_items')
                ->where('id', $id)
                ->update(['sort_order' => $index + 1]);
        }
    }

    /**
     * @return list<string>
     */
    private function decodePaths(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => is_string($item) ? $item : '',
            $decoded,
        ), static fn (string $item): bool => $item !== ''));
    }
};
