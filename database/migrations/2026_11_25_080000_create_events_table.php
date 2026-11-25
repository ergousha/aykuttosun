<?php

declare(strict_types=1);

use App\Domain\Events\ApprovalMode;
use App\Support\Database\ContentColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Etkinlikler (İG §4.7.1, Dalga D0; docs/kararlar.md K-D0-01). İçerik tablosudur (ContentColumns: yayın durumu,
| slug, arama, sürüm, çöp kutusu). Anlar UTC. Zoom bağlantısı, toplantı kimliği ve şifresi uygulama anahtarıyla
| şifreli (TG-CFG-09) ve hiçbir herkese açık yanıtta yer almaz (TG-APP-14, App\Support\Events\EventPublicView).
| Etkinlik durumu (Planlandı … Tamamlandı) saklanmaz, hesaplanır; yalnızca iptal (cancelled_at) saklanır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', static function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('summary', 500)->nullable();
            $table->json('description')->nullable();
            $table->foreignId('talk_series_id')->nullable()->constrained('talk_series')->nullOnDelete();
            $table->foreignId('copied_from_id')->nullable()->constrained('events')->nullOnDelete();
            $table->string('medium', 16);
            $table->string('location')->nullable();
            $table->string('public_url', 500)->nullable();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->boolean('registration_required')->default(false);
            $table->dateTime('registration_opens_at')->nullable();
            $table->dateTime('registration_closes_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('approval_mode', 16)->default(ApprovalMode::Manual->value);
            $table->boolean('note_required')->default(false);
            $table->boolean('offers_continuation')->default(false);
            $table->text('zoom_url')->nullable();
            $table->text('zoom_meeting_id')->nullable();
            $table->text('zoom_passcode')->nullable();
            $table->text('joining_note')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_note', 500)->nullable();
            ContentColumns::add($table);

            $table->index(['talk_series_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
