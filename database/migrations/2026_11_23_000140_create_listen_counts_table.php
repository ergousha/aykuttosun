<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sesli dinleme sayacı (TG-APP-25, plan §4.7, K-C0-03): içerik türü (ContentType takma adı) + kimlik + gün
| (İstanbul) başına toplam. IP, çerez veya kullanıcı bilgisi saklanmaz. Artırma tek bir
| INSERT … ON DUPLICATE KEY UPDATE ile atomiktir (App\Support\Content\ListenCounter).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listen_counts', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 32);
            $table->unsignedBigInteger('content_id');
            $table->date('day');
            $table->unsignedInteger('count')->default(0);

            $table->unique(['content_type', 'content_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listen_counts');
    }
};
