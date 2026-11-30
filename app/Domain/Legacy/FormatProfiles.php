<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Blocks\BlockDocument;
use App\Domain\Blocks\BlockType;
use App\Domain\Text\ArabicDetector;

/**
 * Biçim özetleri (FormatProfile): eski kaynaktan (eski sitenin app.js'te çizdiği kurallarla) ve aktarılmış kayıttan
 * (veritabanındaki bloklar / şiir metni) ayrı ayrı. Eşlemenin iki ucu aynı ölçüyle sayılır:
 *
 *   eski makale/deneme gövdesi        hedef bloklar
 *   "## …" / "### …" paragrafı        heading 2 / 3
 *   Arap harfli paragraf              arabic
 *   diğer paragraf                    paragraph veya signature
 *   "[n]" göndermesi                  metindeki "[n]" (dipnot bloğu da sayılır)
 *
 *   eski risale bloğu (risaleler.js)  hedef bloklar
 *   h / q (+ s) / v                   heading 2 / quote (+ kaynak) / couplet
 *   "• " ile başlayan p               liste maddesi
 *   Arap harfli p / diğer p           arabic / paragraph veya signature
 *
 *   eski şiir gövdesi                 hedef şiir metni + imza
 *   boş satırla ayrılan kıta, satır   kıta (imza ayrı kıtadır), mısra
 */
final class FormatProfiles
{
    private const string FOOTNOTE_REF = '/\[\d{1,3}\]/u';

    public static function fromLegacyBody(string $body): FormatProfile
    {
        $counts = ['baslik2' => 0, 'baslik3' => 0, 'paragraf' => 0, 'arapca' => 0, 'dipnot' => 0];
        $texts = [];

        foreach (preg_split('/\n{2,}/', str_replace(["\r\n", "\r"], "\n", $body)) ?: [] as $paragraph) {
            $paragraph = trim($paragraph);

            if ($paragraph === '') {
                continue;
            }

            if (preg_match('/^(#{2,3}) (.*)$/s', $paragraph, $match) === 1) {
                $counts[strlen($match[1]) === 2 ? 'baslik2' : 'baslik3']++;
                $paragraph = trim($match[2]);
            } elseif (ArabicDetector::isArabic($paragraph)) {
                $counts['arapca']++;
            } else {
                $counts['paragraf']++;
            }

            $counts['dipnot'] += (int) preg_match_all(self::FOOTNOTE_REF, $paragraph);
            $texts[] = $paragraph;
        }

        return FormatProfile::make($counts, $texts);
    }

    /**
     * @param  list<array<array-key, mixed>>  $blocks  risaleler.js {t, x, s}
     */
    public static function fromRisaleBlocks(array $blocks): FormatProfile
    {
        $counts = ['baslik2' => 0, 'paragraf' => 0, 'arapca' => 0, 'alinti' => 0, 'kaynak' => 0, 'beyit' => 0, 'liste' => 0, 'dipnot' => 0];
        $texts = [];

        foreach ($blocks as $block) {
            $type = is_string($block['t'] ?? null) ? $block['t'] : 'p';
            $text = is_string($block['x'] ?? null) ? trim($block['x']) : '';
            $source = is_string($block['s'] ?? null) ? trim($block['s']) : '';

            if ($text === '') {
                continue;
            }

            match (true) {
                $type === 'h' => $counts['baslik2']++,
                $type === 'q' => $counts['alinti']++,
                $type === 'v' => $counts['beyit']++,
                preg_match('/^•\s*/u', $text) === 1 => $counts['liste']++,
                ArabicDetector::isArabic($text) => $counts['arapca']++,
                default => $counts['paragraf']++,
            };

            $text = (string) preg_replace('/^•\s*/u', '', $text);
            $counts['dipnot'] += (int) preg_match_all(self::FOOTNOTE_REF, $text);
            $texts[] = $text;

            if ($type === 'q' && $source !== '') {
                $counts['kaynak']++;
                $texts[] = $source;
            }
        }

        return FormatProfile::make($counts, $texts);
    }

    /**
     * Kayıtlı içerik blokları (makale, deneme, eser gövdesi).
     *
     * @param  bool  $withSections  eser: alıntı kaynağı, beyit, liste ölçülür; makale/denemede ara başlık (H3)
     */
    public static function fromBlocks(mixed $blocks, bool $withSections = false): FormatProfile
    {
        $counts = $withSections
            ? ['baslik2' => 0, 'paragraf' => 0, 'arapca' => 0, 'alinti' => 0, 'kaynak' => 0, 'beyit' => 0, 'liste' => 0, 'dipnot' => 0]
            : ['baslik2' => 0, 'baslik3' => 0, 'paragraf' => 0, 'arapca' => 0, 'dipnot' => 0];
        $texts = [];

        foreach (BlockDocument::parse($blocks) as $block) {
            $blockTexts = match ($block->type) {
                BlockType::List => $block->items(),
                BlockType::Quote => array_values(array_filter([$block->text(), $block->text('source')], static fn (string $text): bool => $text !== '')),
                BlockType::Signature => array_values(array_filter([$block->text('author'), $block->text('date')], static fn (string $text): bool => $text !== '')),
                BlockType::Footnote => ['['.$block->int('number').'] '.$block->text()],
                BlockType::Image => $block->text('caption') !== '' ? [$block->text('caption')] : [],
                default => [$block->text()],
            };

            $key = match ($block->type) {
                BlockType::Heading => $block->headingLevel() === 3 ? 'baslik3' : 'baslik2',
                BlockType::Arabic => 'arapca',
                BlockType::Quote => 'alinti',
                BlockType::Couplet => 'beyit',
                BlockType::List => 'liste',
                BlockType::Image => 'gorsel',
                BlockType::Paragraph, BlockType::Signature, BlockType::Footnote => 'paragraf',
            };
            $counts[$key] = ($counts[$key] ?? 0) + ($block->type === BlockType::List ? count($block->items()) : 1);

            if ($block->type === BlockType::Quote && $block->text('source') !== '') {
                $counts['kaynak'] = ($counts['kaynak'] ?? 0) + 1;
            }

            foreach ($blockTexts as $text) {
                $counts['dipnot'] += (int) preg_match_all(self::FOOTNOTE_REF, $text);
            }

            array_push($texts, ...$blockTexts);
        }

        return FormatProfile::make($counts, $texts);
    }

    public static function fromLegacyPoem(string $body): FormatProfile
    {
        return self::poem([str_replace(["\r\n", "\r"], "\n", $body)]);
    }

    public static function fromPoem(string $body, ?string $signature): FormatProfile
    {
        return self::poem(array_values(array_filter([$body, $signature], static fn (?string $part): bool => $part !== null && trim($part) !== '')));
    }

    /**
     * @param  list<string>  $parts  her parça boş satırla ayrılmış kıtalar içerir; parçalar birbirinden de ayrı kıtadır
     */
    private static function poem(array $parts): FormatProfile
    {
        $counts = ['kita' => 0, 'misra' => 0];
        $texts = [];

        foreach ($parts as $part) {
            $inStanza = false;

            foreach (explode("\n", $part) as $line) {
                $line = trim($line, " \t\u{00A0}\u{200B}\u{FEFF}");

                if ($line === '') {
                    $inStanza = false;

                    continue;
                }

                if (! $inStanza) {
                    $counts['kita']++;
                    $inStanza = true;
                }

                $counts['misra']++;
                $texts[] = $line;
            }
        }

        return FormatProfile::make($counts, $texts);
    }
}
