<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Görsel varyantları (TG-APP-19): genişlik başına WebP dosyası (srcset). Ana dosyanın yanında,
| aynı rastgele adla saklanır: ab/cd/<ad>-640.webp.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->string('format', 16);
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->string('path', 191)->unique();
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamps();

            $table->unique(['media_id', 'format', 'width']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_variants');
    }
};
