<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında masaüstü üst menüsü (header) ve sayfa altı (footer) menülerine
 * "Etkinlikler" bağlantısını idempotent biçimde ekler; yeni kurulumlarda SiteShellSeeder ekler.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->ensureMenuItem('header', afterRoute: 'site.sohbetler', afterUrls: ['/sohbetler', '/sohbetler/'], defaultPosition: 4);
        $this->ensureMenuItem('footer', afterRoute: null, afterUrls: [], defaultPosition: 1);
    }

    public function down(): void
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $menuIds = DB::table('menus')
            ->whereIn('location', ['header', 'footer'])
            ->pluck('id')
            ->all();

        if ($menuIds === []) {
            return;
        }

        DB::table('menu_items')
            ->whereIn('menu_id', $menuIds)
            ->whereNull('parent_id')
            ->where('route_name', 'site.etkinlikler')
            ->delete();
    }

    /**
     * @param  list<string>  $afterUrls
     */
    private function ensureMenuItem(string $location, ?string $afterRoute, array $afterUrls, int $defaultPosition): void
    {
        $menuId = DB::table('menus')->where('location', $location)->value('id');

        if (! is_int($menuId) && ! is_string($menuId)) {
            return;
        }

        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where(static function ($query): void {
                $query->where('route_name', 'site.etkinlikler')
                    ->orWhereIn('url', ['/etkinlikler', '/etkinlikler/']);
            })
            ->exists();

        if ($exists) {
            return;
        }

        $position = $defaultPosition;

        if ($afterRoute !== null) {
            $anchorOrder = DB::table('menu_items')
                ->where('menu_id', $menuId)
                ->whereNull('parent_id')
                ->where(static function ($query) use ($afterRoute, $afterUrls): void {
                    $query->where('route_name', $afterRoute);
                    if ($afterUrls !== []) {
                        $query->orWhereIn('url', $afterUrls);
                    }
                })
                ->value('sort_order');

            if (is_numeric($anchorOrder)) {
                $position = (int) $anchorOrder + 1;
            }
        }

        DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('sort_order', '>=', $position)
            ->increment('sort_order');

        $now = Carbon::now();

        DB::table('menu_items')->insert([
            'menu_id' => (int) $menuId,
            'parent_id' => null,
            'label' => 'Etkinlikler',
            'link_type' => 'route',
            'url' => null,
            'route_name' => 'site.etkinlikler',
            'icon' => null,
            'match_paths' => json_encode(['/etkinlik'], JSON_THROW_ON_ERROR),
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
