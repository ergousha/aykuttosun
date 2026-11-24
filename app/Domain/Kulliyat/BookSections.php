<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

use App\Domain\Blocks\BlockType;
use InvalidArgumentException;

/**
 * Eser gövdesinin bölümleri (İG §4.5 bölümlü dijital kitap). Gövde tek bir blok listesidir; her H2 (düzey 2
 * başlık) bloğu yeni bir bölüm açar. İlk başlıktan önceki bloklar başlıksız "giriş" bölümüdür (yalnızca varsa).
 * Panel uzun risaleleri bölüm bölüm düzenler: bir bölümün blokları değiştirilir, sıra kaydırılır veya bölüm
 * silinir; geri kalan bloklar olduğu gibi kalır.
 *
 * Bölüm biçimi: ['title' => string|null, 'blocks' => list<blok>] (blok başlığı ayrıca listede değildir).
 */
final class BookSections
{
    /**
     * @param  mixed  $body  modeldeki gövde (list<blok>; Filament Builder durumunda anahtarlar UUID olabilir)
     * @return list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    public static function split(mixed $body): array
    {
        $sections = [];
        $current = ['title' => null, 'blocks' => []];

        foreach (self::blocks($body) as $block) {
            if (self::isSectionHeading($block)) {
                if ($current['title'] !== null || $current['blocks'] !== []) {
                    $sections[] = $current;
                }

                $text = $block['data']['text'] ?? '';
                $current = ['title' => is_string($text) ? $text : '', 'blocks' => []];

                continue;
            }

            $current['blocks'][] = $block;
        }

        if ($current['title'] !== null || $current['blocks'] !== []) {
            $sections[] = $current;
        }

        return $sections;
    }

    /**
     * @param  list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>  $sections
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function join(array $sections): array
    {
        $blocks = [];

        foreach ($sections as $section) {
            if ($section['title'] !== null) {
                $blocks[] = self::heading($section['title']);
            }

            foreach ($section['blocks'] as $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Bölümü yeni başlık ve bloklarla değiştirir. Bloklar arasında yeni bir H2 varsa bölüm oradan ikiye ayrılır
     * (editör bölüm içinde yeni bölüm başlatabilir). Başlıksız giriş bölümüne başlık verilirse giriş bölüme döner.
     *
     * @param  mixed  $blocks  yeni bloklar (Filament Builder durumu da olabilir)
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function replace(mixed $body, int $index, ?string $title, mixed $blocks): array
    {
        $sections = self::existing($body, $index);
        $title = trim((string) $title);

        // Yalnızca ilk bölüm başlıksız (giriş) olabilir: sonrakiler başlıksız kalsa bir önceki bölüme karışırdı.
        if ($title === '' && $index > 0) {
            throw new InvalidArgumentException('Bölüm başlığı boş olamaz.');
        }

        $replacement = [...($title === '' ? [] : [self::heading($title)]), ...self::blocks($blocks)];

        return [...self::join(array_slice($sections, 0, $index)), ...$replacement, ...self::join(array_slice($sections, $index + 1))];
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function append(mixed $body, string $title, mixed $blocks = []): array
    {
        return [...self::blocks($body), self::heading(trim($title)), ...self::blocks($blocks)];
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function remove(mixed $body, int $index): array
    {
        $sections = self::existing($body, $index);
        array_splice($sections, $index, 1);

        return self::join($sections);
    }

    /**
     * Bölümü bir yukarı (-1) veya aşağı (+1) taşır. Başlıksız giriş bölümü yerinden oynamaz ve önüne bölüm
     * geçemez.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function move(mixed $body, int $index, int $direction): array
    {
        $sections = self::existing($body, $index);
        $target = $index + ($direction < 0 ? -1 : 1);

        if (! self::canMove($sections, $index, $direction)) {
            return self::join($sections);
        }

        [$sections[$index], $sections[$target]] = [$sections[$target], $sections[$index]];

        return self::join($sections);
    }

    /**
     * @param  list<array{title: string|null, blocks: list<array<string, mixed>>}>  $sections
     */
    public static function canMove(array $sections, int $index, int $direction): bool
    {
        $target = $index + ($direction < 0 ? -1 : 1);

        return isset($sections[$index], $sections[$target])
            && $sections[$index]['title'] !== null
            && $sections[$target]['title'] !== null;
    }

    /**
     * Bölümün kaydedildiği andaki parmak izi: düzenleme sırasında metin başka yerden değiştiyse yanlış bölüme
     * yazılmasın.
     *
     * @param  array{title: string|null, blocks: list<array<string, mixed>>}  $section
     */
    public static function fingerprint(array $section): string
    {
        return hash('sha256', json_encode($section, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Blok listesi: Builder durumundaki UUID anahtarları atılır, geçersiz öğeler atlanır.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function blocks(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $blocks = [];

        foreach ($value as $block) {
            if (is_array($block) && is_string($block['type'] ?? null)) {
                /** @var array<string, mixed> $data */
                $data = is_array($block['data'] ?? null) ? $block['data'] : [];
                $blocks[] = ['type' => $block['type'], 'data' => $data];
            }
        }

        return $blocks;
    }

    /**
     * @param  array{type: string, data: array<string, mixed>}  $block
     */
    public static function isSectionHeading(array $block): bool
    {
        return $block['type'] === BlockType::Heading->value && (int) ($block['data']['level'] ?? 2) === 2;
    }

    /**
     * @return array{type: string, data: array<string, mixed>}
     */
    private static function heading(string $title): array
    {
        return ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => $title]];
    }

    /**
     * @return list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    private static function existing(mixed $body, int $index): array
    {
        $sections = self::split($body);

        if (! isset($sections[$index])) {
            throw new InvalidArgumentException('Bölüm bulunamadı: '.$index);
        }

        return $sections;
    }
}
