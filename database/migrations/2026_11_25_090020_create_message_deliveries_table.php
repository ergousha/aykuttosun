<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kişi başına mesaj (iletim) kayıtları (TG-APP-17/18, İG §4.7.5; docs/kararlar.md K-D2-04/05/06).
|
| - UNIQUE (event_registration_id, template_type, attempt_group): aynı mesaj aynı kişiye iki kez kuyruğa giremez
|   (TG-DB-08). Bilinçli "Yeniden Gönder" bir sonraki deneme grubunu açar.
| - Durumlar: bekliyor, sırada, gönderildi, iletildi, okundu, hata (App\Domain\WhatsApp\DeliveryStatus); her geçişin
|   zaman damgası ve hata kodu/açıklaması ayrı kolonlardadır. `wamid` Meta'nın mesaj kimliğidir (webhook eşleştirme).
| - Kişisel veri: yalnızca maskeli numara (`recipient_masked`, ör. +90********01) — hangi numaraya gidildiğini panelde
|   göstermek için; mesaj metni ve şablon değerleri (Zoom bağlantısı dahil) SAKLANMAZ. Anonimleştirmede maskeli numara
|   ve hata ayrıntısı silinir (ParticipantAnonymized, TG-SEC-15).
| - `claimed_at`: Meta'ya istek gönderilmeden hemen önce yazılır; yarıda kalan deneme (süreç çöktü) yeniden
|   gönderilmez, "sonuç bilinmiyor" olarak işaretlenir (en çok bir kez).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_deliveries', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_registration_id')->constrained('event_registrations')->cascadeOnDelete();
            $table->foreignId('message_send_id')->nullable()->constrained('message_sends')->nullOnDelete();
            $table->foreignId('message_template_id')->nullable()->constrained('message_templates')->nullOnDelete();
            $table->string('template_type', 32);
            $table->unsignedSmallInteger('attempt_group')->default(1);
            $table->string('status', 16)->default(DeliveryStatus::Pending->value);
            $table->string('wamid', 191)->nullable()->unique();
            $table->string('recipient_masked', 32)->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('next_attempt_at')->nullable();
            $table->dateTime('queued_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->integer('error_code')->nullable();
            $table->string('error_title', 191)->nullable();
            $table->string('error_detail', 500)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_registration_id', 'template_type', 'attempt_group'], 'message_deliveries_dedupe_unique');
            $table->index(['event_id', 'template_type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_deliveries');
    }
};
