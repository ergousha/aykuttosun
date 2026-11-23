<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use App\Domain\Text\TurkishSlugger;

/**
 * H2 başlıklarından içindekiler. Çapa kimlikleri başlık metninin Türkçe slug'ıdır; aynı başlık tekrar
 * ederse "-2", "-3" eklenir. Aynı bloklar her zaman aynı kimlikleri üretir (kalıcı bağlantılar bozulmaz).
 * BlockRenderer h2 kimliklerini buradan alır.
 */
final class TableOfContents
{
    public const string FALLBACK_ID = 'bolum';

    /**
     * @return list<TocEntry>
     */
    public static function fromBlocks(mixed $blocks): array
    {
        $entries = [];
        $used = [];

        foreach (BlockDocument::parse($blocks) as $index => $block) {
            if ($block->type !== BlockType::Heading || $block->headingLevel() !== 2) {
                continue;
            }

            $text = trim(InlineMarkup::plain($block->text()));

            if ($text === '') {
                continue;
            }

            $id = TurkishSlugger::unique(
                TurkishSlugger::slugify($text, self::FALLBACK_ID),
                static fn (string $candidate): bool => isset($used[$candidate]),
            );
            $used[$id] = true;

            $entries[] = new TocEntry($id, $text, $index);
        }

        return $entries;
    }
}
