<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Külliyat serileri (İG §4.5, Dalga C5): "İrfan Risaleleri", "İlmî ve Tasavvufî Eserler" … Görünür eseri olmayan
| seri /kitaplar sayfasında "Yakında" etiketiyle gösterilir. sort_order serilerin sayfadaki sırasıdır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_series', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_series');
    }
};
