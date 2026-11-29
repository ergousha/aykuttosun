<?php

declare(strict_types=1);

namespace App\Support\Site;

/**
 * Bir ziyaretçi sayfasının <head> bilgileri: başlık, açıklama, canonical, Open Graph/Twitter kartı, robots ve
 * JSON-LD düğümleri (eski tools/build.js headFor() ile aynı etiketler). Boş alanlar site ayarlarından dolar.
 *
 *   Blade: extends('site.layouts.app', ['meta' => new PageMeta(title: 'Makaleler', description: '…')])
 *
 * - title: "Makaleler" → "<title>Makaleler | Aykut Tosun</title>"; titleIsFull: true ise olduğu gibi.
 * - canonicalPath: null → isteğin yolu (sorgu dizesi olmadan).
 * - image: site içi yol veya mutlak adres; null → ayarlardaki varsayılan paylaşım görseli.
 * - jsonLd: "@graph" düğümleri; StructuredData yardımcıları (breadcrumbs, website, author) kullanılabilir.
 */
final readonly class PageMeta
{
    /**
     * @param  list<array<string, mixed>>  $jsonLd
     */
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public bool $titleIsFull = false,
        public ?string $canonicalPath = null,
        public string $ogType = 'website',
        public ?string $image = null,
        public bool $noindex = false,
        public array $jsonLd = [],
    ) {}

    public function fullTitle(string $siteName): string
    {
        $title = trim((string) $this->title);

        if ($title === '') {
            return $siteName;
        }

        return $this->titleIsFull ? $title : $title.' | '.$siteName;
    }

    public function robots(): string
    {
        return $this->noindex ? 'noindex,follow' : 'index,follow,max-image-preview:large';
    }

    /**
     * Açıklama metni: satır sonları ve fazla boşluklar tek boşluk; çok uzunsa (300+) kısaltılır. Kısa özet
     * üretmek çağıranın işidir (ExcerptGenerator).
     */
    public function descriptionOr(string $fallback): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $this->description ?? ''));

        if ($text === '') {
            $text = $fallback;
        }

        return mb_strlen($text) > 300 ? rtrim(mb_substr($text, 0, 299)).'…' : $text;
    }
}
