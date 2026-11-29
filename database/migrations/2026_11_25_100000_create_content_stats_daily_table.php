<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Sade istatistik (TG-APP-25, İG §8, plan §4.7; TG §5 tablo adı content_stats_daily): içerik türü (ContentType
| takma adı) + kimlik + gün (İstanbul) başına okunma (views) ve sesli dinleme (listens) toplamı. IP, çerez,
| kullanıcı aracısı saklanmaz. Artırma tek bir INSERT … ON DUPLICATE KEY UPDATE ile atomiktir
| (App\Support\Statistics\ContentStatsRecorder).
|
| Dinleme sayacı (K-C0-03) bu tabloya taşınır: listen_counts satırları "listens" kolonuna kopyalanır. listen_counts
| tablosu TG-DB-02 gereği bu sürümde silinmez (git pull ile migrate arasında eski kod ona yazabilir); bir sonraki
| sürümde kaldırılır (docs/kararlar.md K-D3-02).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_stats_daily', static function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 32);
            $table->unsignedBigInteger('content_id');
            $table->date('day');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('listens')->default(0);

            $table->unique(['content_type', 'content_id', 'day']);
            $table->index('day');
        });

        if (Schema::hasTable('listen_counts')) {
            DB::statement(
                'INSERT INTO content_stats_daily (content_type, content_id, day, views, listens) '
                .'SELECT content_type, content_id, day, 0, count FROM listen_counts '
                .'ON DUPLICATE KEY UPDATE listens = listens + VALUES(listens)',
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_stats_daily');
    }
};
