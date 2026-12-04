<?php

declare(strict_types=1);

namespace App\Domain\Members;

/**
 * Tek kullanımlık MFA kurtarma kodları (XXXX-XXXX biçiminde, 0/O ve 1/I/L gibi karıştırılan karakterler hariç).
 */
final class RecoveryCodes
{
    public const int DEFAULT_COUNT = 8;

    private const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * @return list<string>
     */
    public static function generate(int $count = self::DEFAULT_COUNT): array
    {
        $codes = [];
        $maxIndex = strlen(self::ALPHABET) - 1;

        while (count($codes) < $count) {
            $raw = '';

            for ($i = 0; $i < 8; $i++) {
                $raw .= self::ALPHABET[random_int(0, $maxIndex)];
            }

            $formatted = substr($raw, 0, 4).'-'.substr($raw, 4, 4);

            if (! in_array($formatted, $codes, true)) {
                $codes[] = $formatted;
            }
        }

        return $codes;
    }

    public static function normalize(string $code): string
    {
        $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', trim($code)));

        if (strlen($clean) === 8) {
            return substr($clean, 0, 4).'-'.substr($clean, 4, 4);
        }

        return $clean;
    }

    /**
     * Verilen kod saklı listede varsa onu tüketir ve kalan kod listesini döndürür; yoksa null döner.
     *
     * @param  list<string>  $stored
     * @return list<string>|null
     */
    public static function consume(array $stored, string $input): ?array
    {
        $candidate = self::normalize($input);

        if ($candidate === '') {
            return null;
        }

        $matchedIndex = null;

        foreach ($stored as $index => $code) {
            if (hash_equals(self::normalize($code), $candidate)) {
                $matchedIndex = $index;
            }
        }

        if ($matchedIndex === null) {
            return null;
        }

        unset($stored[$matchedIndex]);

        return array_values($stored);
    }
}
