<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use InvalidArgumentException;

/**
 * KVKK veri minimizasyonu için sentetik Zoom kayıt e-postası (#66, Epic #41).
 *
 * Zoom Registrants API e-posta alanını zorunlu tutar; üyenin gerçek e-postası veya telefonu Zoom'a
 * gönderilmez. Etkinlik ve üye kimliğinden HMAC-SHA256 ile üretilen deterministik takma adres kullanılır:
 * `k-{event_id}-{hmac_12}@etkinlik.aykuttosun.org`.
 */
final readonly class SyntheticEmail
{
    public const string DOMAIN = 'etkinlik.aykuttosun.org';

    public const int HMAC_LENGTH = 12;

    private const string PATTERN = '/^k-(\d+)-([a-f0-9]{12})@etkinlik\.aykuttosun\.org$/';

    public static function generate(int $eventId, int $memberId, string $secretKey): string
    {
        if ($eventId <= 0) {
            throw new InvalidArgumentException('Etkinlik kimliği pozitif olmalıdır.');
        }

        if ($memberId <= 0) {
            throw new InvalidArgumentException('Üye kimliği pozitif olmalıdır.');
        }

        if (trim($secretKey) === '') {
            throw new InvalidArgumentException('HMAC gizli anahtarı boş olamaz.');
        }

        $digest = hash_hmac('sha256', sprintf('event:%d:member:%d', $eventId, $memberId), $secretKey);
        $tag = substr($digest, 0, self::HMAC_LENGTH);

        return sprintf('k-%d-%s@%s', $eventId, $tag, self::DOMAIN);
    }

    public static function isSynthetic(string $email): bool
    {
        return preg_match(self::PATTERN, strtolower(trim($email))) === 1;
    }
}
