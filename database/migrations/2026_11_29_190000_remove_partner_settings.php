<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kaldırılan kardeş site tanıtım kutusuna ait eski ayar anahtarlarını (home.partner, brand.partner_logo)
 * var olan veritabanlarından temizler.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')
            ->whereIn('key', ['home.partner', 'brand.partner_logo'])
            ->delete();
    }

    public function down(): void
    {
        // Veri temizliği geri alınmaz; eski sürümler anahtar yoksa varsayılan değerleri kullanır.
    }
};
