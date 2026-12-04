<?php

declare(strict_types=1);

use App\Domain\Events\EmailDeliveryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hibrit etkinlik e-posta gönderim günlüğü (#65, Epic #41).
 *
 * Kişisel veri politikası (TG-SEC-13, TG-SEC-15):
 * - error_summary alanı e-posta adresi, telefon veya gizli belirteç içermez (EmailErrorSummary).
 * - Üye veya katılımcı anonimleştirildiğinde member_id, event_registration_id ve error_summary temizlenir;
 *   event_id, type, status ve sent_at sayısal özet için kalır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_deliveries', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_registration_id')->nullable()->constrained('event_registrations')->nullOnDelete();
            $table->foreignId('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('type', 32);
            $table->string('status', 16)->default(EmailDeliveryStatus::Queued->value);
            $table->string('subject', 200)->nullable();
            $table->text('body')->nullable();
            $table->string('error_summary', 500)->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'type', 'status'], 'email_deliveries_event_type_status_index');
            $table->index(['event_registration_id', 'type'], 'email_deliveries_registration_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_deliveries');
    }
};
