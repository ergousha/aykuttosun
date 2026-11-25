<?php

declare(strict_types=1);

namespace App\Http\Controllers\WhatsApp;

use App\Http\Controllers\Controller;
use App\Support\WhatsApp\WhatsAppConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /whatsapp/webhook (Meta webhook kaydı): hub.mode=subscribe ve hub.verify_token ayardaki doğrulama anahtarıyla
 * (sabit zamanlı karşılaştırma) eşleşirse hub.challenge düz metin olarak döner; aksi hâlde 403. PHP sorgu
 * dizesindeki noktaları alt çizgiye çevirdiği için hub.mode → hub_mode okunur. Yanıt önbelleğe alınmaz (sorgu dizesi
 * ve no-store).
 */
final class WebhookVerificationController extends Controller
{
    public function __invoke(Request $request, WhatsAppConfig $config): Response
    {
        $mode = $request->input('hub_mode');
        $token = $request->input('hub_verify_token');
        $challenge = $request->input('hub_challenge');
        $expected = $config->webhookVerifyToken();

        $valid = $mode === 'subscribe'
            && $expected !== ''
            && is_string($token)
            && hash_equals($expected, $token)
            && is_string($challenge)
            && preg_match('/^[A-Za-z0-9_.-]{1,255}$/', $challenge) === 1;

        $headers = ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store, private'];

        return $valid && is_string($challenge) ? new Response($challenge, 200, $headers) : new Response('', 403, $headers);
    }
}
