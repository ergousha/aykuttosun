<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Zoom Webhook HMAC-SHA256 imza doğrulama, CRC el sıkışması ve idempotency anahtarı (#67, TG-SEC-16).
 *
 * - İmza doğrulama: `v0:{x-zm-request-timestamp}:{raw_body}` üzerinden HMAC-SHA256 hex, `v0=` önekiyle
 *   sabit zamanlı (`hash_equals`) karşılaştırma ve tekrar gönderim (replay) penceresi denetimi.
 * - CRC el sıkışması (`endpoint.url_validation`): `plainToken` → HMAC-SHA256 hex `encryptedToken`.
 */
final readonly class ZoomWebhookVerifier
{
    public const string SIGNATURE_HEADER = 'x-zm-signature';

    public const string TIMESTAMP_HEADER = 'x-zm-request-timestamp';

    public const string EVENT_URL_VALIDATION = 'endpoint.url_validation';

    public const string EVENT_PARTICIPANT_JOINED = 'meeting.participant_joined';

    public const string EVENT_PARTICIPANT_LEFT = 'meeting.participant_left';

    public const string EVENT_MEETING_ENDED = 'meeting.ended';

    /** Tekrar oynatma (replay) saldırılarına karşı izin verilen azami saat farkı (saniye). */
    public const int MAX_TIMESTAMP_DRIFT_SECONDS = 300;

    public function signature(string $rawBody, string $timestamp, string $secretToken): string
    {
        $secret = trim($secretToken);

        if ($secret === '') {
            throw new InvalidArgumentException('Zoom webhook gizli anahtarı boş olamaz.');
        }

        $message = sprintf('v0:%s:%s', $timestamp, $rawBody);

        return 'v0='.hash_hmac('sha256', $message, $secret);
    }

    public function verifySignature(
        string $rawBody,
        ?string $timestamp,
        ?string $signature,
        string $secretToken,
        ?DateTimeInterface $now = null,
        int $maxDriftSeconds = self::MAX_TIMESTAMP_DRIFT_SECONDS,
    ): bool {
        $secret = trim($secretToken);

        if ($secret === '' || $timestamp === null || $signature === null) {
            return false;
        }

        $trimmedTimestamp = trim($timestamp);
        $trimmedSignature = trim($signature);

        if ($trimmedTimestamp === '' || ! ctype_digit($trimmedTimestamp)) {
            return false;
        }

        if (! str_starts_with($trimmedSignature, 'v0=') || strlen($trimmedSignature) !== 67) {
            return false;
        }

        if ($maxDriftSeconds > 0) {
            $nowTimestamp = ($now ?? new DateTimeImmutable('now'))->getTimestamp();

            if (abs($nowTimestamp - (int) $trimmedTimestamp) > $maxDriftSeconds) {
                return false;
            }
        }

        $expected = $this->signature($rawBody, $trimmedTimestamp, $secret);

        return hash_equals($expected, $trimmedSignature);
    }

    public function encryptedToken(string $plainToken, string $secretToken): string
    {
        $secret = trim($secretToken);

        if ($plainToken === '' || $secret === '') {
            throw new InvalidArgumentException('plainToken ve webhook gizli anahtarı boş olamaz.');
        }

        return hash_hmac('sha256', $plainToken, $secret);
    }

    /**
     * @return array{plainToken: string, encryptedToken: string}
     */
    public function urlValidationResponse(string $plainToken, string $secretToken): array
    {
        return [
            'plainToken' => $plainToken,
            'encryptedToken' => $this->encryptedToken($plainToken, $secretToken),
        ];
    }

    /**
     * Aynı webhook olayının tekrarında aynı 64 karakterlik SHA-256 özetini üretir (kişisel veri saklamaz).
     */
    public function eventKey(
        string $eventType,
        string $meetingId,
        ?string $participantIdentifier,
        ?string $eventTimestamp,
        string $rawBody,
    ): string {
        $normalizedType = strtolower(trim($eventType));
        $normalizedMeeting = SdkSignatureGenerator::normalizeMeetingNumber($meetingId);
        $normalizedTs = $eventTimestamp !== null ? trim($eventTimestamp) : '';

        if ($normalizedMeeting !== '' && $normalizedTs !== '') {
            $actor = $participantIdentifier !== null ? strtolower(trim($participantIdentifier)) : '';

            return hash('sha256', implode('|', [$normalizedType, $normalizedMeeting, $actor, $normalizedTs]));
        }

        return hash('sha256', implode('|', [$normalizedType, $normalizedMeeting, hash('sha256', $rawBody)]));
    }
}
