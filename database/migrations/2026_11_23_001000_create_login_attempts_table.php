<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Hatalı giriş koruması (TG-SEC-02, docs/uygulama-plani.md §4.8): hesap ve IP başına sayaç ve bekleme süresi.
| "key" düz e-posta veya IP değil, APP_KEY ile HMAC-SHA256 özetidir (kişisel veri saklanmaz).
| App\Support\Auth\LoginThrottle yazar ve okur.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_attempts', function (Blueprint $table): void {
            $table->id();
            $table->string('scope', 16);
            $table->char('key', 64);
            $table->unsignedInteger('failures')->default(0);
            $table->dateTime('locked_until')->nullable();
            $table->dateTime('last_failed_at')->nullable()->index();
            $table->timestamps();

            $table->unique(['scope', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_attempts');
    }
};
