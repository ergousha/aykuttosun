<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Dipnotları metindeki ilk gönderme sırasına göre 1'den başlayarak yeniden numaralar.
 *
 * Editör dipnot bloğuna bir numara verir ve metinde [n] ile gönderir. Gönderilen dipnotlar ilk
 * görülme sırasıyla, hiç gönderilmeyenler blok sırasıyla sona eklenir. Karşılığı olmayan [n] metin
 * olarak kalır. Aynı numaralı ikinci dipnot bloğu yok sayılır.
 */
final class FootnoteNumberer
{
    public const string REFERENCE_PATTERN = '/\[(\d{1,3})\]/';

    /**
     * map: editörün verdiği numara → yayında görünen numara; notes: yayın sırasıyla dipnotlar.
     *
     * @return array{map: array<int, int>, notes: list<array{number: int, original: int, text: string}>}
     */
    public static function number(mixed $blocks): array
    {
        $blocks = BlockDocument::parse($blocks);
        $texts = [];

        foreach ($blocks as $block) {
            if ($block->type === BlockType::Footnote) {
                $original = $block->int('number');

                if ($original > 0 && ! isset($texts[$original]) && $block->text() !== '') {
                    $texts[$original] = $block->text();
                }
            }
        }

        $map = [];

        foreach ($blocks as $block) {
            foreach (self::referencingTexts($block) as $text) {
                preg_match_all(self::REFERENCE_PATTERN, $text, $matches);

                foreach ($matches[1] as $reference) {
                    $original = (int) $reference;

                    if (isset($texts[$original]) && ! isset($map[$original])) {
                        $map[$original] = count($map) + 1;
                    }
                }
            }
        }

        foreach (array_keys($texts) as $original) {
            $map[$original] ??= count($map) + 1;
        }

        $notes = [];

        foreach ($map as $original => $number) {
            $notes[] = ['number' => $number, 'original' => $original, 'text' => $texts[$original]];
        }

        return ['map' => $map, 'notes' => $notes];
    }

    /**
     * @return list<string> dipnot göndermesi içerebilen metinler
     */
    public static function referencingTexts(Block $block): array
    {
        return match ($block->type) {
            BlockType::Paragraph, BlockType::Heading, BlockType::Quote => [$block->text()],
            BlockType::List => $block->items(),
            default => [],
        };
    }
}
