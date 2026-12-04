<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Zoom\ZoomWebhookVerifier;
use App\Support\Zoom\ZoomConfig;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zoom webhook imza doğrulama ara katmanı (#67, TG-SEC-07, TG-SEC-16, K-B1-11).
 *
 * Rota oturumsuz "site" grubundadır (CSRF istisna listesi BOŞ kalır). Bu ara katman gövde
 * işlenmeden önce boyut sınırını, webhook gizli anahtarını ve `x-zm-signature` HMAC-SHA256
 * imzasını `v0:{x-zm-request-timestamp}:{raw_body}` üzerinden sabit zamanlı doğrular.
 */
final readonly class VerifyZoomSignature
{
    /** Zoom webhook bildirim gövdeleri birkaç KB'dir; 1 MB üstü reddedilir. */
    public const int MAX_BODY_BYTES = 1_048_576;

    public function __construct(
        private ZoomConfig $config,
        private ZoomWebhookVerifier $verifier,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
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

        $secret = $this->config->webhookSecretToken();

        if ($secret === '') {
            Log::warning('Zoom webhook reddedildi: webhook gizli anahtarı tanımlı değil.');

            return $this->reject(403, 'İmza doğrulanamadı.');
        }

        $timestamp = $request->headers->get(ZoomWebhookVerifier::TIMESTAMP_HEADER);
        $signature = $request->headers->get(ZoomWebhookVerifier::SIGNATURE_HEADER);

        if (! $this->verifier->verifySignature($body, $timestamp, $signature, $secret, Carbon::now())) {
            Log::warning('Zoom webhook reddedildi: imza geçersiz veya zaman damgası pencere dışında.');

            return $this->reject(403, 'İmza doğrulanamadı.');
        }

        return $next($request);
    }

    private function reject(int $status, string $message): JsonResponse
    {
        return new JsonResponse(['message' => $message], $status, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
