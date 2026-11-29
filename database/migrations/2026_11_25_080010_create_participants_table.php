<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Katılımcılar: etkinlikler arası kimlik, telefon numarasıyla (E.164) bir kişi (docs/kararlar.md K-D0-03).
| Müdavim tanıma (İG §4.7.3), Admin'in kişinin tüm verisini dışa aktarması/silmesi ve son etkinlikten 12 ay sonra
| anonimleştirme (TG-SEC-15) bu satır üzerinden yapılır. Anonimleştirmede ad, telefon ve e-posta silinir (null),
| satır ve başvuru sayıları (sayısal özet) kalır; aynı numara sonra yeniden başvurursa yeni bir katılımcı açılır.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participants', static function (Blueprint $table): void {
            $table->id();
            $table->string('phone_e164', 16)->nullable()->unique();
            $table->string('full_name', 120)->nullable();
            $table->string('email', 191)->nullable();
            $table->dateTime('anonymized_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('participants');
    }
};
