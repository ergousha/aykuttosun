<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use App\Domain\Text\ArabicDetector;

/**
 * Eski sitenin metin biçimlerini bloklara çevirir (veri aktarımı, TG-DB-12).
 *
 * fromBody(): makale/deneme gövdesi (assets/app.js paras()):
 *   - paragraflar boş satırla ayrılır
 *   - "## " → H2, "### " → H3
 *   - çoğunluğu Arap harfli paragraf → arabic
 *   - geri kalan → paragraph (satır içi **kalın** / *italik* olduğu gibi korunur; tamamı italik ilk
 *     paragraf BlockRenderer'da alt başlık olarak çizilir)
 *
 * fromRisaleBlocks(): assets/risaleler.js blokları ({t: h|p|q|v, x, s}, P.risale()):
 *   - h → H2, q → quote (s = kaynak), v → couplet
 *   - "• " ile başlayan ardışık paragraflar → madde işaretli liste
 *   - 40 karakterden kısa son paragraf → signature
 */
final class LegacyTextConverter
{
    public const int SIGNATURE_MAX_LENGTH = 40;

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function fromBody(string $body): array
    {
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $blocks = [];

        foreach (preg_split('/\n{2,}/', $body) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            $blocks[] = match (true) {
                str_starts_with($paragraph, '### ') => self::block(BlockType::Heading, ['level' => 3, 'text' => trim(substr($paragraph, 4))]),
                str_starts_with($paragraph, '## ') => self::block(BlockType::Heading, ['level' => 2, 'text' => trim(substr($paragraph, 3))]),
                ArabicDetector::isArabic($paragraph) => self::block(BlockType::Arabic, ['text' => $paragraph]),
                default => self::block(BlockType::Paragraph, ['text' => $paragraph]),
            };
        }

        return $blocks;
    }

    /**
     * @param  list<array<string, mixed>>  $legacyBlocks
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function fromRisaleBlocks(array $legacyBlocks): array
    {
        $blocks = [];
        /** @var list<string> $bullets */
        $bullets = [];
        $last = array_key_last($legacyBlocks);

        foreach ($legacyBlocks as $index => $legacy) {
            $type = is_string($legacy['t'] ?? null) ? $legacy['t'] : 'p';
            $text = is_string($legacy['x'] ?? null) ? trim($legacy['x']) : '';
            $source = is_string($legacy['s'] ?? null) ? trim($legacy['s']) : '';

            if ($text === '') {
                continue;
            }

            if ($type === 'p' && preg_match('/^•\s*/u', $text) === 1) {
                $bullets[] = (string) preg_replace('/^•\s*/u', '', $text);

                continue;
            }

            self::flushBullets($blocks, $bullets);

            $blocks[] = match ($type) {
                'h' => self::block(BlockType::Heading, ['level' => 2, 'text' => $text]),
                'q' => self::block(BlockType::Quote, ['text' => $text, 'source' => $source]),
                'v' => self::block(BlockType::Couplet, ['text' => $text]),
                default => $index === $last && mb_strlen($text) < self::SIGNATURE_MAX_LENGTH
                    ? self::block(BlockType::Signature, ['author' => $text, 'date' => ''])
                    : self::block(ArabicDetector::isArabic($text) ? BlockType::Arabic : BlockType::Paragraph, ['text' => $text]),
            };
        }

        self::flushBullets($blocks, $bullets);

        return $blocks;
    }

    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $blocks
     * @param  list<string>  $bullets
     */
    private static function flushBullets(array &$blocks, array &$bullets): void
    {
        if ($bullets !== []) {
            $blocks[] = self::block(BlockType::List, ['style' => 'unordered', 'items' => $bullets]);
            $bullets = [];
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, data: array<string, mixed>}
     */
    private static function block(BlockType $type, array $data): array
    {
        return ['type' => $type->value, 'data' => $data];
    }
}
