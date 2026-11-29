<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Meta webhook imzası (TG-SEC-16): X-Hub-Signature-256 = "sha256=" + HMAC-SHA256(ham gövde, uygulama sırrı), onaltılık.
 * Karşılaştırma sabit zamanlıdır (hash_equals). Sır tanımlı değilse hiçbir istek doğrulanmaz.
 */
final class WebhookSignature
{
    public const string HEADER = 'X-Hub-Signature-256';

    public const string PREFIX = 'sha256=';

    public static function sign(string $rawBody, string $secret): string
    {
        return self::PREFIX.hash_hmac('sha256', $rawBody, $secret);
    }

    public static function verify(string $rawBody, ?string $header, string $secret): bool
    {
        if ($secret === '' || $header === null) {
            return false;
        }

        $header = trim($header);

        if (! str_starts_with(strtolower($header), self::PREFIX)) {
            return false;
        }

        $given = strtolower(substr($header, strlen(self::PREFIX)));

        if (preg_match('/^[0-9a-f]{64}$/', $given) !== 1) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $given);
    }
}
