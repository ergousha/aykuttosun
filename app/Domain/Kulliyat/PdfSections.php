<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

use App\Domain\Blocks\BlockType;
use App\Domain\Pdf\PdfDraft;

/**
 * PDF'ten bölümlü risale taslağı (İG §4.5, TG-APP-09): PdfDraft::sections() bölümlerinin her biri bir H2 bölüm
 * başlığıyla açılır; böylece okuyucudaki içindekiler listesi (TG-APP-12) taslaktan hemen oluşur.
 *
 * - Başlıktan önceki bloklar başlıksız giriş olarak başta kalır.
 * - PDF'te hiç H2 yoksa ama H3 (ör. "1.2 Alt Bölüm") varsa H3'ler bölüm başlığına yükseltilir; hiç başlık
 *   yoksa metin tek bölüm olarak kalır (editör başlıkları panelde ekler).
 * - Bölüm sayfası bir bölümü tek formda açar; çok uzun bölüm (yüzlerce blok) belleği ve sayfayı şişirir
 *   (K-CD-11). MAX_SECTION_BLOCKS'tan uzun bölüm parçalara ayrılır: "Başlık (2)", "Başlık (3)" …; başlıksız
 *   girişin devamı "Giriş (2)" olur. Hiç başlığı olmayan uzun metin "Bölüm 1", "Bölüm 2" … olarak bölünür.
 */
final class PdfSections
{
    public const int MAX_SECTION_BLOCKS = 50;

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function blocks(PdfDraft $draft): array
    {
        $source = self::hasSections($draft) ? $draft : self::promoteSubheadings($draft);
        $blocks = [];

        foreach (self::limited(self::merged($source->sections())) as $section) {
            if ($section['title'] !== null) {
                $blocks[] = ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => $section['title']]];
            }

            foreach ($section['blocks'] as $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Boş başlıklı bölümün blokları bir öncekine (yoksa başlıksız girişe) katılır.
     *
     * @param  list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>  $sections
     * @return list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    private static function merged(array $sections): array
    {
        $titles = [];
        $blocks = [];

        foreach ($sections as $section) {
            $title = trim((string) $section['title']);

            if ($title === '' && $titles !== []) {
                $last = array_key_last($blocks);
                $blocks[$last] = [...$blocks[$last], ...$section['blocks']];

                continue;
            }

            $titles[] = $title === '' ? null : $title;
            $blocks[] = $section['blocks'];
        }

        $result = [];

        foreach ($titles as $index => $title) {
            $result[] = ['title' => $title, 'blocks' => $blocks[$index]];
        }

        return $result;
    }

    /**
     * @param  list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>  $sections
     * @return list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    private static function limited(array $sections): array
    {
        $untitled = count($sections) === 1 && $sections[0]['title'] === null;
        $result = [];

        foreach ($sections as $section) {
            $chunks = array_chunk($section['blocks'], self::MAX_SECTION_BLOCKS);

            if (count($chunks) <= 1) {
                $result[] = $section;

                continue;
            }

            foreach ($chunks as $index => $chunk) {
                $title = match (true) {
                    $untitled => 'Bölüm '.($index + 1),
                    $index === 0 => $section['title'],
                    default => ($section['title'] ?? 'Giriş').' ('.($index + 1).')',
                };

                $result[] = ['title' => $title, 'blocks' => $chunk];
            }
        }

        return $result;
    }

    /**
     * Bölüm (H2) başlıklarının metinleri.
     *
     * @return list<string>
     */
    public static function titles(PdfDraft $draft): array
    {
        $titles = [];

        foreach (self::blocks($draft) as $block) {
            if ($block['type'] === BlockType::Heading->value && ($block['data']['level'] ?? 2) === 2 && is_string($block['data']['text'] ?? null)) {
                $titles[] = $block['data']['text'];
            }
        }

        return $titles;
    }

    private static function hasSections(PdfDraft $draft): bool
    {
        return array_any($draft->blocksOfType(BlockType::Heading), fn (array $heading): bool => ($heading['data']['level'] ?? 2) === 2);
    }

    private static function promoteSubheadings(PdfDraft $draft): PdfDraft
    {
        $blocks = array_map(static function (array $block): array {
            if ($block['type'] === BlockType::Heading->value) {
                $block['data']['level'] = 2;
            }

            return $block;
        }, $draft->blocks);

        return new PdfDraft($draft->title, $blocks, $draft->pageCount, $draft->warnings);
    }
}
