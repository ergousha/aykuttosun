<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eserler / risaleler (İG §4.5, Dalga C5). series_number serideki sıra numarasıdır ("İrfan Risaleleri – 1"), seri
| içinde benzersizdir (çöp kutusundakiler dahil: geri yüklenince numara çakışmasın). sort_order seri içindeki
| gösterim sırasıdır (panelde sürükle-bırak). Gövde içerik blokları (JSON); kapak, PDF ve ses mediables'tadır.
| Seri, eseri olan bir seri kalıcı silinemesin diye restrictOnDelete.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('series_id')->constrained('book_series')->restrictOnDelete();
            $table->unsignedSmallInteger('series_number');
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->json('body')->nullable();
            ContentColumns::add($table);

            $table->unique(['series_id', 'series_number']);
            $table->index(['series_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('books');
    }
};
