<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Açık rıza (onay kutusu) metninin sürümleri (TG-SEC-14, docs/kararlar.md K-D0-04). Yalnızca eklenir: metin
| değişince yeni sürüm satırı açılır; başvurular onay verdikleri sürümü (event_registrations.consent_version) ve
| zamanı saklar. Aydınlatma metni sabit bir sayfadır (C7 pages, TG-SEC-15); sürüm, o anki sayfa sürüm numarasını
| da kaydeder (privacy_page_revision), böylece kişinin gördüğü metin sürüm geçmişinden bulunur.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_texts', static function (Blueprint $table): void {
            $table->id();
            $table->string('version', 32)->unique();
            $table->text('checkbox_text');
            $table->foreignId('privacy_page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->unsignedInteger('privacy_page_revision')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consent_texts');
    }
};
