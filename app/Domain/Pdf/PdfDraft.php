<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use App\Domain\Blocks\BlockType;

/**
 * PDF'ten çıkarılan taslak (K-C0-09): başlık tahmini ve App\Domain\Blocks biçiminde bloklar
 * (Filament Builder durumu; modeldeki 'body' => 'array' kolonuna doğrudan yazılabilir).
 */
final readonly class PdfDraft
{
    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $blocks
     * @param  list<string>  $warnings  editöre gösterilecek Türkçe notlar (ör. yalnızca ilk N sayfa alındı)
     */
    public function __construct(
        public string $title,
        public array $blocks,
        public int $pageCount = 0,
        public array $warnings = [],
    ) {}

    /**
     * Blokların düz metni (özet, arama metni veya önizleme için).
     */
    public function plainText(): string
    {
        $parts = [];

        foreach ($this->blocks as $block) {
            $data = $block['data'];

            if ($block['type'] === BlockType::List->value) {
                $items = is_array($data['items'] ?? null) ? $data['items'] : [];
                $parts[] = implode("\n", array_filter($items, is_string(...)));

                continue;
            }

            $text = $data['text'] ?? '';
            $parts[] = is_string($text) ? $text : '';
        }

        return trim(implode("\n\n", array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    /**
     * Belirli türdeki bloklar (ör. bölümlere ayırmak için başlıklar).
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public function blocksOfType(BlockType $type): array
    {
        return array_values(array_filter($this->blocks, static fn (array $block): bool => $block['type'] === $type->value));
    }

    /**
     * H2 başlıklarına göre bölümler (C5 risaleler: bölümlü taslak). Başlıktan önceki bloklar başlıksız ilk
     * bölümdür (yoksa atlanır).
     *
     * @return list<array{title: string|null, blocks: list<array{type: string, data: array<string, mixed>}>}>
     */
    public function sections(): array
    {
        $sections = [];
        $current = ['title' => null, 'blocks' => []];

        foreach ($this->blocks as $block) {
            if ($block['type'] === BlockType::Heading->value && ($block['data']['level'] ?? 2) === 2) {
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
}
