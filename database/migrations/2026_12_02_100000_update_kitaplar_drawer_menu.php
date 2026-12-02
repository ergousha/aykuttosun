<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında mobil yan menüdeki (drawer) tekil "Kitaplar · İrfan Risaleleri" (/kitaplar) öğesini
 * "Kitaplar" grup başlığına çevirip altında "İrfan Risaleleri" (/kitaplar#irfan-risaleleri) ve
 * "İlmî ve Tasavvufî Eserler" (/kitaplar#ilmi-ve-tasavvufi-eserler) alt bağlantılarını oluşturur.
 *
 * Yeni kurulumlarda SiteShellSeeder bu yapıyı doğrudan kurar. Idempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    private const string LEGACY_LABEL = 'Kitaplar · İrfan Risaleleri';

    private const string GROUP_LABEL = 'Kitaplar';

    /** @var list<array{label: string, url: string, legacy_urls: list<string>}> */
    private const array CHILDREN = [
        [
            'label' => 'İrfan Risaleleri',
            'url' => '/kitaplar#irfan-risaleleri',
            'legacy_urls' => ['/kitaplar#irfan-risaleleri', '/kitaplar/#irfan-risaleleri'],
        ],
        [
            'label' => 'İlmî ve Tasavvufî Eserler',
            'url' => '/kitaplar#ilmi-ve-tasavvufi-eserler',
            'legacy_urls' => ['/kitaplar#ilmi-ve-tasavvufi-eserler', '/kitaplar/#ilmi-ve-tasavvufi-eserler'],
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
                $query->where('route_name', 'site.kitaplar')
                    ->orWhereIn('url', ['/kitaplar', '/kitaplar/'])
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
                url: $child['url'],
                legacyUrls: $child['legacy_urls'],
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
                'label' => self::LEGACY_LABEL,
                'link_type' => 'route',
                'route_name' => 'site.kitaplar',
                'url' => null,
                'updated_at' => Carbon::now(),
            ]);
    }

    /**
     * @param  list<string>  $legacyUrls
     */
    private function ensureChild(
        int $menuId,
        int $parentId,
        string $label,
        string $url,
        array $legacyUrls,
        int $sortOrder,
        Carbon $now,
    ): void {
        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where('parent_id', $parentId)
            ->whereIn('url', $legacyUrls)
            ->exists();

        if ($exists) {
            return;
        }

        DB::table('menu_items')->insert([
            'menu_id' => $menuId,
            'parent_id' => $parentId,
            'label' => $label,
            'link_type' => 'url',
            'url' => $url,
            'route_name' => null,
            'icon' => null,
            'match_paths' => null,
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
