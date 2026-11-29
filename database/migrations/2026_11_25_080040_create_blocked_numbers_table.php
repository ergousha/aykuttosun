<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Engellenenler (İG §4.7.3; TG §5 tablo adı blocked_numbers). Bu numaralardan gelen yeni katılım talepleri
| otomatik reddedilir ve bu numaralara mesaj gönderilmez (App\Support\Events\MessagingGate). Telefon E.164.
| Engelleme bir karardır, kişinin katılım verisi değildir: anonimleştirmeden etkilenmez; kaldırmak Editör/Admin'in
| elindedir.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blocked_numbers', static function (Blueprint $table): void {
            $table->id();
            $table->string('phone_e164', 16)->unique();
            $table->string('reason', 500)->nullable();
            $table->foreignId('blocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_numbers');
    }
};
