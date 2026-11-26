<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eski dinleme sayacı tablosunun kaldırılması (K-DD-04, K-D3-02, TG-DB-02).
| Dinleme sayıları artık `content_stats_daily.listens` kolonundadır (`2026_11_25_100000` ile taşındı).
| `down()` metodu TG-DB-03 gidiş-dönüş denetimi için eski şemayı yeniden kurar.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('listen_counts');
    }

    public function down(): void
    {
        Schema::create('listen_counts', static function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 32);
            $table->unsignedBigInteger('content_id');
            $table->date('day');
            $table->unsignedInteger('count')->default(0);

            $table->unique(['content_type', 'content_id', 'day']);
            $table->index('day');
        });
    }
};
