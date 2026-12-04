<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kaldırılan WhatsApp Business Cloud API altyapısının (Dalga D2; #63 / K-ED-16) kullanılmayan tablolarını ve
| settings tablosundaki whatsapp.* kayıtlarını ileri yönlü migration ile temizler (TG-DB-01..03).
| `down()` metodu TG-DB-03 gidiş-dönüş denetimi için eski şemayı yeniden kurar.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('message_deliveries');
        Schema::dropIfExists('message_sends');
        Schema::dropIfExists('message_templates');

        if (Schema::hasTable('settings')) {
            DB::table('settings')
                ->where('key', 'like', 'whatsapp.%')
                ->delete();
        }

        if (Schema::hasTable('scheduled_task_runs')) {
            DB::table('scheduled_task_runs')
                ->whereIn('name', ['whatsapp-scheduled-sends', 'whatsapp-prune-webhooks'])
                ->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('message_templates')) {
            Schema::create('message_templates', static function (Blueprint $table): void {
                $table->id();
                $table->string('label', 120);
                $table->string('name', 191);
                $table->string('language', 15)->default('tr');
                $table->string('category', 20)->default('UTILITY');
                $table->string('type', 32);
                $table->json('variables');
                $table->text('body')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['name', 'language']);
                $table->index(['type', 'is_active']);
            });
        }

        if (! Schema::hasTable('message_sends')) {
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
                $table->string('status', 16)->default('scheduled');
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

        if (! Schema::hasTable('message_deliveries')) {
            Schema::create('message_deliveries', static function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained('events')->cascadeOnDelete();
                $table->foreignId('event_registration_id')->constrained('event_registrations')->cascadeOnDelete();
                $table->foreignId('message_send_id')->nullable()->constrained('message_sends')->nullOnDelete();
                $table->foreignId('message_template_id')->nullable()->constrained('message_templates')->nullOnDelete();
                $table->string('template_type', 32);
                $table->unsignedSmallInteger('attempt_group')->default(1);
                $table->string('status', 16)->default('pending');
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

        if (! Schema::hasTable('webhook_events')) {
            Schema::create('webhook_events', static function (Blueprint $table): void {
                $table->id();
                $table->char('event_key', 64)->unique();
                $table->string('wamid', 191)->index();
                $table->string('status', 20);
                $table->integer('error_code')->nullable();
                $table->dateTime('occurred_at')->nullable();
                $table->foreignId('message_delivery_id')->nullable()->constrained('message_deliveries')->nullOnDelete();
                $table->string('outcome', 16);
                $table->timestamps();

                $table->index('created_at');
            });
        }
    }
};
