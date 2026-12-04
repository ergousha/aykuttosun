<?php

declare(strict_types=1);

use App\Domain\Zoom\ZoomMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Etkinliklere Zoom API / site içi gömülü oda kolonları ekler (#66, TG-DB-01..03).
 *
 * Mevcut kayıtlar geriye uyumlu olarak `manual_shared` varsayılanını alır.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->string('zoom_mode', 32)->default(ZoomMode::ManualShared->value)->after('zoom_passcode');
            $table->string('zoom_external_id', 64)->nullable()->after('zoom_mode');
            $table->dateTime('zoom_settings_synced_at')->nullable()->after('zoom_external_id');

            $table->index('zoom_external_id', 'events_zoom_external_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('events', static function (Blueprint $table): void {
            $table->dropIndex('events_zoom_external_id_index');
            $table->dropColumn(['zoom_mode', 'zoom_external_id', 'zoom_settings_synced_at']);
        });
    }
};
