<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Makaleler (İG §4.2). Eski data.js makaleler: slug, title, tarih → signed_at, body → body
| (LegacyTextConverter::fromBody), pdf → mediables (rol pdf). Ayrı tablo: /makale/{slug} ve /deneme/{slug} ayrı adres
| uzaylarıdır, aynı slug iki türde de bulunabilir.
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
        Schema::create('articles', function (Blueprint $table): void {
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
        Schema::dropIfExists('articles');
    }
};
