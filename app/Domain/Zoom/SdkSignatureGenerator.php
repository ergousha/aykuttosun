<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use JsonException;

/**
 * Zoom Meeting SDK (Web) HS256 JWT imza üreticisi (#66, TG-ARC-01).
 *
 * Dış kütüphane veya alt süreç gerektirmeden saf PHP `hash_hmac('sha256', ...)` ile imzalar:
 * - role: 0 (katılımcı)
 * - iat: now - 30 sn (saat kayması toleransı)
 * - exp / tokenExp: iat + 1800 sn (30 dk)
 */
final readonly class SdkSignatureGenerator
{
    public const int ROLE_ATTENDEE = 0;

    public const int ROLE_HOST = 1;

    public const int CLOCK_SKEW_SECONDS = 30;

    public const int DEFAULT_LIFETIME_SECONDS = 1800;

    public const int MIN_LIFETIME_SECONDS = 1800;

    public const int MAX_LIFETIME_SECONDS = 172_800;

    /**
     * @throws InvalidArgumentException|JsonException
     */
    public function generate(
        string $sdkClientId,
        string $sdkClientSecret,
        string $meetingNumber,
        int $role = self::ROLE_ATTENDEE,
        ?DateTimeInterface $now = null,
        int $lifetimeSeconds = self::DEFAULT_LIFETIME_SECONDS,
    ): string {
        $clientId = trim($sdkClientId);
        $clientSecret = trim($sdkClientSecret);
        $normalizedMeetingNumber = self::normalizeMeetingNumber($meetingNumber);

        if ($clientId === '' || $clientSecret === '') {
            throw new InvalidArgumentException('Meeting SDK istemci kimliği ve gizli anahtarı zorunludur.');
        }

        if ($normalizedMeetingNumber === '') {
            throw new InvalidArgumentException('Geçerli bir Zoom toplantı numarası zorunludur.');
        }

        if (! in_array($role, [self::ROLE_ATTENDEE, self::ROLE_HOST], true)) {
            throw new InvalidArgumentException('Zoom Meeting SDK rolü 0 (katılımcı) veya 1 (yönetici) olmalıdır.');
        }

        if ($lifetimeSeconds < self::MIN_LIFETIME_SECONDS || $lifetimeSeconds > self::MAX_LIFETIME_SECONDS) {
            throw new InvalidArgumentException('Meeting SDK imza geçerlilik süresi 1800 ile 172800 saniye arasında olmalıdır.');
        }

        $iat = ($now ?? new DateTimeImmutable('now'))->getTimestamp() - self::CLOCK_SKEW_SECONDS;
        $exp = $iat + $lifetimeSeconds;

        $header = self::base64UrlEncode(json_encode([
            'alg' => 'HS256',
            'typ' => 'JWT',
        ], JSON_THROW_ON_ERROR));

        $payload = self::base64UrlEncode(json_encode([
            'appKey' => $clientId,
            'sdkKey' => $clientId,
            'mn' => $normalizedMeetingNumber,
            'role' => $role,
            'iat' => $iat,
            'exp' => $exp,
            'tokenExp' => $exp,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header.'.'.$payload;
        $signature = self::base64UrlEncode(hash_hmac('sha256', $signingInput, $clientSecret, true));

        return $signingInput.'.'.$signature;
    }

    /**
     * Boşluk ve tireleri temizleyip yalnızca rakamlardan oluşan toplantı numarasını döndürür; geçersizse boş dizgi.
     */
    public static function normalizeMeetingNumber(string $meetingNumber): string
    {
        $digits = preg_replace('/[\s-]+/', '', trim($meetingNumber));

        if (! is_string($digits) || preg_match('/^\d{9,13}$/', $digits) !== 1) {
            return '';
        }

        return $digits;
    }

    public static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
