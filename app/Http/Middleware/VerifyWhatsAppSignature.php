<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\WhatsApp\WebhookSignature;
use App\Support\WhatsApp\WhatsAppConfig;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * WhatsApp webhook'unun imza denetimi (TG-SEC-16, TG-SEC-07'nin tek istisnası; K-B1-11). CSRF istisna listesi
 * kullanılmaz: rota oturumsuz "site" grubundadır ve bu ara katman, gövde HİÇBİR biçimde işlenmeden önce
 * X-Hub-Signature-256'yı ham gövde üzerinden uygulama sırrıyla doğrular (hash_equals). Uygulama sırrı tanımlı değilse
 * her istek reddedilir. Aşırı büyük gövde imza hesaplanmadan reddedilir.
 */
final readonly class VerifyWhatsAppSignature
{
    /** Meta bildirim gövdeleri birkaç KB'dir; 1 MB üstü reddedilir. */
    public const int MAX_BODY_BYTES = 1_048_576;

    public function __construct(private WhatsAppConfig $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $length = $request->headers->get('Content-Length');

        if (is_numeric($length) && (int) $length > self::MAX_BODY_BYTES) {
            return $this->reject(413, 'Gövde çok büyük.');
        }

        $body = $request->getContent();

        if (strlen($body) > self::MAX_BODY_BYTES) {
            return $this->reject(413, 'Gövde çok büyük.');
        }

        $secret = $this->config->appSecret();

        if ($secret === '') {
            Log::warning('WhatsApp webhook reddedildi: uygulama sırrı tanımlı değil.');

            return $this->reject(403, 'İmza doğrulanamadı.');
        }

        if (! WebhookSignature::verify($body, $request->headers->get(WebhookSignature::HEADER), $secret)) {
            Log::warning('WhatsApp webhook reddedildi: imza geçersiz veya eksik.');

            return $this->reject(403, 'İmza doğrulanamadı.');
        }

        /** @var Response */
        return $next($request);
    }

    private function reject(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status, ['Cache-Control' => 'no-store, private']);
    }
}
