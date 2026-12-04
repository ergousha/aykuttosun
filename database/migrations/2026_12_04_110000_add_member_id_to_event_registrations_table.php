<?php

declare(strict_types=1);

use App\Domain\Events\RegistrationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Etkinlik başvurularını üyelere (members.id) bağlar, eski waitlisted satırlarını pending durumuna çeker
 * ve kaldırılan events.default_capacity ayarını temizler (#65).
 * phone_e164 sütunu baştan beri nullable'dır; (event_id, member_id) benzersiz indeksi eski member_id = NULL
 * satırlarıyla MariaDB'de geriye uyumludur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', static function (Blueprint $table): void {
            $table->foreignId('member_id')
                ->nullable()
                ->after('participant_id')
                ->constrained('members')
                ->nullOnDelete();

            $table->unique(['event_id', 'member_id'], 'event_registrations_event_member_unique');
        });

        DB::table('event_registrations')
            ->where('status', 'waitlisted')
            ->update(['status' => RegistrationStatus::Pending->value]);

        if (Schema::hasTable('settings')) {
            DB::table('settings')->where('key', 'events.default_capacity')->delete();
        }
    }

    public function down(): void
    {
        Schema::table('event_registrations', static function (Blueprint $table): void {
            $table->dropUnique('event_registrations_event_member_unique');
            $table->dropConstrainedForeignId('member_id');
        });
    }
};
