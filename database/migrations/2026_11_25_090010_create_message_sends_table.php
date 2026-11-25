<?php

declare(strict_types=1);

use App\Domain\WhatsApp\SendStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Gönderim emirleri (İG §4.7.4 "Tüm Onaylılara veya Seçilenlere Gönder", "İleri Saatli (Zamanlanmış) Otomatik
| Gönderim"; docs/kararlar.md K-D2-04). Hemen gönderim de bir emirdir (geçmiş ve sayılar için). Zamanlanmış emir
| `scheduled_for` anı gelince zamanlayıcı (routes/console.php, dakikada bir) tarafından kuyruğa verilir; alıcılar o an
| belirlenir. `offset_minutes` doluysa an etkinlik başlangıcına bağlıdır ve başlangıç değişince yeniden hesaplanır.
| `registration_ids` yalnızca "Seçilenler" için; kişisel veri tutulmaz.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_sends', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('message_template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->string('template_type', 32);
            $table->string('audience', 16);
            $table->json('registration_ids')->nullable();
            $table->boolean('resend')->default(false);
            $table->unsignedSmallInteger('offset_minutes')->nullable();
            $table->dateTime('scheduled_for')->nullable();
            $table->string('status', 16)->default(SendStatus::Scheduled->value);
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->unsignedInteger('queued_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->json('skipped_reasons')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
            $table->index(['event_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_sends');
    }
};
