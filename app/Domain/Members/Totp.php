<?php

declare(strict_types=1);

namespace App\Domain\Members;

use InvalidArgumentException;

/**
 * RFC 6238 TOTP (HMAC-SHA1, 6 haneli, 30 saniyelik pencere) ve RFC 4648 Base32 kodlaması.
 * Dış servise veya üçüncü taraf TOTP kütüphanesine bağımlılık olmadan saf PHP ile çalışır.
 */
final class Totp
{
    public const int PERIOD = 30;

    public const int DIGITS = 6;

    public const int DEFAULT_WINDOW = 1;

    private const string BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Kriptografik olarak güvenli, Base32 kodlu gizli anahtar üretir (varsayılan 160 bit = 32 Base32 karakteri).
     */
    public static function generateSecret(int $bytes = 20): string
    {
        if ($bytes < 16) {
            throw new InvalidArgumentException('TOTP gizli anahtarı en az 16 bayt olmalıdır.');
        }

        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * Verilen Unix zaman damgası için 6 haneli TOTP kodunu hesaplar.
     */
    public static function codeAt(string $secret, int $timestamp): string
    {
        $key = self::base32Decode($secret);
        $counter = intdiv($timestamp, self::PERIOD);
        $binaryCounter = pack('J', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $truncated = (
            ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF)
        );
        $code = $truncated % (10 ** self::DIGITS);

        return str_pad((string) $code, self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Girilen 6 haneli kodu zaman kaymasına (±$window adım) izin vererek sabit zamanda doğrular.
     */
    public static function verify(string $secret, string $code, ?int $timestamp = null, int $window = self::DEFAULT_WINDOW): bool
    {
        $normalized = preg_replace('/[\s-]+/', '', trim($code));

        if (! is_string($normalized) || preg_match('/^\d{6}$/', $normalized) !== 1) {
            return false;
        }

        try {
            self::base32Decode($secret);
        } catch (InvalidArgumentException) {
            return false;
        }

        $now = $timestamp ?? time();

        for ($offset = -$window; $offset <= $window; $offset++) {
            $expected = self::codeAt($secret, $now + ($offset * self::PERIOD));

            if (hash_equals($expected, $normalized)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Doğrulayıcı uygulamalar (Google Authenticator, Apple Parolalar, Bitwarden vb.) için otpauth URI'si.
     */
    public static function provisioningUri(string $issuer, string $accountName, string $secret): string
    {
        $label = rawurlencode($issuer).':'.rawurlencode($accountName);
        $query = http_build_query([
            'secret' => strtoupper(preg_replace('/\s+/', '', $secret) ?? $secret),
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);

        return 'otpauth://totp/'.$label.'?'.$query;
    }

    /**
     * Elle giriş için gizli anahtarı 4'erli gruplara ayırır.
     */
    public static function formatSecretForDisplay(string $secret): string
    {
        $clean = strtoupper(preg_replace('/\s+/', '', $secret) ?? $secret);

        return trim(chunk_split($clean, 4, ' '));
    }

    public static function base32Encode(string $binary): string
    {
        $bits = '';
        $length = strlen($binary);

        for ($i = 0; $i < $length; $i++) {
            $bits .= str_pad(decbin(ord($binary[$i])), 8, '0', STR_PAD_LEFT);
        }

        $output = '';

        foreach (str_split($bits, 5) as $chunk) {
            if ($chunk === '') {
                continue;
            }

            $output .= self::BASE32_ALPHABET[(int) bindec(str_pad($chunk, 5, '0'))];
        }

        return $output;
    }

    public static function base32Decode(string $encoded): string
    {
        $clean = strtoupper(rtrim((string) preg_replace('/[\s-]+/', '', $encoded), '='));

        if ($clean === '') {
            throw new InvalidArgumentException('TOTP gizli anahtarı boş olamaz.');
        }

        $bits = '';
        $length = strlen($clean);

        for ($i = 0; $i < $length; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $clean[$i]);

            if ($pos === false) {
                throw new InvalidArgumentException('TOTP gizli anahtarı geçersiz Base32 karakteri içeriyor.');
            }

            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }

        $output = '';

        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $output .= chr(((int) bindec($byte)) & 0xFF);
            }
        }

        return $output;
    }
}
