<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use Filament\Support\Contracts\HasLabel;

/**
 * Sayfa şablonu (docs/kararlar.md K-C7-01). Biyografi, iletişim ve uygulama rehberi "sistem sayfası"dır: her
 * birinden tam bir kayıt vardır, eski adresinde yayınlanır (plan §4.12) ve kısa adı (slug) sabittir. Genel
 * sayfalar panelden eklenir ve /sayfa/{slug} adresinde yayınlanır (K-C7-02).
 */
enum PageTemplate: string implements HasLabel
{
    case Biography = 'biyografi';
    case Contact = 'iletisim';
    case AppGuide = 'uygulama';
    case General = 'genel';

    /** Genel sayfaların adres öneki: /sayfa/{slug} (ContentType::Sayfa ile aynı ad). */
    public const string GENERAL_PREFIX = '/sayfa/';

    public function getLabel(): string
    {
        return match ($this) {
            self::Biography => 'Biyografi',
            self::Contact => 'İletişim',
            self::AppGuide => 'Uygulama rehberi',
            self::General => 'Genel sayfa',
        };
    }

    public function isSystem(): bool
    {
        return $this !== self::General;
    }

    /**
     * Sistem sayfasının eski sitedeki sabit kısa adı; genel sayfada null.
     */
    public function systemSlug(): ?string
    {
        return match ($this) {
            self::Biography => 'aykut-tosun',
            self::Contact => 'iletisim',
            self::AppGuide => 'uygulama',
            self::General => null,
        };
    }

    /**
     * Ziyaretçi adresi (sonda eğik çizgi yok).
     */
    public function path(string $slug): string
    {
        $systemSlug = $this->systemSlug();

        return $systemSlug !== null ? '/'.$systemSlug : self::GENERAL_PREFIX.$slug;
    }

    /**
     * Ziyaretçi rotasının adı (routes/site/sayfalar.php); menüde "Site sayfası" olarak seçilebilir.
     */
    public function routeName(): string
    {
        return match ($this) {
            self::Biography => 'site.biyografi',
            self::Contact => 'site.iletisim',
            self::AppGuide => 'site.uygulama',
            self::General => 'site.sayfa',
        };
    }

    /** Biyografi ve genel sayfalar isteğe bağlı ses dosyası ("Sesli Dinle") alır. */
    public function supportsAudio(): bool
    {
        return $this === self::Biography || $this === self::General;
    }

    /** Yalnızca genel sayfaların gövdesi içerik bloklarıdır; sistem sayfalarının alanları "fields"tadır. */
    public function hasBody(): bool
    {
        return $this === self::General;
    }

    /**
     * Şablonun yapılandırılmış alanları; genel sayfada null.
     *
     * @param  array<mixed>  $values
     */
    public function fields(array $values): ?PageFields
    {
        return match ($this) {
            self::Biography => BiographyFields::fromArray($values),
            self::Contact => ContactFields::fromArray($values),
            self::AppGuide => AppGuideFields::fromArray($values),
            self::General => null,
        };
    }

    /**
     * @return list<self>
     */
    public static function systemCases(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $template): bool => $template->isSystem()));
    }

    /**
     * Sistem sayfalarına ayrılmış kısa adlar; genel sayfa bunları alamaz.
     *
     * @return list<string>
     */
    public static function reservedSlugs(): array
    {
        return array_values(array_filter(array_map(static fn (self $template): ?string => $template->systemSlug(), self::cases())));
    }
}
