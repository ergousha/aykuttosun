<?php

declare(strict_types=1);

use App\Domain\Press\PressMedium;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında:
 *   1. Masaüstü üst menüsü (header) ve mobil alt çubuktaki (tabbar) "Yazılar" öğesinin match_paths
 *      listesine `/basinda` yolunu ekler.
 *   2. Mobil çekmece menüsündeki (drawer) "Yazılar" grubu altına "Basında Yayımlananlar" (site.basinda)
 *      bağlantısını ekler (#127).
 *
 * Yeni kurulumlarda SiteShellSeeder bu yapıyı doğrudan kurar. Idempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    private const string MATCH_PATH = PressMedium::ALL_PATH;

    private const string DRAWER_GROUP_LABEL = 'Yazılar';

    public function up(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->addMatchPath('header');
        $this->addMatchPath('tabbar');
        $this->addDrawerChild();
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->removeMatchPath('header');
        $this->removeMatchPath('tabbar');
        $this->removeDrawerChild();
    }

    private function addMatchPath(string $location): void
    {
        $item = $this->writingsRootItem($location);

        if ($item === null) {
            return;
        }

        $paths = $this->decodePaths($item['match_paths']);
        $merged = array_values(array_unique([...$paths, self::MATCH_PATH]));

        if ($merged === $paths) {
            return;
        }

        DB::table('menu_items')
            ->where('id', $item['id'])
            ->update([
                'match_paths' => json_encode($merged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'updated_at' => Carbon::now(),
            ]);
    }

    private function removeMatchPath(string $location): void
    {
        $item = $this->writingsRootItem($location);

        if ($item === null) {
            return;
        }

        $paths = $this->decodePaths($item['match_paths']);
        $filtered = array_values(array_diff($paths, [self::MATCH_PATH]));

        if ($filtered === $paths) {
            return;
        }

        DB::table('menu_items')
            ->where('id', $item['id'])
            ->update([
                'match_paths' => $filtered === [] ? null : json_encode($filtered, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'updated_at' => Carbon::now(),
            ]);
    }

    private function addDrawerChild(): void
    {
        $menuId = $this->menuId('drawer');

        if ($menuId === null) {
            return;
        }

        $groupId = $this->drawerWritingsGroupId($menuId);

        if ($groupId === null) {
            return;
        }

        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $groupId)
            ->where(static function ($query): void {
                $query->where('route_name', PressMedium::ALL_ROUTE)
                    ->orWhereIn('url', [PressMedium::ALL_PATH, PressMedium::ALL_PATH.'/']);
            })
            ->exists();

        if ($exists) {
            return;
        }

        $maxOrder = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $groupId)
            ->max('sort_order');

        $now = Carbon::now();

        DB::table('menu_items')->insert([
            'menu_id' => $menuId,
            'parent_id' => $groupId,
            'label' => PressMedium::ALL_TITLE,
            'link_type' => 'route',
            'url' => null,
            'route_name' => PressMedium::ALL_ROUTE,
            'icon' => null,
            'match_paths' => json_encode([self::MATCH_PATH], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => (is_numeric($maxOrder) ? (int) $maxOrder : 0) + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function removeDrawerChild(): void
    {
        $menuId = $this->menuId('drawer');

        if ($menuId === null) {
            return;
        }

        $groupId = $this->drawerWritingsGroupId($menuId);

        if ($groupId === null) {
            return;
        }

        DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $groupId)
            ->where(static function ($query): void {
                $query->where('route_name', PressMedium::ALL_ROUTE)
                    ->orWhereIn('url', [PressMedium::ALL_PATH, PressMedium::ALL_PATH.'/']);
            })
            ->delete();
    }

    /**
     * @return array{id: int, match_paths: string|null}|null
     */
    private function writingsRootItem(string $location): ?array
    {
        $menuId = $this->menuId($location);

        if ($menuId === null) {
            return null;
        }

        $row = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.yazilar')
                    ->orWhereIn('url', ['/yazilar', '/yazilar/']);
            })
            ->first(['id', 'match_paths']);

        if ($row === null || ! isset($row->id) || ! is_numeric($row->id)) {
            return null;
        }

        return [
            'id' => (int) $row->id,
            'match_paths' => isset($row->match_paths) && is_string($row->match_paths) ? $row->match_paths : null,
        ];
    }

    private function drawerWritingsGroupId(int $menuId): ?int
    {
        $id = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('link_type', 'group')
            ->where('label', self::DRAWER_GROUP_LABEL)
            ->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    private function menuId(string $location): ?int
    {
        $id = DB::table('menus')->where('location', $location)->value('id');

        return is_numeric($id) ? (int) $id : null;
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
