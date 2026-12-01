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
 * Var olan veritabanlarında Tefekkürîlik bölümünü dinamik alt sekmelere böler (K-ED-12):
 *   - Kök /tefekkurilik sayfası hâlâ ilk varsayılan birleşik metne (TefekkurilikPage::legacyBody) sahipse
 *     başlığı "Tefekkürîlik" ve gövdesi yalnızca Tefekkürîlik paragrafları olacak biçimde güncellenir;
 *     editör tarafından düzenlendiyse üzerine yazılmaz (veri kaybı koruması).
 *   - Varsayılan alt sekmeler ("Tefekkürîliğin Sembolü" ve "Tefekkür Denizi İrfân Okulu") yoksa yayında eklenir.
 * Yeni kurulumlarda PageSeeder aynı kayıtları kurar. İdempotent ve geri alınabilirdir.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        $root = DB::table('pages')
            ->where('template', PageTemplate::Tefekkurilik->value)
            ->first();

        if ($root === null) {
            return;
        }

        $now = Carbon::now();
        $decodedBody = is_string($root->body) ? json_decode($root->body, true) : null;

        if ($decodedBody === TefekkurilikPage::legacyBody() && $root->title === TefekkurilikPage::LEGACY_ROOT_TITLE) {
            $defaults = TefekkurilikPage::defaults();
            $searchText = FieldValues::join([
                $defaults['title'],
                $defaults['nav_label'],
                (string) ($root->subtitle ?? ''),
                (string) ($root->meta_title ?? $defaults['meta_title']),
                (string) ($root->meta_description ?? $defaults['meta_description']),
                BlockText::plain($defaults['body']),
            ]);

            DB::table('pages')
                ->where('id', $root->id)
                ->update([
                    'title' => $defaults['title'],
                    'nav_label' => $defaults['nav_label'],
                    'body' => json_encode($defaults['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'search_text' => $searchText,
                    'updated_at' => $now,
                ]);
        }

        foreach (TefekkurilikPage::subPages() as $sub) {
            $exists = DB::table('pages')
                ->where('slug', $sub['slug'])
                ->exists();

            if ($exists) {
                continue;
            }

            $searchText = FieldValues::join([
                $sub['title'],
                $sub['nav_label'],
                $sub['meta_title'],
                $sub['meta_description'],
                BlockText::plain($sub['body']),
            ]);

            DB::table('pages')->insert([
                'template' => PageTemplate::TefekkurilikAlt->value,
                'title' => $sub['title'],
                'nav_label' => $sub['nav_label'],
                'subtitle' => $sub['subtitle'],
                'meta_title' => $sub['meta_title'],
                'meta_description' => $sub['meta_description'],
                'fields' => null,
                'body' => json_encode($sub['body'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'slug' => $sub['slug'],
                'status' => ContentStatus::Published->value,
                'published_at' => $now,
                'sort_order' => $sub['sort_order'],
                'search_text' => $searchText,
                'created_by' => null,
                'updated_by' => null,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('pages')) {
            return;
        }

        DB::table('pages')
            ->where('template', PageTemplate::TefekkurilikAlt->value)
            ->whereIn('slug', [TefekkurilikPage::SYMBOL_SLUG, TefekkurilikPage::SCHOOL_SLUG])
            ->delete();

        $root = DB::table('pages')
            ->where('template', PageTemplate::Tefekkurilik->value)
            ->first();

        if ($root === null) {
            return;
        }

        $decodedBody = is_string($root->body) ? json_decode($root->body, true) : null;

        if ($decodedBody === TefekkurilikPage::body() && $root->title === 'Tefekkürîlik') {
            $legacyBody = TefekkurilikPage::legacyBody();
            $searchText = FieldValues::join([
                TefekkurilikPage::LEGACY_ROOT_TITLE,
                (string) ($root->nav_label ?? 'Tefekkürîlik'),
                (string) ($root->subtitle ?? ''),
                (string) ($root->meta_title ?? ''),
                (string) ($root->meta_description ?? ''),
                BlockText::plain($legacyBody),
            ]);

            DB::table('pages')
                ->where('id', $root->id)
                ->update([
                    'title' => TefekkurilikPage::LEGACY_ROOT_TITLE,
                    'body' => json_encode($legacyBody, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'search_text' => $searchText,
                    'updated_at' => Carbon::now(),
                ]);
        }
    }
};
