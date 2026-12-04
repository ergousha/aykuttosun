<?php

declare(strict_types=1);

namespace App\Http\Controllers\Zoom;

use App\Domain\Zoom\ZoomWebhookVerifier;
use App\Http\Controllers\Controller;
use App\Support\Zoom\ZoomConfig;
use App\Support\Zoom\ZoomWebhookProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use JsonException;

/**
 * Zoom Webhook uç noktası (POST /zoom/webhook, #67, Epic #41).
 *
 * - `endpoint.url_validation`: CRC el sıkışması (plainToken → encryptedToken HMAC-SHA256 hex, 200 OK).
 * - Standart olaylar (`meeting.participant_joined`, `meeting.participant_left`, `meeting.ended`):
 *   idempotent işleme (`ZoomWebhookProcessor`).
 */
final class ZoomWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        ZoomConfig $config,
        ZoomWebhookVerifier $verifier,
        ZoomWebhookProcessor $processor,
    ): JsonResponse {
        $rawBody = $request->getContent();

        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return $this->jsonResponse(['message' => 'Geçersiz JSON gövdesi.'], 400);
        }

        if (! is_array($decoded)) {
            return $this->jsonResponse(['message' => 'Geçersiz bildirim gövdesi.'], 400);
        }

        /** @var array<string, mixed> $payload */
        $payload = $decoded;
        $eventType = is_string($payload['event'] ?? null) ? trim($payload['event']) : '';

        if ($eventType === ZoomWebhookVerifier::EVENT_URL_VALIDATION) {
            $inner = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];
            $plainToken = is_string($inner['plainToken'] ?? null) ? trim($inner['plainToken']) : '';

            if ($plainToken === '') {
                return $this->jsonResponse(['message' => 'Geçersiz doğrulama isteği.'], 400);
            }

            return $this->jsonResponse(
                $verifier->urlValidationResponse($plainToken, $config->webhookSecretToken()),
                200,
            );
        }

        $outcome = $processor->process($payload, $rawBody);

        return $this->jsonResponse(['status' => $outcome], 200);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function jsonResponse(array $data, int $status): JsonResponse
    {
        return new JsonResponse($data, $status, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
