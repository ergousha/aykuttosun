<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Basında Yayımlananlar (dergi ve gazetelerde yayımlanan çalışmalar; #127).
|
| title: çalışmanın başlığı · medium: yayın türü ('dergi' | 'gazete', PressMedium) · publication_name: dergi
| veya gazetenin adı · published_on: yayın tarihi (yazının dergi/gazetede yayımlandığı tarih; published_at'ten
| ayrıdır) · issue_info: sayı / sayfa no. (isteğe bağlı) · work_type: çalışmanın türü ('makale' | 'deneme' |
| 'siir' | 'roportaj' | 'diger', PressWorkType) · external_url: orijinal yayın bağlantısı (isteğe bağlı) ·
| excerpt / auto_excerpt: kısa özet · body: isteğe bağlı zengin metin blokları (JSON, App\Domain\Blocks).
| Yayın görseli (MediaRole::Cover) ve PDF dosyası (MediaRole::Pdf) mediables üzerinden bağlanır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('press_publications', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('medium', 20)->index();
            $table->string('publication_name');
            $table->date('published_on')->index();
            $table->string('issue_info', 120)->nullable();
            $table->string('work_type', 20)->index();
            $table->string('external_url', 500)->nullable();
            $table->text('excerpt')->nullable();
            $table->text('auto_excerpt')->nullable();
            $table->json('body')->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('press_publications');
    }
};
