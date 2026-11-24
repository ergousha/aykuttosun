<?php

declare(strict_types=1);

namespace App\Domain\Talks;

/**
 * Sohbet serisinin platform bağlantıları (İG 4.6). Değer, talk_series tablosundaki kolon adıdır. Bağlantılar
 * yalnızca https olabilir ve platformun kendi alan adında olmalıdır (tam eşleşme; kullanıcı adı, port, boşluk
 * yok). Boş değer "bağlantı yok" demektir.
 */
enum PlatformLink: string
{
    case YouTubeChannel = 'youtube_channel_url';
    case Spotify = 'spotify_url';
    case ApplePodcasts = 'apple_podcasts_url';

    public const int MAX_LENGTH = 500;

    public function label(): string
    {
        return match ($this) {
            self::YouTubeChannel => 'YouTube kanalı',
            self::Spotify => 'Spotify',
            self::ApplePodcasts => 'Apple Podcasts',
        };
    }

    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        return match ($this) {
            self::YouTubeChannel => ['www.youtube.com', 'youtube.com', 'm.youtube.com'],
            self::Spotify => ['open.spotify.com', 'podcasters.spotify.com', 'creators.spotify.com'],
            self::ApplePodcasts => ['podcasts.apple.com'],
        };
    }

    public function example(): string
    {
        return match ($this) {
            self::YouTubeChannel => 'https://www.youtube.com/@aykuttosunofficial',
            self::Spotify => 'https://open.spotify.com/show/…',
            self::ApplePodcasts => 'https://podcasts.apple.com/tr/podcast/…',
        };
    }

    /**
     * Kırpılmış adres; boşsa null. Geçerlilik ayrıca isValid() ile denetlenir.
     */
    public static function clean(?string $url): ?string
    {
        $value = trim((string) $url);

        return $value === '' ? null : $value;
    }

    /**
     * Boş değer geçerlidir; dolu değer https ve bu platformun alan adında, yolu olan bir adres olmalıdır.
     */
    public function isValid(?string $url): bool
    {
        $value = self::clean($url);

        if ($value === null) {
            return true;
        }

        if (strlen($value) > self::MAX_LENGTH || preg_match('/[\s\x00-\x1F\x7F"<>\\\\]/', $value) === 1) {
            return false;
        }

        $parts = parse_url($value);

        return is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['user']) && ! isset($parts['pass']) && ! isset($parts['port'])
            && in_array(strtolower($parts['host'] ?? ''), $this->hosts(), true)
            && trim($parts['path'] ?? '', '/') !== '';
    }

    public function errorMessage(): string
    {
        return $this->label().' bağlantısı https ile başlamalı ve '.implode(' / ', $this->hosts()).' adresinde olmalıdır (ör. '.$this->example().').';
    }
}
