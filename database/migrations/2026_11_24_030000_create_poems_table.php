<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Şiirler (İG §4.3, TG-APP-10). body düz metindir: satır sonu mısra, boş satır kıta ayırıcı
| (App\Domain\Poetry\PoemParser ile normalleştirilmiş hâli saklanır). signature: yazar imzası (çok satırlı
| olabilir; ziyaretçi sayfasında son kıta olarak çizilir). written_at: yazılış tarihi (isteğe bağlı).
| Ses ve PDF mediables üzerinden (HasMedia). Ortak kolonlar: ContentColumns (TG-DB-04).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poems', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('body');
            $table->string('signature', 255)->nullable();
            $table->date('written_at')->nullable();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poems');
    }
};
