<?php

declare(strict_types=1);

namespace App\Support\Database;

use App\Domain\Publishing\ContentStatus;
use Illuminate\Database\Schema\Blueprint;

/**
 * İçerik tablolarının ortak kolonları (TG-DB-04, docs/uygulama-plani.md §3). Modül migration'ları
 * Schema::create içinde çağırır:
 *
 *   Schema::create('articles', function (Blueprint $table): void {
 *       $table->id();
 *       $table->string('title');
 *       $table->json('body')->nullable();
 *       ContentColumns::add($table);
 *   });
 *
 * Eklenenler: slug (unique), status, published_at (UTC), sort_order, search_text (+FULLTEXT),
 * created_by, updated_by, created_at, updated_at, deleted_at ve (status, published_at) indeksi.
 * Modelde: HasPublication, HasTurkishSlug, HasSearchText, HasRevisions, Auditable, TracksAuthors, SoftDeletes.
 */
final class ContentColumns
{
    public static function add(Blueprint $table, bool $searchable = true): void
    {
        $table->string('slug', 191)->unique();
        $table->string('status', 16)->default(ContentStatus::Draft->value);
        $table->dateTime('published_at')->nullable();
        $table->unsignedInteger('sort_order')->default(0)->index();

        if ($searchable) {
            $table->mediumText('search_text')->nullable();
            $table->fullText('search_text');
        }

        $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamps();
        $table->softDeletes();

        $table->index(['status', 'published_at']);
    }
}
