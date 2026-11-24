<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Âyetin kaynak bilgisi (İG §4.1: sûre adı ve âyet numarası ayrı alanlar). Görünen biçim eski sitedekiyle
 * aynıdır: "Bakara Suresi, 110" veya sûre numarasıyla "Zümer Sûresi, 39/9".
 *
 * parse() eski kaynak dizgisini alanlara ayırır ve KAYIPSIZDIR: format(parse($x)) her zaman $x'in baştaki ve
 * sondaki boşlukları atılmış hâlini verir. Ayrıştırılamayan dizgi (alışılmadık yazım) bütünüyle sûre adına
 * yazılır, âyet boş kalır ve olduğu gibi gösterilir; editör panelde düzeltir (docs/kararlar.md K-C1-04).
 */
final readonly class VerseReference
{
    public const int SURAH_COUNT = 114;

    private const string PATTERN = '/^(?<name>\S.*?)\s*,\s*(?:(?<surah>\d{1,3})\s*\/\s*)?(?<ayah>\d{1,3}(?:\s*[-–]\s*\d{1,3})?)$/u';

    public function __construct(
        public string $surahName,
        public ?int $surahNumber,
        public string $ayah,
    ) {}

    public static function parse(string $source): self
    {
        $source = trim($source);

        if (preg_match(self::PATTERN, $source, $match) === 1) {
            $surah = $match['surah'] === '' ? null : (int) $match['surah'];
            $parsed = new self(trim($match['name']), $surah, $match['ayah']);

            if (($surah === null || ($surah >= 1 && $surah <= self::SURAH_COUNT)) && $parsed->format() === $source) {
                return $parsed;
            }
        }

        return new self($source, null, '');
    }

    public function isParsed(): bool
    {
        return $this->ayah !== '';
    }

    /**
     * "Sûre adı, [sûre no/]âyet"; âyet yoksa yalnızca sûre adı (ayrıştırılamayan eski dizgi).
     */
    public function format(): string
    {
        $name = trim($this->surahName);

        if (trim($this->ayah) === '') {
            return $name;
        }

        $number = $this->surahNumber === null ? '' : $this->surahNumber.'/';

        return ($name === '' ? '' : $name.', ').$number.trim($this->ayah);
    }
}
