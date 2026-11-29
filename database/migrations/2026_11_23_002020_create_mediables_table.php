<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| İçerik ↔ medya çok biçimli ilişkisi (docs/uygulama-plani.md §3). role: cover, audio, pdf, portrait, image.
| Kullanımdaki medya silinemez (Media modeli denetler); medya kalıcı silinirse satırlar da silinir.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mediables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('mediable_type', 191);
            $table->unsignedBigInteger('mediable_id');
            $table->string('role', 16);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['mediable_type', 'mediable_id', 'role', 'media_id'], 'mediables_owner_role_media_unique');
            $table->index(['mediable_type', 'mediable_id', 'role', 'sort_order'], 'mediables_owner_role_order_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mediables');
    }
};
