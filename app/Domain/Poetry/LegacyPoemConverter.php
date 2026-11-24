<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

use InvalidArgumentException;
use JsonException;

/**
 * Eski sitenin şiirlerini (database/legacy/data.js `siirler[]`: slug, title, body) yeni alanlara çevirir
 * (K-A2-08: şiirlerin dönüşümü C3'ündür; asıl aktarım D4'te). Eski gövde düz metindi: satır sonu mısra, boş satır
 * kıta; imza ("Aykut TOSUN" + tarih veya "(Fakir)") son kıtaydı. Dönüşüm:
 *
 * - body: PoemParser::normalize() — eski app.js'in `body.split(/\n{2,}/)` bölmesiyle aynı kıtalar, aynı mısralar.
 * - signature: son kıta yalnızca imza satırlarından oluşuyorsa (ad, tarih, parantez içi not; en az bir satırda
 *   "Aykut Tosun") gövdeden ayrılır ve olduğu gibi saklanır. Ziyaretçi sayfasında yine son kıta olarak çizilir
 *   (PoemRenderer), işaretleme eskisiyle birebir aynıdır.
 * - signatureDate: imzadaki gg.aa.yyyy tarihi (yayın tarihi için öneri).
 */
final class LegacyPoemConverter
{
    private const string NAME = '/^aykut\s+tosun$/iu';

    private const string DATE = '/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/';

    private const string NOTE = '/^\([^()]{1,40}\)$/u';

    private const string PART_SEPARATOR = '/\s+[\/|·–-]\s+/u';

    /**
     * @return array{body: string, signature: string|null}
     */
    public static function convert(string $legacyBody): array
    {
        $poem = PoemParser::parse($legacyBody);
        $stanzas = $poem->stanzas;
        $last = end($stanzas);

        if (count($stanzas) < 2 || $last === false || ! self::isSignature($last)) {
            return ['body' => $poem->toText(), 'signature' => null];
        }

        array_pop($stanzas);

        return ['body' => new PoemText($stanzas)->toText(), 'signature' => implode("\n", $last)];
    }

    /**
     * data.js (`window.TD = {…};`) içindeki tüm şiirler, sırasıyla.
     *
     * @return list<LegacyPoem>
     */
    public static function fromDataJs(string $source): array
    {
        $start = strpos($source, '{');
        $end = strrpos($source, '}');

        if ($start === false || $end === false || $end < $start) {
            throw new InvalidArgumentException('data.js içinde veri nesnesi bulunamadı.');
        }

        try {
            $data = json_decode(substr($source, $start, $end - $start + 1), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new InvalidArgumentException('data.js çözümlenemedi: '.$exception->getMessage(), $exception->getCode(), previous: $exception);
        }

        $poems = [];

        foreach (is_array($data) && is_array($data['siirler'] ?? null) ? $data['siirler'] : [] as $index => $item) {
            if (! is_array($item) || ! is_string($item['slug'] ?? null) || ! is_string($item['title'] ?? null) || ! is_string($item['body'] ?? null)) {
                throw new InvalidArgumentException('data.js siirler['.$index.'] slug, title ve body içermiyor.');
            }

            ['body' => $body, 'signature' => $signature] = self::convert($item['body']);

            $poems[] = new LegacyPoem(
                slug: $item['slug'],
                title: $item['title'],
                body: $body,
                signature: $signature,
                sortOrder: count($poems) + 1,
                signatureDate: self::signatureDate($signature),
            );
        }

        return $poems;
    }

    /**
     * İmzadaki ilk geçerli gg.aa.yyyy tarihi, Y-m-d olarak.
     */
    public static function signatureDate(?string $signature): ?string
    {
        foreach (self::parts($signature ?? '') as $part) {
            if (preg_match(self::DATE, $part, $match) === 1 && checkdate((int) $match[2], (int) $match[1], (int) $match[3])) {
                return sprintf('%04d-%02d-%02d', (int) $match[3], (int) $match[2], (int) $match[1]);
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     */
    private static function isSignature(array $lines): bool
    {
        $hasName = false;

        foreach ($lines as $line) {
            foreach (self::parts($line) as $part) {
                if (preg_match(self::NAME, $part) === 1) {
                    $hasName = true;

                    continue;
                }

                if (preg_match(self::DATE, $part) !== 1 && preg_match(self::NOTE, $part) !== 1) {
                    return false;
                }
            }
        }

        return $hasName;
    }

    /**
     * "Aykut TOSUN / 13.09.2026" → ["Aykut TOSUN", "13.09.2026"]; çok satırlı metinde her satırın parçaları.
     *
     * @return list<string>
     */
    private static function parts(string $text): array
    {
        $parts = [];

        foreach (explode("\n", $text) as $line) {
            foreach (preg_split(self::PART_SEPARATOR, trim($line)) ?: [] as $part) {
                if ($part !== '') {
                    $parts[] = $part;
                }
            }
        }

        return $parts;
    }
}
