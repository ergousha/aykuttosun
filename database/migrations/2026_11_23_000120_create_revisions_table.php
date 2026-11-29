<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sürüm geçmişi (TG-APP-04). Yalnızca eklenir (TG-DB-09): updated_at yoktur, kullanıcı silinse de satır
| değişmesin diye user_id yabancı anahtar değildir.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $table): void {
            $table->id();
            $table->string('revisionable_type', 191);
            $table->unsignedBigInteger('revisionable_id');
            $table->unsignedInteger('version');
            $table->string('event', 16);
            $table->json('snapshot');
            $table->unsignedBigInteger('restored_from_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->timestamp('created_at')->nullable();

            $table->unique(['revisionable_type', 'revisionable_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
