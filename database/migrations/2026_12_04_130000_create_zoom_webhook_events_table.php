<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * İşlenen Zoom webhook olayları (#67, Epic #41, TG-DB-01..03, TG-SEC-13).
 *
 * - `event_key` benzersiz SHA-256 anahtarı ile yeniden gönderilen olaylar idempotent işlenir.
 * - Kişisel veri (e-posta, ad, telefon, ham gövde, IP) KESİNLİKLE saklanmaz.
 * - 90 günü geçen satırlar günlük zamanlayıcı (`zoom-prune-webhooks`) ile temizlenir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zoom_webhook_events', static function (Blueprint $table): void {
            $table->id();
            $table->char('event_key', 64)->unique();
            $table->string('event_type', 80);
            $table->string('zoom_meeting_id', 64)->nullable()->index();
            $table->foreignId('event_join_pass_id')->nullable()->constrained('event_join_passes')->nullOnDelete();
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zoom_webhook_events');
    }
};
