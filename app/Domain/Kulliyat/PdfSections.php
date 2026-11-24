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
 */
final class PdfSections
{
    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function blocks(PdfDraft $draft): array
    {
        $source = self::hasSections($draft) ? $draft : self::promoteSubheadings($draft);
        $blocks = [];

        foreach ($source->sections() as $section) {
            $title = trim((string) $section['title']);

            if ($title !== '') {
                $blocks[] = ['type' => BlockType::Heading->value, 'data' => ['level' => 2, 'text' => $title]];
            }

            foreach ($section['blocks'] as $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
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
        foreach ($draft->blocksOfType(BlockType::Heading) as $heading) {
            if (($heading['data']['level'] ?? 2) === 2) {
                return true;
            }
        }

        return false;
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
