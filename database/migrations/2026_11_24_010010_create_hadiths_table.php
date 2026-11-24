<?php

declare(strict_types=1);

use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Hadisler (C1, İG §4.1): isteğe bağlı giriş/râvi cümlesi, hadis metni (satır sonları korunur) ve kaynak bilgisi.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hadiths', function (Blueprint $table): void {
            $table->id();
            $table->text('intro')->nullable();
            $table->text('text');
            $table->string('source', 500)->default('');
            ContentColumns::add($table);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hadiths');
    }
};
