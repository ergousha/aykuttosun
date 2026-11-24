<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sözler (C4, İG §4.4). fingerprint: normalleştirilmiş metnin (App\Domain\Sayings\SayingText) SHA-256'sı —
| mükerrer söz denetiminde tam eşleşme için indeksli (TG-APP-11). Benzersiz DEĞİLDİR: editör uyarıyı görüp
| bilinçli olarak aynı sözü kaydedebilir (docs/kararlar.md K-C4-03). Ses dosyası mediables'ta (rol: audio).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sayings', function (Blueprint $table): void {
            $table->id();
            $table->text('text');
            $table->char('fingerprint', 64)->index();
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sayings');
    }
};
