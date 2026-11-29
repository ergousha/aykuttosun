<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| İşlenen WhatsApp webhook durum bildirimleri (TG-APP-18; docs/kararlar.md K-D2-06). `event_key` = sha256(wamid,
| durum, hata kodu) benzersizdir: Meta'nın yeniden gönderdiği aynı bildirim ikinci kez işlenmez (idempotent).
| Eşleşmeyen bildirim (`outcome` = unmatched) saklanır ve wamid sonradan kaydedilince uygulanır. Ham gövde ve alıcı
| numarası SAKLANMAZ (TG-SEC-13). 90 günden eski satırlar zamanlayıcıyla silinir.
*/
return new class extends Migration
{
    public function up(): void
    {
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

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
