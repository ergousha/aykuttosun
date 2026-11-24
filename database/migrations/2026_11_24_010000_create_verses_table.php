<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Âyetler (C1, İG §4.1, TG-APP-06). Meal metni ve kaynak bilgisi ayrı alanlar: sûre adı (yazıldığı gibi, ör.
| "Bakara Sûresi"), isteğe bağlı sûre numarası ve âyet numarası (aralık olabilir: "190-191"). Görünen kaynak
| "Sûre adı, [sûre no/]âyet" (App\Domain\DailyWisdom\VerseReference). legacy_source eski sitenin ham dizgisidir
| (veri aktarımı, kayıpsızlık denetimi). arabic_text isteğe bağlı Arapça metin.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verses', function (Blueprint $table): void {
            $table->id();
            $table->text('text');
            $table->text('arabic_text')->nullable();
            $table->string('surah_name', 120);
            $table->unsignedTinyInteger('surah_number')->nullable();
            $table->string('ayah', 32)->default('');
            $table->string('legacy_source', 255)->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verses');
    }
};
