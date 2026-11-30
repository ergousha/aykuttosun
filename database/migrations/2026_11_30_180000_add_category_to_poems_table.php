<?php

declare(strict_types=1);

use App\Domain\Poetry\PoemCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Şiirler modülünü "Şiirler" ile "Nutuklar ve Hikmetler Divânı" (Nutuklar / Hikmetler) bölümlerine ayırır.
| Mevcut tüm şiirler varsayılan 'siir' kategorisinde korunur.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poems') || Schema::hasColumn('poems', 'category')) {
            return;
        }

        Schema::table('poems', function (Blueprint $table): void {
            $table->string('category', 32)->default(PoemCategory::Siir->value)->after('id')->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('poems') || ! Schema::hasColumn('poems', 'category')) {
            return;
        }

        Schema::table('poems', function (Blueprint $table): void {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};
