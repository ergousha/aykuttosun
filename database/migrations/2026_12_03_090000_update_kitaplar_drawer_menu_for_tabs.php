<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında mobil yan menüdeki (drawer) "Kitaplar" grubu altındaki çapa bağlantılarını
 * (/kitaplar#irfan-risaleleri, /kitaplar#ilmi-ve-tasavvufi-eserler) yeni sekmeli sayfa adreslerine
 * (site.kitaplar → /kitaplar ve /kitaplar/ilmi-ve-tasavvufi-eserler) günceller.
 *
 * Yeni kurulumlarda SiteShellSeeder bu yapıyı doğrudan kurar. Idempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    private const string GROUP_LABEL = 'Kitaplar';

    private const string IRFAN_LEGACY_URL = '/kitaplar#irfan-risaleleri';

    private const string ILMI_LEGACY_URL = '/kitaplar#ilmi-ve-tasavvufi-eserler';

    private const string ILMI_TAB_URL = '/kitaplar/ilmi-ve-tasavvufi-eserler';

    public function up(): void
    {
        $groupId = $this->kitaplarGroupId();

        if ($groupId === null) {
            return;
        }

        $now = Carbon::now();

        DB::table('menu_items')
            ->where('parent_id', $groupId)
            ->whereIn('url', [self::IRFAN_LEGACY_URL, '/kitaplar/#irfan-risaleleri', '/kitaplar', '/kitaplar/'])
            ->update([
                'link_type' => 'route',
                'route_name' => 'site.kitaplar',
                'url' => null,
                'updated_at' => $now,
            ]);

        DB::table('menu_items')
            ->where('parent_id', $groupId)
            ->whereIn('url', [self::ILMI_LEGACY_URL, '/kitaplar/#ilmi-ve-tasavvufi-eserler'])
            ->update([
                'link_type' => 'url',
                'route_name' => null,
                'url' => self::ILMI_TAB_URL,
                'updated_at' => $now,
            ]);
    }

    public function down(): void
    {
        $groupId = $this->kitaplarGroupId();

        if ($groupId === null) {
            return;
        }

        $now = Carbon::now();

        DB::table('menu_items')
            ->where('parent_id', $groupId)
            ->where(static function ($query): void {
                $query->where('route_name', 'site.kitaplar')
                    ->orWhereIn('url', ['/kitaplar', '/kitaplar/']);
            })
            ->update([
                'link_type' => 'url',
                'route_name' => null,
                'url' => self::IRFAN_LEGACY_URL,
                'updated_at' => $now,
            ]);

        DB::table('menu_items')
            ->where('parent_id', $groupId)
            ->whereIn('url', [self::ILMI_TAB_URL, self::ILMI_TAB_URL.'/'])
            ->update([
                'link_type' => 'url',
                'route_name' => null,
                'url' => self::ILMI_LEGACY_URL,
                'updated_at' => $now,
            ]);
    }

    private function kitaplarGroupId(): ?int
    {
        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return null;
        }

        $menuId = DB::table('menus')->where('location', 'drawer')->value('id');

        if (! is_numeric($menuId)) {
            return null;
        }

        $groupId = DB::table('menu_items')
            ->where('menu_id', (int) $menuId)
            ->whereNull('parent_id')
            ->where('link_type', 'group')
            ->where('label', self::GROUP_LABEL)
            ->value('id');

        return is_numeric($groupId) ? (int) $groupId : null;
    }
};
