<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Günlük hikmet takvimine (C1, 2026_11_24_010020) "günün sözü" sütunu. sayings tablosuna yabancı anahtar
| olduğu için Sözler bloğundadır (010xxx migration'ları 040xxx'ten önce çalışır).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daily_wisdom_entries', function (Blueprint $table): void {
            $table->foreignId('saying_id')->nullable()->after('hadith_id')->constrained('sayings')->nullOnDelete();
            $table->index(['saying_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('daily_wisdom_entries', function (Blueprint $table): void {
            $table->dropForeign(['saying_id']);
            $table->dropIndex(['saying_id', 'date']);
            $table->dropColumn('saying_id');
        });
    }
};
