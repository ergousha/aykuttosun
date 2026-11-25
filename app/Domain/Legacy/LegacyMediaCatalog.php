<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Media\MediaType;

/**
 * Eski sitenin bütün medya dosyaları (TG-DB-12): veri dosyasındaki uzak adresler ve depodaki kurumsal logolar.
 *
 *   site.portrait                 portre (biyografi, MediaRole::Portrait)           anahtar "portre"
 *   site.logo                     eski site logosu (yalnızca kütüphane)             anahtar "eski-logo"
 *   risaleler[].img / .pdf        risale kapağı ve tam metin PDF'i                  "risale:<no>:kapak" / ":pdf"
 *   makaleler[].pdf, denemeler[]  yazının PDF'i                                     "makale:<slug>:pdf" …
 *   public/brand/png/*.png        Aykut Tosun logoları (SVG'ler kütüphaneye alınamaz, TG-SEC-11; depoda kalır)
 *   public/icons/tefekkur-denizi-*.png  Tefekkür Denizi İrfan Okulu logoları
 *
 * Saf PHP: depo dosyalarının listesi çağırandan gelir.
 */
final class LegacyMediaCatalog
{
    public const string PORTRAIT = 'portre';

    public const string OLD_LOGO = 'eski-logo';

    /** Kurumsal logo dosyaları (depo köküne göre), aktarımın taradığı dizinler. */
    public const array BRAND_PATTERNS = ['public/brand/png/*.png', 'public/icons/tefekkur-denizi-*.png'];

    private const array LOGO_SHAPES = ['ikon' => 'ikon', 'kare' => 'kare', 'yatay' => 'yatay', 'simge' => 'simge'];

    private const array LOGO_COLOURS = [
        'altin-krem' => 'altın krem',
        'lacivert-zemin' => 'lacivert zemin',
        'lacivert' => 'lacivert',
        'beyaz' => 'beyaz',
        'uygulama' => 'uygulama simgesi',
    ];

    public static function coverKey(int $number): string
    {
        return 'risale:'.$number.':kapak';
    }

    public static function risalePdfKey(int $number): string
    {
        return 'risale:'.$number.':pdf';
    }

    public static function writingPdfKey(LegacyType $type, string $slug): string
    {
        return $type->value.':'.$slug.':pdf';
    }

    /**
     * @param  list<string>  $brandFiles  depo köküne göre yollar (BRAND_PATTERNS sonuçları)
     * @return array<string, LegacyMediaItem> anahtar → dosya, aktarım sırasıyla
     */
    public static function fromDataset(LegacyDataset $dataset, array $brandFiles = []): array
    {
        $items = [];
        $site = $dataset->site();

        if (($site['portrait'] ?? '') !== '') {
            $items[] = self::remote(self::PORTRAIT, $site['portrait'], MediaType::Image, 'Aykut Tosun portresi', 'Aykut Tosun');
        }

        if (($site['logo'] ?? '') !== '') {
            $items[] = self::remote(self::OLD_LOGO, $site['logo'], MediaType::Image, 'Eski site logosu (tefekkurdenizi.com)', 'Tefekkür Denizi İrfan Okulu logosu');
        }

        foreach ($dataset->items('risaleler') as $risale) {
            if (! is_numeric($risale['no'] ?? null)) {
                continue;
            }

            $number = (int) $risale['no'];
            $title = LegacyDataset::text($risale, 'title');
            $cover = LegacyDataset::text($risale, 'img');
            $pdf = LegacyDataset::text($risale, 'pdf');

            if ($cover !== '') {
                $items[] = self::remote(self::coverKey($number), $cover, MediaType::Image, $title.' – risale kapağı', $title.' risalesinin kapağı');
            }

            if ($pdf !== '') {
                $items[] = self::remote(self::risalePdfKey($number), $pdf, MediaType::Pdf, $title.' – İrfan Risaleleri '.$number.' (PDF)');
            }
        }

        foreach ([[LegacyType::Article, 'makaleler'], [LegacyType::Essay, 'denemeler']] as [$type, $key]) {
            foreach ($dataset->items($key) as $writing) {
                $slug = LegacyDataset::text($writing, 'slug');
                $pdf = LegacyDataset::text($writing, 'pdf');

                if ($slug !== '' && $pdf !== '') {
                    $items[] = self::remote(self::writingPdfKey($type, $slug), $pdf, MediaType::Pdf, LegacyDataset::text($writing, 'title').' (PDF)');
                }
            }
        }

        $brandFiles = array_values(array_unique($brandFiles));
        sort($brandFiles);

        foreach ($brandFiles as $path) {
            $items[] = self::brand($path);
        }

        $result = [];

        foreach ($items as $item) {
            $result[$item->key] = $item;
        }

        return $result;
    }

    /**
     * "aykut-tosun-yatay-altin-krem.png" → "Aykut Tosun logosu – yatay, altın krem".
     */
    public static function brandTitle(string $fileName): string
    {
        $base = strtolower(pathinfo($fileName, PATHINFO_FILENAME));
        $owner = str_starts_with($base, 'tefekkur-denizi') ? 'Tefekkür Denizi İrfan Okulu logosu' : 'Aykut Tosun logosu';
        $rest = (string) preg_replace('/^(aykut-tosun|tefekkur-denizi)-?/', '', $base);
        $parts = [];

        foreach (self::LOGO_SHAPES as $slug => $label) {
            if (str_starts_with($rest, $slug)) {
                $parts[] = $label;
                $rest = ltrim(substr($rest, strlen($slug)), '-');
            }
        }

        foreach (self::LOGO_COLOURS as $slug => $label) {
            if ($rest === $slug) {
                $parts[] = $label;
                $rest = '';
            }
        }

        if ($rest !== '') {
            $parts[] = str_replace('-', ' ', $rest);
        }

        return $parts === [] ? $owner : $owner.' – '.implode(', ', $parts);
    }

    private static function brand(string $path): LegacyMediaItem
    {
        $fileName = basename($path);
        $title = self::brandTitle($fileName);

        return new LegacyMediaItem(
            key: 'logo:'.$fileName,
            type: MediaType::Image,
            fileName: $fileName,
            originalName: $fileName,
            title: $title,
            alt: explode(' – ', $title)[0],
            localPath: $path,
        );
    }

    private static function remote(string $key, string $url, MediaType $type, string $title, ?string $alt = null): LegacyMediaItem
    {
        $original = basename((string) parse_url($url, PHP_URL_PATH));
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        $extension = $extension !== '' ? $extension : ($type === MediaType::Pdf ? 'pdf' : 'jpg');

        return new LegacyMediaItem(
            key: $key,
            type: $type,
            fileName: trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($key)), '-').'.'.$extension,
            originalName: $original !== '' ? $original : $key.'.'.$extension,
            title: $title,
            alt: $alt,
            url: $url,
        );
    }
}
