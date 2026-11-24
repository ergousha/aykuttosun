<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Günlük hikmet takvimi (C1, İG §4.1, TG-APP-06): İstanbul günü başına bir satır; o gün gösterilecek âyet ve
| hadis. Söz sütunu (saying_id) sayings tablosuna yabancı anahtar olduğu için Sözler bloğunda
| (2026_11_24_040010) eklenir: bu migration sayings tablosundan önce çalışır.
| Kayıt kalıcı silinirse (yalnızca Admin) atama boşalır (nullOnDelete); çöp kutusundaki kayıt ziyaretçiye
| görünmediği için çözümleyici o atamayı yok sayar.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_wisdom_entries', function (Blueprint $table): void {
            $table->id();
            $table->date('date')->unique();
            $table->foreignId('verse_id')->nullable()->constrained('verses')->nullOnDelete();
            $table->foreignId('hadith_id')->nullable()->constrained('hadiths')->nullOnDelete();
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['verse_id', 'date']);
            $table->index(['hadith_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_wisdom_entries');
    }
};
