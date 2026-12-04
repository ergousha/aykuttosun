<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Site üyeleri (Epic #41, #64): panel kullanıcılarından (users) tamamen yalıtılmış ayrı tablo ve "member" guard'ı.
| E-posta odaklı, e-posta doğrulamalı üyelik; isteğe bağlı TOTP MFA (şifreli gizli anahtar ve kurtarma kodları),
| KVKK açık rıza sürümü ve anonimleştirme (ad, e-posta, şehir, telefon null olur; MariaDB unique indeks birden çok
| null'a izin verir).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', static function (Blueprint $table): void {
            $table->id();
            $table->string('full_name', 160)->nullable();
            $table->string('email', 190)->nullable()->unique();
            $table->dateTime('email_verified_at')->nullable()->index();
            $table->string('password');
            $table->rememberToken();
            $table->string('city', 120)->nullable();
            $table->string('phone_e164', 24)->nullable();
            $table->text('mfa_secret')->nullable();
            $table->text('mfa_recovery_codes')->nullable();
            $table->dateTime('mfa_confirmed_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->dateTime('blocked_at')->nullable();
            $table->string('block_reason', 255)->nullable();
            $table->string('consent_version', 32)->nullable();
            $table->dateTime('consented_at')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->dateTime('anonymized_at')->nullable()->index();
            $table->timestamps();

            $table->foreign('consent_version')->references('version')->on('consent_texts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
