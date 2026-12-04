<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında mobil yan menüdeki (drawer) tekil "Etkinlikler" (/etkinlikler) öğesini
 * "Etkinlikler" grup başlığına çevirip altında "Açık Etkinlikler" (site.etkinlikler) ve
 * "Tevhidhâne" (site.etkinlikler.tevhidhane) alt bağlantılarını oluşturur (#65).
 *
 * Yeni kurulumlarda SiteShellSeeder bu yapıyı doğrudan kurar. Idempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    private const string GROUP_LABEL = 'Etkinlikler';

    /** @var list<array{label: string, route_name: string, match_paths: list<string>}> */
    private const array CHILDREN = [
        [
            'label' => 'Açık Etkinlikler',
            'route_name' => 'site.etkinlikler',
            'match_paths' => ['/etkinlik'],
        ],
        [
            'label' => 'Tevhidhâne',
            'route_name' => 'site.etkinlikler.tevhidhane',
            'match_paths' => ['/etkinlikler/tevhidhane'],
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $menuId = $this->drawerMenuId();

        if ($menuId === null) {
            return;
        }

        $group = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.etkinlikler')
                    ->orWhereIn('url', ['/etkinlikler', '/etkinlikler/'])
                    ->orWhere(static function ($existingGroup): void {
                        $existingGroup->where('link_type', 'group')->where('label', self::GROUP_LABEL);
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
                    'label' => self::GROUP_LABEL,
                    'link_type' => 'group',
                    'url' => null,
                    'route_name' => null,
                    'match_paths' => null,
                    'opens_in_new_tab' => false,
                    'updated_at' => $now,
                ]);
        }

        foreach (self::CHILDREN as $index => $child) {
            $this->ensureChild(
                menuId: $menuId,
                parentId: (int) $group->id,
                label: $child['label'],
                routeName: $child['route_name'],
                matchPaths: $child['match_paths'],
                sortOrder: $index + 1,
                now: $now,
            );
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $menuId = $this->drawerMenuId();

        if ($menuId === null) {
            return;
        }

        $group = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('link_type', 'group')
            ->where('label', self::GROUP_LABEL)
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
                'label' => self::GROUP_LABEL,
                'link_type' => 'route',
                'route_name' => 'site.etkinlikler',
                'url' => null,
                'match_paths' => json_encode(['/etkinlik'], JSON_THROW_ON_ERROR),
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * @param  list<string>  $matchPaths
     */
    private function ensureChild(
        int $menuId,
        int $parentId,
        string $label,
        string $routeName,
        array $matchPaths,
        int $sortOrder,
        Carbon $now,
    ): void {
        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $parentId)
            ->where('route_name', $routeName)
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
            'match_paths' => json_encode($matchPaths, JSON_THROW_ON_ERROR),
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => $sortOrder,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function drawerMenuId(): ?int
    {
        $id = DB::table('menus')->where('location', 'drawer')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }
};
