<?php

declare(strict_types=1);

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Support\WhatsApp\WebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /whatsapp/webhook (TG-APP-18): Meta'nın mesaj durum bildirimleri. İmza App\Http\Middleware\
 * VerifyWhatsAppSignature'da doğrulanmıştır; burada yalnızca o doğrulanmış HAM gövde çözülür (Laravel'in giriş
 * temizleyicilerinin değiştirdiği JSON çantası kullanılmaz). Bilinmeyen içerik de 200 alır: Meta yeniden göndermesin.
 */
final class WebhookController extends Controller
{
    public function __invoke(Request $request, WebhookProcessor $processor): JsonResponse
    {
        $payload = json_decode($request->getContent(), true, 64);

        if (! is_array($payload)) {
            return new JsonResponse(['message' => 'Geçersiz JSON.'], 400, ['Cache-Control' => 'no-store, private']);
        }

        $processor->process($payload);

        return new JsonResponse(['status' => 'ok'], 200, ['Cache-Control' => 'no-store, private']);
    }
}
