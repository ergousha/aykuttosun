<?php

declare(strict_types=1);

use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Katılım talepleri / başvurular (İG §4.7.2–4.7.3, docs/kararlar.md K-D0-02).
|
| - (event_id, phone_e164) benzersizdir: aynı numarayla aynı etkinliğe ikinci başvuru veritabanında reddedilir
|   (TG-DB-07). Telefon E.164 saklanır. Anonimleştirilen satırda telefon null olur (MariaDB benzersiz indekste
|   birden çok null'a izin verir).
| - Rıza: onay metninin sürümü (consent_texts.version) ve zamanı (TG-SEC-14).
| - Kaynak bilgisi IP, çerez veya tarayıcı bilgisi İÇERMEZ.
| - Silme yumuşak değildir: kişisel verinin silinmesi gerçek silmedir (Admin, TG-SEC-15); editör "İptal Edildi"
|   durumunu kullanır. Etkinlik kalıcı silinirse başvuruları da silinir.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_registrations', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('participants')->nullOnDelete();
            $table->string('full_name', 120)->nullable();
            $table->string('phone_e164', 16)->nullable();
            $table->string('email', 191)->nullable();
            $table->string('city', 120)->nullable();
            $table->text('note')->nullable();
            $table->boolean('wants_continuation')->default(false);
            $table->string('status', 16)->default(RegistrationStatus::Pending->value);
            $table->string('source', 16)->default(RegistrationSource::Form->value);
            $table->foreignId('transferred_from_id')->nullable()->constrained('event_registrations')->nullOnDelete();
            $table->string('consent_version', 32)->nullable();
            $table->string('consent_method', 16)->nullable();
            $table->dateTime('consented_at')->nullable();
            $table->dateTime('consent_withdrawn_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('anonymized_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'phone_e164']);
            $table->index(['event_id', 'status']);
            $table->foreign('consent_version')->references('version')->on('consent_texts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
    }
};
