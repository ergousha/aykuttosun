<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Zamanlanmış işlerin son çalışması (TG-APP-05 özet ekranı; plan §4.11): iş adı (Schedule::call(...)->name()) başına
| son başlama/bitiş/hata anı ve süre. Yalnızca son durum tutulur (satır güncellenir); geçmiş denetim kaydında değil.
| App\Support\Operations\ScheduledTaskRuns yazar (Laravel'in ScheduledTask* olayları).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_task_runs', static function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->dateTime('last_started_at')->nullable();
            $table->dateTime('last_finished_at')->nullable();
            $table->dateTime('last_succeeded_at')->nullable();
            $table->dateTime('last_failed_at')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('last_runtime_ms')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_task_runs');
    }
};
