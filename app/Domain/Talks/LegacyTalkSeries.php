<?php

declare(strict_types=1);

namespace App\Domain\Talks;

use InvalidArgumentException;
use JsonException;

/**
 * Eski sitenin sohbet serileri (database/legacy/data.js "sohbetler") ↔ talk_series öznitelikleri. Tohum ve veri
 * aktarımı (D4) aynı eşlemeyi kullanır; toLegacy() ters yöndür ve kayıpsızlığı testle kanıtlar.
 *
 *   slug → slug · title → title · kisa → summary · text[] → description (JSON dizi) · playlist → youtube_playlist_id
 *   (ayrıştırılmış kimlik) · youtube → youtube_channel_url · spotify → spotify_url · apple → apple_podcasts_url ·
 *   dizideki sıra → sort_order (1'den)
 */
final class LegacyTalkSeries
{
    /**
     * data.js içeriğinden "sohbetler" dizisi.
     *
     * @return list<array<string, mixed>>
     *
     * @throws JsonException
     */
    public static function fromDataJs(string $source): array
    {
        $start = strpos($source, '{');
        $end = strrpos($source, '}');

        if ($start === false || $end === false || $end < $start) {
            return [];
        }

        $data = json_decode(substr($source, $start, $end - $start + 1), true, 512, JSON_THROW_ON_ERROR);
        $series = is_array($data) ? ($data['sohbetler'] ?? []) : [];

        return is_array($series) ? array_values(array_filter($series, is_array(...))) : [];
    }

    /**
     * @param  array<mixed>  $item
     * @return array{slug: string, title: string, summary: string|null, description: list<string>, youtube_playlist_id: string|null, youtube_channel_url: string|null, spotify_url: string|null, apple_podcasts_url: string|null, sort_order: int}
     */
    public static function toAttributes(array $item, int $position): array
    {
        $slug = self::string($item, 'slug');
        $title = self::string($item, 'title');

        if ($slug === null || $title === null) {
            throw new InvalidArgumentException('Eski sohbet serisinde slug ve title zorunludur.');
        }

        $playlist = self::string($item, 'playlist');
        $playlistId = YouTubePlaylist::parse($playlist);

        if ($playlist !== null && $playlistId === null) {
            throw new InvalidArgumentException("Eski sohbet serisinin oynatma listesi geçersiz: {$slug}");
        }

        $attributes = [
            'slug' => $slug,
            'title' => $title,
            'summary' => self::string($item, 'kisa'),
            'description' => Paragraphs::normalize($item['text'] ?? []),
            'youtube_playlist_id' => $playlistId,
            'youtube_channel_url' => self::string($item, 'youtube'),
            'spotify_url' => self::string($item, 'spotify'),
            'apple_podcasts_url' => self::string($item, 'apple'),
            'sort_order' => $position + 1,
        ];

        foreach (PlatformLink::cases() as $link) {
            if (! $link->isValid($attributes[$link->value])) {
                throw new InvalidArgumentException("Eski sohbet serisinin {$link->label()} bağlantısı geçersiz: {$slug}");
            }
        }

        return $attributes;
    }

    /**
     * Ters eşleme: boş alanlar eski veride olmadığı gibi yazılmaz.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, string|list<string>>
     */
    public static function toLegacy(array $attributes): array
    {
        $legacy = [
            'slug' => self::string($attributes, 'slug'),
            'title' => self::string($attributes, 'title'),
            'kisa' => self::string($attributes, 'summary'),
            'text' => Paragraphs::normalize($attributes['description'] ?? []),
            'playlist' => self::string($attributes, 'youtube_playlist_id'),
            'youtube' => self::string($attributes, 'youtube_channel_url'),
            'spotify' => self::string($attributes, 'spotify_url'),
            'apple' => self::string($attributes, 'apple_podcasts_url'),
        ];

        return array_filter($legacy, static fn (string|array|null $value): bool => $value !== null);
    }

    /**
     * @param  array<mixed>  $item
     */
    private static function string(array $item, string $key): ?string
    {
        $value = $item[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
