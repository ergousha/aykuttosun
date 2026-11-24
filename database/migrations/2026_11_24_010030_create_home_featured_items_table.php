<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Ana sayfa vitrini "Okuma Köşesi" öne çıkarmaları (C1, İG §4.1): başka modüllerin içeriğine çok biçimli başvuru.
| content_type = App\Domain\Content\ContentType değeri (morph takma adı: makale, deneme, siir, eser …),
| content_id = o türün kaydı. Yabancı anahtar yoktur (tablo türe göre değişir); silinen/görünmeyen kayıt
| ziyaretçi tarafında sessizce atlanır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_featured_items', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 32);
            $table->unsignedBigInteger('content_id');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['content_type', 'content_id']);
            $table->index('sort_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_featured_items');
    }
};
