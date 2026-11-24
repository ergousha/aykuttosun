<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Dipnotları metindeki ilk gönderme sırasına göre 1'den başlayarak yeniden numaralar.
 *
 * Editör dipnot bloğuna bir numara verir ve metinde [n] ile gönderir. Gönderilen dipnotlar ilk
 * görülme sırasıyla, hiç gönderilmeyenler blok sırasıyla sona eklenir. Karşılığı olmayan [n] metin
 * olarak kalır. Aynı kapsamda aynı numaralı ikinci dipnot bloğu yok sayılır.
 *
 * Kapsam (K-CD-01): makale ve denemede belgenin tamamı tek kapsamdır. Bölüm bölüm düzenlenen eserde
 * ($sectionScoped) her H2 bölümü ayrı kapsamdır: [n] önce kendi bölümündeki n numaralı dipnota gider; bölümde
 * yoksa (ör. PDF'te sayfa altındaki dipnot sonraki bölüme düşmüştür) en yakın sonraki, sonra en yakın önceki
 * bölümdekine. Yayın numaraları eser boyunca tek sıradır; aynı numara iki bölümde iki ayrı dipnot olur.
 */
final class FootnoteNumberer
{
    public const string REFERENCE_PATTERN = '/\[(\d{1,3})\]/';

    /**
     * scopes: blok sırası → kapsam; map: kapsam → editörün verdiği numara → yayında görünen numara;
     * notes: yayın sırasıyla dipnotlar.
     *
     * @return array{scopes: array<int, int>, map: array<int, array<int, int>>, notes: list<array{number: int, original: int, text: string}>}
     */
    public static function number(mixed $blocks, bool $sectionScoped = false): array
    {
        $blocks = BlockDocument::parse($blocks);
        $scopes = self::scopes($blocks, $sectionScoped);

        /** @var list<array{original: int, text: string}> $notes */
        $notes = [];
        /** @var array<int, array<int, int>> $byScope kapsam → numara → $notes sırası */
        $byScope = [];

        foreach ($blocks as $index => $block) {
            if ($block->type === BlockType::Footnote) {
                $original = $block->int('number');
                $scope = $scopes[$index];

                if ($original > 0 && ! isset($byScope[$scope][$original]) && $block->text() !== '') {
                    $byScope[$scope][$original] = count($notes);
                    $notes[] = ['original' => $original, 'text' => $block->text()];
                }
            }
        }

        $lastScope = $scopes === [] ? 0 : max($scopes);
        $published = [];
        $map = [];

        foreach ($blocks as $index => $block) {
            $scope = $scopes[$index];

            foreach (self::referencingTexts($block) as $text) {
                preg_match_all(self::REFERENCE_PATTERN, $text, $matches);

                foreach ($matches[1] as $reference) {
                    $original = (int) $reference;
                    $note = self::resolve($byScope, $scope, $original, $lastScope);

                    if ($note !== null && ! isset($map[$scope][$original])) {
                        $map[$scope][$original] = $published[$note] ??= count($published) + 1;
                    }
                }
            }
        }

        foreach (array_keys($notes) as $note) {
            $published[$note] ??= count($published) + 1;
        }

        asort($published);
        $ordered = [];

        foreach ($published as $note => $number) {
            $ordered[] = ['number' => $number, 'original' => $notes[$note]['original'], 'text' => $notes[$note]['text']];
        }

        return ['scopes' => $scopes, 'map' => $map, 'notes' => $ordered];
    }

    /**
     * @param  list<Block>  $blocks
     * @return array<int, int> blok sırası → kapsam (bölümlü değilse hep 0)
     */
    public static function scopes(array $blocks, bool $sectionScoped): array
    {
        $scopes = [];
        $scope = 0;

        foreach ($blocks as $index => $block) {
            if ($sectionScoped && $block->type === BlockType::Heading && $block->headingLevel() === 2) {
                $scope++;
            }

            $scopes[$index] = $scope;
        }

        return $scopes;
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

    /**
     * @param  array<int, array<int, int>>  $byScope
     */
    private static function resolve(array $byScope, int $scope, int $original, int $lastScope): ?int
    {
        if (isset($byScope[$scope][$original])) {
            return $byScope[$scope][$original];
        }

        for ($next = $scope + 1; $next <= $lastScope; $next++) {
            if (isset($byScope[$next][$original])) {
                return $byScope[$next][$original];
            }
        }

        for ($previous = $scope - 1; $previous >= 0; $previous--) {
            if (isset($byScope[$previous][$original])) {
                return $byScope[$previous][$original];
            }
        }

        return null;
    }
}
