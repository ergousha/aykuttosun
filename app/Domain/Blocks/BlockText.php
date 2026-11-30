<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Bloklardan düz metin: arama metni (searchableText), okuma süresi ve özet üretimi için.
 */
final class BlockText
{
    /**
     * Tüm blokların metni (başlıklar, Arapça metin ve dipnotlar dahil), paragraflar boş satırla ayrılır.
     */
    public static function plain(mixed $blocks): string
    {
        $parts = [];

        foreach (BlockDocument::parse($blocks) as $block) {
            $parts[] = match ($block->type) {
                BlockType::List => implode("\n", array_map(InlineMarkup::plain(...), $block->items())),
                BlockType::Quote => trim(InlineMarkup::plain($block->text())."\n".$block->text('source')),
                BlockType::Signature => trim($block->text('author')."\n".$block->text('date')),
                BlockType::Image => $block->text('caption'),
                default => InlineMarkup::plain($block->text()),
            };
        }

        return implode("\n\n", array_filter($parts, static fn (string $part): bool => $part !== ''));
    }

    /**
     * Okunan gövde metni: paragraf, liste, alıntı ve beyit. Özet bundan üretilir.
     */
    public static function prose(mixed $blocks): string
    {
        $parts = [];

        foreach (BlockDocument::parse($blocks) as $block) {
            $parts[] = match ($block->type) {
                BlockType::Paragraph, BlockType::Quote, BlockType::Couplet => InlineMarkup::plain($block->text()),
                BlockType::List => implode("\n", array_map(InlineMarkup::plain(...), $block->items())),
                default => '',
            };
        }

        return implode("\n\n", array_filter($parts, static fn (string $part): bool => $part !== ''));
    }
}
