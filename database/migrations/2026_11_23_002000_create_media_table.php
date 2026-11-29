<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Medya kütüphanesi (TG-APP-19, TG-SEC-11, TG-SEC-12). path rastgele addır (ab/cd/<32 hex>.uzantı);
| özgün dosya adı yalnızca original_name kolonundadır. Dosya yalnızca status = ready iken public/media
| altında yayımlanmıştır. Silme soft delete'tir (TG-DB-10); dosyalar kalıcı silmede kaldırılır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16)->index();
            $table->string('status', 16)->default('pending')->index();
            $table->string('disk', 32)->default('media');
            $table->string('path', 191)->unique();
            $table->string('mime_type', 64);
            $table->string('original_name');
            $table->unsignedBigInteger('size')->default(0);
            $table->char('checksum', 64)->nullable()->index();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->string('title')->nullable();
            $table->string('alt', 500)->nullable();
            $table->string('credit')->nullable();
            $table->string('processing_error', 500)->nullable();
            $table->dateTime('processed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
