<?php

declare(strict_types=1);

namespace App\Domain\Text;

/**
 * Bir paragrafın Arapça (sağdan sola) olup olmadığını eski sitedeki isArabic() kuralıyla bulur:
 * Arap harfi sayısı, boşluk/rakam/noktalama dışındaki karakterlerin en az %60'ı olmalıdır.
 */
final class ArabicDetector
{
    private const string ARABIC = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u';

    private const string LETTERS = '/[^\s\d.,;:!?()\[\]"“”\'’-]/u';

    public static function isArabic(string $text): bool
    {
        $arabic = (int) preg_match_all(self::ARABIC, $text);
        $all = (int) preg_match_all(self::LETTERS, $text);

        return $arabic > 0 && $arabic >= $all * 0.6;
    }
}
