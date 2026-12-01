<?php

declare(strict_types=1);

namespace App\Domain\Pages;

use Filament\Support\Contracts\HasLabel;

/**
 * Sayfa şablonu (docs/kararlar.md K-C7-01, K-ED-07). Biyografi, Tefekkürîlik, iletişim ve uygulama rehberi
 * "sistem sayfası"dır: her birinden tam bir kayıt vardır, sabit adresinde yayınlanır (plan §4.12) ve kısa adı
 * (slug) değişmez. Genel sayfalar panelden eklenir ve /sayfa/{slug} adresinde yayınlanır (K-C7-02).
 */
enum PageTemplate: string implements HasLabel
{
    case Biography = 'biyografi';
    case Tefekkurilik = 'tefekkurilik';
    case TefekkurilikAlt = 'tefekkurilik-alt';
    case Contact = 'iletisim';
    case AppGuide = 'uygulama';
    case General = 'genel';

    /** Genel sayfaların adres öneki: /sayfa/{slug} (ContentType::Sayfa ile aynı ad). */
    public const string GENERAL_PREFIX = '/sayfa/';

    /** Tefekkürîlik alt sekmelerinin adres öneki: /tefekkurilik/{slug}. */
    public const string TEFEKKURILIK_PREFIX = '/tefekkurilik/';

    public function getLabel(): string
    {
        return match ($this) {
            self::Biography => 'Biyografi',
            self::Tefekkurilik => 'Tefekkürîlik',
            self::TefekkurilikAlt => 'Tefekkürîlik alt sekmesi',
            self::Contact => 'İletişim',
            self::AppGuide => 'Uygulama rehberi',
            self::General => 'Genel sayfa',
        };
    }

    public function isSystem(): bool
    {
        return ! in_array($this, [self::General, self::TefekkurilikAlt], true);
    }

    public function isTefekkurilikSection(): bool
    {
        return $this === self::Tefekkurilik || $this === self::TefekkurilikAlt;
    }

    /**
     * Sistem sayfasının sabit kısa adı; çoğaltılabilir şablonlarda null.
     */
    public function systemSlug(): ?string
    {
        return match ($this) {
            self::Biography => 'aykut-tosun',
            self::Tefekkurilik => 'tefekkurilik',
            self::Contact => 'iletisim',
            self::AppGuide => 'uygulama',
            self::TefekkurilikAlt, self::General => null,
        };
    }

    public function urlPrefix(): string
    {
        return match ($this) {
            self::TefekkurilikAlt => self::TEFEKKURILIK_PREFIX,
            self::General => self::GENERAL_PREFIX,
            default => '/',
        };
    }

    /**
     * Ziyaretçi adresi (sonda eğik çizgi yok).
     */
    public function path(string $slug): string
    {
        $systemSlug = $this->systemSlug();

        if ($systemSlug !== null) {
            return '/'.$systemSlug;
        }

        return $this->urlPrefix().$slug;
    }

    /**
     * Ziyaretçi rotasının adı (routes/site/sayfalar.php); menüde "Site sayfası" olarak seçilebilir.
     */
    public function routeName(): string
    {
        return match ($this) {
            self::Biography => 'site.biyografi',
            self::Tefekkurilik => 'site.tefekkurilik',
            self::TefekkurilikAlt => 'site.tefekkurilik.alt',
            self::Contact => 'site.iletisim',
            self::AppGuide => 'site.uygulama',
            self::General => 'site.sayfa',
        };
    }

    /** Biyografi, Tefekkürîlik, Tefekkürîlik alt sekmeleri ve genel sayfalar isteğe bağlı "Sesli Dinle" alır. */
    public function supportsAudio(): bool
    {
        return in_array($this, [self::Biography, self::Tefekkurilik, self::TefekkurilikAlt, self::General], true);
    }

    /** Tefekkürîlik, alt sekmeleri ve genel sayfaların gövdesi içerik bloklarıdır; diğer sistem sayfaları "fields"tadır. */
    public function hasBody(): bool
    {
        return in_array($this, [self::Tefekkurilik, self::TefekkurilikAlt, self::General], true);
    }

    /**
     * Şablonun yapılandırılmış alanları; gövdeli (Tefekkürîlik, alt sekme ve genel) sayfalarda null.
     *
     * @param  array<mixed>  $values
     */
    public function fields(array $values): ?PageFields
    {
        return match ($this) {
            self::Biography => BiographyFields::fromArray($values),
            self::Contact => ContactFields::fromArray($values),
            self::AppGuide => AppGuideFields::fromArray($values),
            self::Tefekkurilik, self::TefekkurilikAlt, self::General => null,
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
     * Panelden yeni kayıt açılabilen çoğaltılabilir şablonlar.
     *
     * @return list<self>
     */
    public static function creatableCases(): array
    {
        return [self::General, self::TefekkurilikAlt];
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
