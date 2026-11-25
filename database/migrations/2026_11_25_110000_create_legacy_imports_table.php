<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eski site verisinin aktarım kayıtları (TG-DB-12, D4; docs/kararlar.md K-D4-02). Eski verideki her öğenin (tür +
| kalıcı anahtar: slug, şablon, ayar anahtarı, medya anahtarı …) yeni sitedeki karşılığını tutar; aktarımın tekrarı
| kopya üretmez, var olan kaydı bulur. source_hash eski verinin, target_hash aktarımın yazdığı alanların özetidir:
| sonraki çalıştırmada kaydın alanları target_hash'ten farklıysa kayıt panelde düzenlenmiştir ve --force olmadan
| üzerine yazılmaz. Hedef çok biçimlidir (morph takma adı veya model sınıfı); yabancı anahtar yoktur, hedef kalıcı
| silinirse kayıt "eksik" sayılır ve yeniden aktarılır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_imports', static function (Blueprint $table): void {
            $table->id();
            $table->string('type', 40);
            $table->string('legacy_key', 191);
            $table->string('target_type', 191)->nullable();
            $table->unsignedBigInteger('target_id')->nullable();
            $table->char('source_hash', 64);
            $table->char('target_hash', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('imported_at');
            $table->timestamps();

            $table->unique(['type', 'legacy_key']);
            $table->index(['target_type', 'target_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_imports');
    }
};
