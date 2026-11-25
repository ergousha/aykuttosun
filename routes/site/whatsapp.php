<?php

declare(strict_types=1);

use App\Http\Controllers\WhatsApp\WebhookController;
use App\Http\Controllers\WhatsApp\WebhookVerificationController;
use App\Http\Middleware\VerifyWhatsAppSignature;
use Illuminate\Support\Facades\Route;

/*
| WhatsApp Business webhook'u (TG-APP-18, TG-SEC-16; docs/kararlar.md K-D2-06). Oturumsuz "site" grubundadır:
| oturum, çerez ve CSRF yoktur (K-B1-11: CSRF istisna listesi BOŞ kalır). POST, gövde işlenmeden önce
| X-Hub-Signature-256 ile doğrulanır. Yanıtlar no-store'dur; GET doğrulaması sorgu dizesi taşıdığı için tam sayfa
| önbelleğine girmez, POST zaten girmez. Hız sınırı IP başına dakikada "whatsapp-webhook" (önbellekten önce değil,
| her istekte işler: yanıtlar önbellekten sunulmaz).
*/
Route::middleware(['site', 'throttle:whatsapp-webhook'])->prefix('whatsapp')->group(static function (): void {
    Route::get('webhook', WebhookVerificationController::class)->name('whatsapp.webhook.verify');
    Route::post('webhook', WebhookController::class)->middleware(VerifyWhatsAppSignature::class)->name('whatsapp.webhook');
});
