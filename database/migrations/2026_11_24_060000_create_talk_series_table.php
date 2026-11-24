<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sohbet serileri (İG 4.6, C6). Platform bağlantıları ayrı tablo yerine bu tablonun kolonlarıdır (K-C6-01): her
| seride her platformdan en çok bir bağlantı vardır, sürüm geçmişi (TG-APP-04) bağlantıları da kapsar ve
| Podcastler sayfası tek bir sorgudur (TG-APP-13).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('talk_series', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('summary', 500)->nullable();
            $table->json('description')->nullable();
            $table->string('youtube_playlist_id', 64)->nullable();
            $table->string('youtube_channel_url', 500)->nullable();
            $table->string('spotify_url', 500)->nullable();
            $table->string('apple_podcasts_url', 500)->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('talk_series');
    }
};
