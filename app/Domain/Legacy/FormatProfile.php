<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Bir metnin biçim özeti (TG-DB-12 "biçim kontrolleri", İG §8 "biçim kaybı olmadan"): başlık, paragraf, Arapça
 * paragraf, alıntı ve kaynağı, beyit, liste maddesi, dipnot göndermesi, kıta, mısra ve kelime sayıları ile boşlukları
 * sadeleştirilmiş metnin tamamının SHA-256 özeti. Eski kaynaktan ve aktarılmış kayıttan AYRI ayrı üretilir
 * (FormatProfiles); ikisi eşit değilse aktarım raporu farkı yazar ve komut başarısız olur.
 */
final readonly class FormatProfile
{
    public const array LABELS = [
        'baslik2' => 'bölüm başlığı (H2)',
        'baslik3' => 'ara başlık (H3)',
        'paragraf' => 'paragraf',
        'arapca' => 'Arapça paragraf',
        'alinti' => 'alıntı',
        'kaynak' => 'alıntı kaynağı',
        'beyit' => 'beyit',
        'liste' => 'liste maddesi',
        'dipnot' => 'dipnot göndermesi',
        'kita' => 'kıta',
        'misra' => 'mısra',
        'kelime' => 'kelime',
    ];

    /**
     * @param  array<string, int>  $counts  LABELS anahtarlarından bir alt küme
     */
    public function __construct(public array $counts, public string $textHash) {}

    /**
     * @param  array<string, int>  $counts
     * @param  list<string>  $texts
     */
    public static function make(array $counts, array $texts): self
    {
        $text = self::normalize(implode("\n", $texts));
        $counts['kelime'] = $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);

        return new self($counts, hash('sha256', $text));
    }

    /**
     * Boşluklar (satır sonu, bölünmez boşluk, sekme) tek boşluğa iner; görünmeyen biçim farkı metin farkı sayılmaz.
     */
    public static function normalize(string $text): string
    {
        $text = str_replace(["\u{00A0}", "\u{200B}", "\u{FEFF}"], [' ', '', ''], $text);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Türkçe fark listesi; eşitse boş.
     *
     * @return list<string>
     */
    public function differences(self $target): array
    {
        $differences = [];

        foreach (array_keys(self::LABELS) as $key) {
            if (! array_key_exists($key, $this->counts) && ! array_key_exists($key, $target->counts)) {
                continue;
            }

            $source = $this->counts[$key] ?? 0;
            $actual = $target->counts[$key] ?? 0;

            if ($source !== $actual) {
                $differences[] = self::LABELS[$key].': kaynakta '.$source.', hedefte '.$actual;
            }
        }

        if ($this->textHash !== $target->textHash) {
            $differences[] = 'metin aynı değil';
        }

        return $differences;
    }

    /**
     * Rapor için kısa özet: "12 paragraf, 3 bölüm başlığı (H2), 840 kelime".
     */
    public function summary(): string
    {
        $parts = [];

        foreach (self::LABELS as $key => $label) {
            $count = $this->counts[$key] ?? 0;

            if ($count > 0) {
                $parts[] = $count.' '.$label;
            }
        }

        return implode(', ', $parts);
    }
}
