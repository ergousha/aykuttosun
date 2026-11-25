<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Etkinliğin gerçekleşeceği mecra ve mecraya göre görünüm/gizlilik kuralları (İG §4.7.1, TG-APP-14).
 *
 *   YouTube   herkese açık yayın; kayıt yok; izleme bağlantısı (public_url, yalnızca YouTube adresi) gösterilir.
 *   Zoom      kayıtlı katılım; Zoom bağlantısı/kimliği/şifresi şifreli saklanır ve HİÇBİR herkese açık yanıtta
 *             yer almaz; ziyaretçi "Katılım Talebi Oluştur" görür.
 *   Yüz yüze  yer (salon/adres) zorunludur; kayıt editörün seçimidir.
 *   Diğer     başka bir çevrim içi mecra (ör. Instagram canlı); mecra adı location alanındadır; herkese açık
 *             https bağlantısı ve kayıt isteğe bağlıdır.
 */
enum EventMedium: string implements HasIcon, HasLabel
{
    case YouTube = 'youtube';
    case Zoom = 'zoom';
    case InPerson = 'in_person';
    case Other = 'other';

    /** YouTube izleme bağlantısının izinli alan adları (tam eşleşme). */
    public const array YOUTUBE_HOSTS = ['www.youtube.com', 'youtube.com', 'm.youtube.com', 'youtu.be'];

    /** Zoom katılım bağlantısının izinli alan adları: bu adlar ve alt alan adları (us02web.zoom.us …). */
    public const array ZOOM_DOMAINS = ['zoom.us', 'zoom.com'];

    public function getLabel(): string
    {
        return match ($this) {
            self::YouTube => 'YouTube',
            self::Zoom => 'Zoom',
            self::InPerson => 'Yüz Yüze',
            self::Other => 'Diğer',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::YouTube => 'heroicon-o-play-circle',
            self::Zoom => 'heroicon-o-video-camera',
            self::InPerson => 'heroicon-o-map-pin',
            self::Other => 'heroicon-o-globe-alt',
        };
    }

    public function registrationRule(): RegistrationRule
    {
        return match ($this) {
            self::YouTube => RegistrationRule::Never,
            self::Zoom => RegistrationRule::Always,
            self::InPerson, self::Other => RegistrationRule::Optional,
        };
    }

    /**
     * Zoom bağlantısı, toplantı kimliği ve şifresi bu mecrada tutulur mu? (Diğer mecralarda kayıtta silinir.)
     */
    public function hasPrivateJoinDetails(): bool
    {
        return $this === self::Zoom;
    }

    /**
     * Ziyaretçiye gösterilen izleme bağlantısı (public_url) bu mecrada olabilir mi?
     */
    public function allowsPublicUrl(): bool
    {
        return in_array($this, [self::YouTube, self::Other], true);
    }

    public function requiresLocation(): bool
    {
        return $this === self::InPerson;
    }

    /**
     * Ziyaretçiye gösterilen mecra adı: "Diğer"de editörün yazdığı ad (location), yoksa etiket.
     */
    public function displayName(?string $location): string
    {
        $location = trim((string) $location);

        return $this === self::Other && $location !== '' ? $location : $this->getLabel();
    }

    /**
     * Herkese açık izleme bağlantısı bu mecra için geçerli mi? Yalnızca https; YouTube'da YouTube alan adı.
     */
    public function acceptsPublicUrl(string $url): bool
    {
        if (! $this->allowsPublicUrl()) {
            return false;
        }

        $host = self::httpsHost($url);

        if ($host === null) {
            return false;
        }

        return $this !== self::YouTube || in_array($host, self::YOUTUBE_HOSTS, true);
    }

    /**
     * Zoom katılım bağlantısı geçerli mi? Yalnızca https ve zoom.us / zoom.com (alt alan adları dahil).
     */
    public static function isValidZoomUrl(string $url): bool
    {
        $host = self::httpsHost($url);

        if ($host === null) {
            return false;
        }

        return array_any(self::ZOOM_DOMAINS, fn (string $domain): bool => $host === $domain || str_ends_with($host, '.'.$domain));
    }

    /**
     * Eski sitenin "yer" alanı (database/legacy/data.js etkinlikler[].yer) → mecra. Tanınmayan değer "Diğer"
     * olur ve özgün metin location'da saklanır (LegacyEvent).
     */
    public static function fromLegacy(string $place): self
    {
        $normalized = mb_strtolower(trim($place), 'UTF-8');

        return match (true) {
            $normalized === 'youtube' => self::YouTube,
            $normalized === 'zoom' => self::Zoom,
            str_contains($normalized, 'yüz yüze'), str_contains($normalized, 'salon') => self::InPerson,
            default => self::Other,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }

    private static function httpsHost(string $url): ?string
    {
        $url = trim($url);

        if ($url === '' || preg_match('/\s/u', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));

        return $host === '' ? null : $host;
    }
}
