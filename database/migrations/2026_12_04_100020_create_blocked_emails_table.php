<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Engellenen e-posta adresleri (#64): bu listedeki e-posta ile yeni üyelik kaydı veya giriş yapılamaz.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_emails', static function (Blueprint $table): void {
            $table->id();
            $table->string('email', 190)->unique();
            $table->string('reason', 255)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_emails');
    }
};
