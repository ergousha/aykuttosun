<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tek kullanımlık Zoom katılım geçiş hakları (#66, Epic #41, TG-DB-01..03).
 *
 * - Her onaylı başvuru için en fazla bir satır (event_registration_id unique).
 * - synthetic_email etkinlik bazında benzersizdir (KVKK: gerçek e-posta Zoom'a gitmez).
 * - zoom_join_url Eloquent encrypted cast ile veritabanında şifreli saklanır (TG-CFG-09).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_join_passes', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('event_registration_id')->unique()->constrained('event_registrations')->cascadeOnDelete();
            $table->foreignId('member_id')->index()->constrained('members')->cascadeOnDelete();
            $table->string('synthetic_email', 120);
            $table->string('zoom_registrant_id', 120)->nullable()->index();
            $table->text('zoom_join_url')->nullable();
            $table->dateTime('claimed_at')->nullable();
            $table->dateTime('joined_at')->nullable();
            $table->dateTime('left_at')->nullable();
            $table->boolean('is_in_meeting')->default(false);
            $table->unsignedSmallInteger('reset_count')->default(0);
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'synthetic_email'], 'event_join_passes_event_synthetic_unique');
            $table->index(['event_id', 'member_id'], 'event_join_passes_event_member_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_join_passes');
    }
};
