<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Eski sitenin sistem sayfaları (database/legacy/data.js "window.TD", legacy aykut-tosun/, iletisim/,
 * uygulama/ ve tools/build.js) → pages kayıtlarının öznitelikleri. Eşleme tablosu: docs/kararlar.md K-C7-08.
 * Saf PHP; tohum (PageSeeder) ve veri aktarımı (D4) aynı eşlemeyi kullanır.
 */
final class LegacyPages
{
    /** tools/build.js PERSON.knowsAbout (arama motorları için uzmanlık alanları). */
    public const array KNOWS_ABOUT = ['Tasavvuf', 'İrfan', 'Mesnevî-i Şerîf', 'Ney', 'Müzik Terapi', 'İslam Ahlâkı'];

    /** Eski biyografi sayfasındaki sabit uzmanlık etiketleri (assets/app.js P["aykut-tosun"]). */
    public const array TAGS = ['Ney', 'Müzik Terapi', 'Tasavvuf', 'Mesnevî', 'Eğitim'];

    /**
     * "window.TD = {…};" kaynağını diziye çevirir; çözülemezse boş dizi.
     *
     * @return array<mixed>
     */
    public static function decode(string $source): array
    {
        $start = strpos($source, '{');
        $end = strrpos($source, '}');

        if ($start === false || $end === false || $end < $start) {
            return [];
        }

        $data = json_decode(substr($source, $start, $end - $start + 1), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Üç sistem sayfasının öznitelikleri (şablon değeri → öznitelikler). Biyografi metni data.js'ten gelir.
     *
     * @param  array<mixed>  $siteData  decode() sonucu
     * @return array<string, array{title: string, nav_label: string, subtitle: string, meta_title: string|null, meta_description: string|null, fields: array<string, mixed>}>
     */
    public static function systemPages(array $siteData): array
    {
        return [
            PageTemplate::Biography->value => self::biography($siteData),
            PageTemplate::Contact->value => self::contact(),
            PageTemplate::AppGuide->value => self::appGuide(),
        ];
    }

    /**
     * @param  array<mixed>  $siteData
     * @return array{title: string, nav_label: string, subtitle: string, meta_title: string|null, meta_description: string|null, fields: array<string, mixed>}
     */
    public static function biography(array $siteData): array
    {
        $bio = FieldValues::lines($siteData, 'bio');
        $verse = FieldValues::map($siteData, 'bioAyet');

        return [
            'title' => 'Aykut Tosun',
            'nav_label' => 'Aykut Tosun',
            'subtitle' => 'Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf',
            'meta_title' => 'Aykut Tosun Kimdir? Biyografi',
            'meta_description' => null,
            'fields' => new BiographyFields(
                tags: self::TAGS,
                lead: $bio[0] ?? '',
                paragraphs: array_slice($bio, 1),
                quoteText: FieldValues::text($verse, 'metin'),
                quoteSource: FieldValues::text($verse, 'kaynak'),
                quoteClosing: FieldValues::text($verse, 'son'),
                knowsAbout: self::KNOWS_ABOUT,
            )->toArray(),
        ];
    }

    /**
     * @return array{title: string, nav_label: string, subtitle: string, meta_title: string|null, meta_description: string|null, fields: array<string, mixed>}
     */
    public static function contact(): array
    {
        return [
            'title' => 'İletişim',
            'nav_label' => 'İletişim',
            'subtitle' => 'Sorularınız, etkinlik ve kayıt bilgileri için bize ulaşın.',
            'meta_title' => null,
            'meta_description' => 'Aykut Tosun ve Tefekkür Denizi İrfan Okulu iletişim bilgileri: telefon, WhatsApp, e-posta, YouTube, Instagram.',
            'fields' => ContactFields::legacy()->toArray(),
        ];
    }

    /**
     * @return array{title: string, nav_label: string, subtitle: string, meta_title: string|null, meta_description: string|null, fields: array<string, mixed>}
     */
    public static function appGuide(): array
    {
        return [
            'title' => 'Telefona Uygulama Olarak Ekleyin',
            'nav_label' => 'Mobil Uygulama',
            'subtitle' => 'Mağazaya gerek yok: siteyi ana ekranınıza ekleyin, bir uygulama gibi tam ekran ve hızlı açılsın.',
            'meta_title' => null,
            'meta_description' => 'Aykut Tosun sitesini iPhone, Android veya bilgisayarınıza uygulama olarak ekleyin.',
            'fields' => AppGuideFields::legacy()->toArray(),
        ];
    }
}
