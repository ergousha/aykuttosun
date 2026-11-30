<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockText;
use App\Domain\Pages\FieldValues;
use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Publishing\ContentStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Var olan veritabanlarında Tefekkürîlik sistem sayfasını (/tefekkurilik) ve "Aykut Tosun"
 * bağlantısının bulunduğu menülerde (header, drawer) hemen sonrasına "Tefekkürîlik" öğesini
 * idempotent biçimde ekler; yeni kurulumlarda PageSeeder ve SiteShellSeeder ekler (K-ED-07).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ensurePage();

        if (! Schema::hasTable('menus') || ! Schema::hasTable('menu_items')) {
            return;
        }

        $this->ensureMenuItem('header');
        $this->ensureMenuItem('drawer');
    }

    public function down(): void
    {
        if (Schema::hasTable('menus') && Schema::hasTable('menu_items')) {
            $menuIds = DB::table('menus')
                ->whereIn('location', ['header', 'drawer'])
                ->pluck('id')
                ->all();

            if ($menuIds !== []) {
                DB::table('menu_items')
                    ->whereIn('menu_id', $menuIds)
                    ->whereNull('parent_id')
                    ->where('route_name', 'site.tefekkurilik')
                    ->delete();
            }
        }

        if (Schema::hasTable('pages')) {
            DB::table('pages')
                ->where('template', PageTemplate::Tefekkurilik->value)
                ->delete();
        }
    }

    private function ensurePage(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        // Yalnızca önceden tohumlanmış (sistem sayfaları bulunan) veritabanlarında ekle; boş veritabanında PageSeeder kurar.
        $hasExistingSystemPage = DB::table('pages')
            ->where('template', PageTemplate::Biography->value)
            ->exists();

        if (! $hasExistingSystemPage) {
            return;
        }

        $exists = DB::table('pages')
            ->where('template', PageTemplate::Tefekkurilik->value)
            ->exists();

        if ($exists) {
            return;
        }

        $defaults = TefekkurilikPage::defaults();
        $now = Carbon::now();
        $searchText = FieldValues::join([
            $defaults['title'],
            $defaults['nav_label'],
            $defaults['meta_title'],
            $defaults['meta_description'],
            BlockText::plain($defaults['body']),
        ]);

        DB::table('pages')->insert([
            'template' => PageTemplate::Tefekkurilik->value,
            'title' => $defaults['title'],
            'nav_label' => $defaults['nav_label'],
            'subtitle' => $defaults['subtitle'],
            'meta_title' => $defaults['meta_title'],
            'meta_description' => $defaults['meta_description'],
            'fields' => null,
            'body' => json_encode($defaults['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'slug' => PageTemplate::Tefekkurilik->systemSlug(),
            'status' => ContentStatus::Published->value,
            'published_at' => $now,
            'sort_order' => 0,
            'search_text' => $searchText,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ]);
    }

    private function ensureMenuItem(string $location): void
    {
        $menuId = DB::table('menus')->where('location', $location)->value('id');

        if (! is_int($menuId) && ! is_string($menuId)) {
            return;
        }

        $exists = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->where(static function ($query): void {
                $query->where('route_name', 'site.tefekkurilik')
                    ->orWhereIn('url', ['/tefekkurilik', '/tefekkurilik/']);
            })
            ->exists();

        if ($exists) {
            return;
        }

        $anchorOrder = DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where(static function ($query): void {
                $query->where('route_name', 'site.biyografi')
                    ->orWhereIn('url', ['/aykut-tosun', '/aykut-tosun/']);
            })
            ->value('sort_order');

        // Yalnızca "Aykut Tosun" bağlantısı bulunan menüde hemen sonrasına ekle.
        if (! is_numeric($anchorOrder)) {
            return;
        }

        $position = max(1, (int) $anchorOrder + 1);

        DB::table('menu_items')
            ->where('menu_id', $menuId)
            ->whereNull('parent_id')
            ->where('sort_order', '>=', $position)
            ->increment('sort_order');

        $now = Carbon::now();

        DB::table('menu_items')->insert([
            'menu_id' => (int) $menuId,
            'parent_id' => null,
            'label' => 'Tefekkürîlik',
            'link_type' => 'route',
            'url' => null,
            'route_name' => 'site.tefekkurilik',
            'icon' => null,
            'match_paths' => null,
            'opens_in_new_tab' => false,
            'is_active' => true,
            'sort_order' => $position,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
