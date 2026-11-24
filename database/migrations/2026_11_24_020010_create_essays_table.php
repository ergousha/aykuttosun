<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Denemeler (İG §4.2). Kolonlar makalelerle aynıdır (ortak model tabanı App\Models\Writing). Eski data.js
| denemeler: slug, title, body; tarih yoktur, sıra dizideki sıradır (sort_order).
|
| subtitle: isteğe bağlı alt başlık · excerpt: editörün özeti (boşsa auto_excerpt kullanılır) · auto_excerpt: kayıt anında
| metnin başından üretilen özet (ExcerptGenerator) · body: içerik blokları (JSON, App\Domain\Blocks) · signed_at:
| yayın/imza tarihi (yazının tarihi; published_at'ten ayrıdır, boş olabilir) · reading_time: dakika (200 kelime/dk,
| kayıt anında). Ortak içerik kolonları (slug, durum, yayın tarihi, sıra, arama metni …): ContentColumns.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('essays', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->text('excerpt')->nullable();
            $table->text('auto_excerpt')->nullable();
            $table->json('body')->nullable();
            $table->date('signed_at')->nullable()->index();
            $table->unsignedSmallInteger('reading_time')->default(1);
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('essays');
    }
};
