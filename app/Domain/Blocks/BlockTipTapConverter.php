<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

use Closure;

/**
 * İçerik blokları (BlockDocument: list<array{type, data}>) ile Filament RichEditor'ün TipTap/ProseMirror JSON
 * belgesi arasında çift yönlü, kayıpsız dönüştürücü.
 *
 * Veritabanındaki JSON blok biçimi değişmez; panelde tek akışkan zengin metin editörü açılırken TipTap belgesine,
 * kaydedilirken yeniden doğrulanmış blok dizisine çevrilir. Yapıştırmadan gelebilecek izin dışı düğüm ve biçimler
 * (renk, bağlantı, tablo, betik vb.) kayıt sırasında temizlenip güvenli bloklara indirgenir (TG-APP-07, TG-SEC-08).
 */
final class BlockTipTapConverter
{
    public const string NODE_ARABIC = 'arabicBlock';

    public const string NODE_COUPLET = 'coupletBlock';

    public const string NODE_QUOTE = 'quoteBlock';

    public const string NODE_QUOTE_BODY = 'quoteBody';

    public const string NODE_QUOTE_SOURCE = 'quoteSource';

    public const string NODE_FOOTNOTE = 'footnoteBlock';

    public const string NODE_SIGNATURE = 'signatureBlock';

    public const string NODE_SIGNATURE_AUTHOR = 'signatureAuthor';

    public const string NODE_SIGNATURE_DATE = 'signatureDate';

    public const string NODE_IMAGE = 'imageBlock';

    public static function isTipTapDocument(mixed $value): bool
    {
        return is_array($value) && ($value['type'] ?? null) === 'doc';
    }

    /**
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function emptyDocument(): array
    {
        return [
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph'],
            ],
        ];
    }

    /**
     * Kayıtlı blokları TipTap belgesine çevirir. Zaten TipTap belgesi ise yapısını koruyarak döndürür.
     *
     * @param  (Closure(list<int>): array<int, BlockImage>)|null  $resolveImages
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function toTipTap(mixed $blocks, ?Closure $resolveImages = null): array
    {
        if (self::isTipTapDocument($blocks)) {
            /** @var array<string, mixed> $blocks */
            return self::normalizeDocument($blocks);
        }

        $parsed = BlockDocument::parse($blocks);
        $imageIds = BlockMediaResolver::mediaIds($parsed);
        $images = $imageIds === []
            ? []
            : ($resolveImages instanceof Closure
                ? $resolveImages($imageIds)
                : BlockMediaResolver::resolve($imageIds, readyOnly: false));

        $content = [];

        foreach ($parsed as $block) {
            $node = self::blockToNode($block, $images);

            if ($node !== null) {
                $content[] = $node;
            }
        }

        return $content === [] ? self::emptyDocument() : ['type' => 'doc', 'content' => $content];
    }

    /**
     * TipTap belgesini (veya doğrudan verilen blok listesini) kanonik blok dizisine çevirir.
     *
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    public static function fromTipTap(mixed $document): array
    {
        if (! self::isTipTapDocument($document)) {
            return self::canonicalizeBlocks($document);
        }

        /** @var array<string, mixed> $document */
        $nodes = is_array($document['content'] ?? null) ? $document['content'] : [];
        $blocks = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            /** @var array<string, mixed> $node */
            $converted = self::nodeToBlocks($node);

            foreach ($converted as $block) {
                $blocks[] = $block;
            }
        }

        return $blocks;
    }

    /**
     * Düz paragraf listesini (ör. biyografi paragrafları) yalnızca paragraflardan oluşan TipTap belgesine çevirir.
     *
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    public static function paragraphsToTipTap(mixed $paragraphs): array
    {
        if (self::isTipTapDocument($paragraphs)) {
            /** @var array<string, mixed> $paragraphs */
            return self::normalizeDocument($paragraphs);
        }

        $content = [];

        foreach (self::extractStringList($paragraphs) as $paragraph) {
            $content[] = self::paragraphNode(self::plainToInlineNodes($paragraph));
        }

        return $content === [] ? self::emptyDocument() : ['type' => 'doc', 'content' => $content];
    }

    /**
     * TipTap belgesinden (veya eski tekrarlayıcı / düz liste biçiminden) boş olmayan düz paragraf listesi çıkarır.
     *
     * @return list<string>
     */
    public static function paragraphsFromTipTap(mixed $document): array
    {
        if (! self::isTipTapDocument($document)) {
            return self::extractStringList($document);
        }

        /** @var array<string, mixed> $document */
        $nodes = is_array($document['content'] ?? null) ? $document['content'] : [];
        $paragraphs = [];

        foreach ($nodes as $node) {
            if (! is_array($node)) {
                continue;
            }

            /** @var array<string, mixed> $node */
            $collected = self::collectPlainParagraphs($node);

            foreach ($collected as $text) {
                if ($text !== '') {
                    $paragraphs[] = $text;
                }
            }
        }

        return $paragraphs;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array{type: 'doc', content: list<array<string, mixed>>}
     */
    private static function normalizeDocument(array $document): array
    {
        $rawContent = $document['content'] ?? [];

        if (! is_array($rawContent)) {
            return self::emptyDocument();
        }

        $content = array_values(array_filter($rawContent, is_array(...)));

        if ($content === []) {
            return self::emptyDocument();
        }

        /** @var list<array<string, mixed>> $content */
        return ['type' => 'doc', 'content' => $content];
    }

    /**
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function canonicalizeBlocks(mixed $blocks): array
    {
        $result = [];

        foreach (BlockDocument::parse($blocks) as $block) {
            $data = match ($block->type) {
                BlockType::Heading => $block->text() !== '' ? ['level' => $block->headingLevel(), 'text' => $block->text()] : null,
                BlockType::Paragraph, BlockType::Arabic, BlockType::Couplet => $block->text() !== '' ? ['text' => $block->text()] : null,
                BlockType::List => $block->items() !== [] ? ['style' => $block->isOrderedList() ? 'ordered' : 'unordered', 'items' => $block->items()] : null,
                BlockType::Quote => $block->text() !== '' ? ['text' => $block->text(), 'source' => $block->text('source')] : null,
                BlockType::Footnote => $block->text() !== '' ? ['number' => self::clampFootnoteNumber($block->int('number', 1)), 'text' => $block->text()] : null,
                BlockType::Signature => ($block->text('author') !== '' || $block->text('date') !== '')
                    ? ['author' => $block->text('author'), 'date' => $block->text('date')]
                    : null,
                BlockType::Image => $block->int('media_id') > 0
                    ? [
                        'media_id' => $block->int('media_id'),
                        'caption' => $block->text('caption'),
                        'alt' => $block->text('alt'),
                    ]
                    : null,
            };

            if ($data !== null) {
                $result[] = ['type' => $block->type->value, 'data' => $data];
            }
        }

        return $result;
    }

    /**
     * @param  array<int, BlockImage>  $images
     * @return array<string, mixed>|null
     */
    private static function blockToNode(Block $block, array $images = []): ?array
    {
        return match ($block->type) {
            BlockType::Heading => $block->text() === '' ? null : self::nodeWithContent(
                'heading',
                self::inlineMarkupToNodes($block->text()),
                ['level' => $block->headingLevel()],
            ),
            BlockType::Paragraph => $block->text() === '' ? null : self::paragraphNode(self::inlineMarkupToNodes($block->text())),
            BlockType::List => self::listToNode($block),
            BlockType::Arabic => $block->text() === '' ? null : self::nodeWithContent(
                self::NODE_ARABIC,
                self::plainToInlineNodes($block->text()),
            ),
            BlockType::Couplet => $block->text() === '' ? null : self::nodeWithContent(
                self::NODE_COUPLET,
                self::plainToInlineNodes($block->text()),
            ),
            BlockType::Quote => self::quoteToNode($block),
            BlockType::Footnote => self::footnoteToNode($block),
            BlockType::Signature => self::signatureToNode($block),
            BlockType::Image => self::imageToNode($block, $images),
        };
    }

    /**
     * @param  array<int, BlockImage>  $images
     * @return array<string, mixed>|null
     */
    private static function imageToNode(Block $block, array $images): ?array
    {
        $mediaId = $block->int('media_id');

        if ($mediaId <= 0) {
            return null;
        }

        $image = $images[$mediaId] ?? null;

        return [
            'type' => self::NODE_IMAGE,
            'attrs' => [
                'mediaId' => $mediaId,
                'caption' => $block->text('caption'),
                'alt' => $block->text('alt'),
                'src' => $image instanceof BlockImage ? $image->previewUrl() : '',
                'label' => $image instanceof BlockImage ? $image->label : '',
                'mediaAlt' => $image instanceof BlockImage ? $image->alt : '',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function listToNode(Block $block): ?array
    {
        $items = $block->items();

        if ($items === []) {
            return null;
        }

        $listItems = [];

        foreach ($items as $item) {
            $listItems[] = [
                'type' => 'listItem',
                'content' => [self::paragraphNode(self::inlineMarkupToNodes($item))],
            ];
        }

        return [
            'type' => $block->isOrderedList() ? 'orderedList' : 'bulletList',
            'content' => $listItems,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function quoteToNode(Block $block): ?array
    {
        $text = $block->text();

        if ($text === '') {
            return null;
        }

        $source = $block->text('source');

        return [
            'type' => self::NODE_QUOTE,
            'content' => [
                self::nodeWithContent(self::NODE_QUOTE_BODY, self::inlineMarkupToNodes($text)),
                self::nodeWithContent(self::NODE_QUOTE_SOURCE, self::plainTextNodes($source)),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function footnoteToNode(Block $block): ?array
    {
        $text = $block->text();

        if ($text === '') {
            return null;
        }

        return self::nodeWithContent(
            self::NODE_FOOTNOTE,
            self::inlineMarkupToNodes($text),
            ['number' => self::clampFootnoteNumber($block->int('number', 1))],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function signatureToNode(Block $block): ?array
    {
        $author = $block->text('author');
        $date = $block->text('date');

        if ($author === '' && $date === '') {
            return null;
        }

        return [
            'type' => self::NODE_SIGNATURE,
            'content' => [
                self::nodeWithContent(self::NODE_SIGNATURE_AUTHOR, self::plainTextNodes($author)),
                self::nodeWithContent(self::NODE_SIGNATURE_DATE, self::plainTextNodes($date)),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function nodeToBlocks(array $node): array
    {
        $type = is_string($node['type'] ?? null) ? $node['type'] : '';

        return match ($type) {
            'heading' => self::headingFromNode($node),
            'paragraph' => self::paragraphFromNode($node),
            'bulletList' => self::listFromNode($node, ordered: false),
            'orderedList' => self::listFromNode($node, ordered: true),
            self::NODE_ARABIC => self::plainBlockFromNode($node, BlockType::Arabic),
            self::NODE_COUPLET => self::plainBlockFromNode($node, BlockType::Couplet),
            self::NODE_QUOTE => self::quoteFromNode($node),
            self::NODE_FOOTNOTE => self::footnoteFromNode($node),
            self::NODE_SIGNATURE => self::signatureFromNode($node),
            self::NODE_IMAGE => self::imageFromNode($node),
            'blockquote' => self::blockquoteFromNode($node),
            default => self::fallbackFromNode($node),
        };
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function imageFromNode(array $node): array
    {
        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $rawId = $attrs['mediaId'] ?? $attrs['media_id'] ?? null;
        $mediaId = is_numeric($rawId) ? (int) $rawId : 0;

        if ($mediaId <= 0) {
            return [];
        }

        $caption = is_scalar($attrs['caption'] ?? null)
            ? trim(str_replace(["\r\n", "\r"], "\n", (string) $attrs['caption']))
            : '';
        $alt = is_scalar($attrs['alt'] ?? null)
            ? trim(str_replace(["\r\n", "\r"], "\n", (string) $attrs['alt']))
            : '';

        return [[
            'type' => BlockType::Image->value,
            'data' => [
                'media_id' => $mediaId,
                'caption' => $caption,
                'alt' => $alt,
            ],
        ]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function headingFromNode(array $node): array
    {
        $text = self::serializeInline($node['content'] ?? []);

        if ($text === '') {
            return [];
        }

        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $rawLevel = is_numeric($attrs['level'] ?? null) ? (int) $attrs['level'] : 2;
        $level = $rawLevel >= 3 ? 3 : 2;

        return [['type' => BlockType::Heading->value, 'data' => ['level' => $level, 'text' => $text]]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function paragraphFromNode(array $node): array
    {
        $text = self::serializeInline($node['content'] ?? []);

        return $text === '' ? [] : [['type' => BlockType::Paragraph->value, 'data' => ['text' => $text]]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function listFromNode(array $node, bool $ordered): array
    {
        $items = self::collectListItems($node['content'] ?? []);

        if ($items === []) {
            return [];
        }

        return [[
            'type' => BlockType::List->value,
            'data' => [
                'style' => $ordered ? 'ordered' : 'unordered',
                'items' => $items,
            ],
        ]];
    }

    /**
     * @return list<string>
     */
    private static function collectListItems(mixed $children): array
    {
        if (! is_array($children)) {
            return [];
        }

        $items = [];

        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }

            $childType = is_string($child['type'] ?? null) ? $child['type'] : '';

            if ($childType === 'listItem') {
                $parts = [];
                $nested = [];

                foreach (is_array($child['content'] ?? null) ? $child['content'] : [] as $itemChild) {
                    if (! is_array($itemChild)) {
                        continue;
                    }

                    $itemChildType = is_string($itemChild['type'] ?? null) ? $itemChild['type'] : '';

                    if ($itemChildType === 'bulletList' || $itemChildType === 'orderedList') {
                        $nested = [...$nested, ...self::collectListItems($itemChild['content'] ?? [])];

                        continue;
                    }

                    $serialized = self::serializeInline($itemChild['content'] ?? []);

                    if ($serialized !== '') {
                        $parts[] = $serialized;
                    }
                }

                $combined = trim(implode("\n", $parts));

                if ($combined !== '') {
                    $items[] = $combined;
                }

                foreach ($nested as $nestedItem) {
                    $items[] = $nestedItem;
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function plainBlockFromNode(array $node, BlockType $blockType): array
    {
        $text = self::serializePlain($node['content'] ?? []);

        return $text === '' ? [] : [['type' => $blockType->value, 'data' => ['text' => $text]]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function quoteFromNode(array $node): array
    {
        $body = '';
        $source = '';

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                continue;
            }

            if ($child['type'] === self::NODE_QUOTE_BODY) {
                $body = self::serializeInline($child['content'] ?? []);
            } elseif ($child['type'] === self::NODE_QUOTE_SOURCE) {
                $source = self::serializePlain($child['content'] ?? []);
            }
        }

        if ($body === '') {
            return [];
        }

        return [['type' => BlockType::Quote->value, 'data' => ['text' => $body, 'source' => $source]]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function blockquoteFromNode(array $node): array
    {
        $parts = [];

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child)) {
                continue;
            }

            $serialized = self::serializeInline($child['content'] ?? []);

            if ($serialized !== '') {
                $parts[] = $serialized;
            }
        }

        $text = trim(implode("\n", $parts));

        return $text === '' ? [] : [['type' => BlockType::Quote->value, 'data' => ['text' => $text, 'source' => '']]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function footnoteFromNode(array $node): array
    {
        $text = self::serializeInline($node['content'] ?? []);

        if ($text === '') {
            return [];
        }

        $attrs = is_array($node['attrs'] ?? null) ? $node['attrs'] : [];
        $number = self::clampFootnoteNumber(is_numeric($attrs['number'] ?? null) ? (int) $attrs['number'] : 1);

        return [['type' => BlockType::Footnote->value, 'data' => ['number' => $number, 'text' => $text]]];
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function signatureFromNode(array $node): array
    {
        $author = '';
        $date = '';

        foreach (is_array($node['content'] ?? null) ? $node['content'] : [] as $child) {
            if (! is_array($child) || ! is_string($child['type'] ?? null)) {
                continue;
            }

            if ($child['type'] === self::NODE_SIGNATURE_AUTHOR) {
                $author = self::serializePlain($child['content'] ?? []);
            } elseif ($child['type'] === self::NODE_SIGNATURE_DATE) {
                $date = self::serializePlain($child['content'] ?? []);
            }
        }

        if ($author === '' && $date === '') {
            return [];
        }

        return [['type' => BlockType::Signature->value, 'data' => ['author' => $author, 'date' => $date]]];
    }

    /**
     * Yapıştırmadan gelebilecek izin dışı blok düğümlerini (ör. codeBlock, table, details) güvenli paragraflara indirger.
     *
     * @param  array<string, mixed>  $node
     * @return list<array{type: string, data: array<string, mixed>}>
     */
    private static function fallbackFromNode(array $node): array
    {
        $paragraphs = self::collectPlainParagraphs($node);
        $blocks = [];

        foreach ($paragraphs as $paragraph) {
            if ($paragraph !== '') {
                $blocks[] = ['type' => BlockType::Paragraph->value, 'data' => ['text' => $paragraph]];
            }
        }

        return $blocks;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private static function collectPlainParagraphs(array $node): array
    {
        $children = $node['content'] ?? null;

        if (! is_array($children)) {
            $text = is_string($node['text'] ?? null) ? trim($node['text']) : '';

            return $text === '' ? [] : [$text];
        }

        $hasBlockChild = false;

        foreach ($children as $child) {
            if (is_array($child) && ! in_array($child['type'] ?? null, ['text', 'hardBreak'], true)) {
                $hasBlockChild = true;
                break;
            }
        }

        if (! $hasBlockChild) {
            $text = self::serializePlain($children);

            return $text === '' ? [] : [$text];
        }

        $paragraphs = [];

        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }

            /** @var array<string, mixed> $child */
            $collected = self::collectPlainParagraphs($child);

            foreach ($collected as $paragraph) {
                $paragraphs[] = $paragraph;
            }
        }

        return $paragraphs;
    }

    /**
     * InlineMarkup (**kalın**, *italik*, ***kalın+italik*** ve \n) metnini TipTap satır içi düğümlerine çevirir.
     *
     * @return list<array<string, mixed>>
     */
    public static function inlineMarkupToNodes(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $nodes = [];

        foreach ($lines as $lineIndex => $line) {
            if ($lineIndex > 0) {
                $nodes[] = ['type' => 'hardBreak'];
            }

            foreach (self::parseInlineLine($line) as $node) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function parseInlineLine(string $line): array
    {
        if ($line === '') {
            return [];
        }

        $pattern = '/\*\*\*([^*]+?)\*\*\*|\*\*([^*]+?)\*\*|(?<!\*)\*([^*\s](?:[^*]*?[^*\s])?)\*(?!\*)/u';
        $nodes = [];
        $offset = 0;

        if (preg_match_all($pattern, $line, $matches, PREG_OFFSET_CAPTURE) > 0) {
            foreach ($matches[0] as $index => $fullMatch) {
                $matchOffset = $fullMatch[1];

                if ($matchOffset > $offset) {
                    $nodes[] = ['type' => 'text', 'text' => substr($line, $offset, $matchOffset - $offset)];
                }

                if ($matches[1][$index][1] !== -1) {
                    $nodes[] = [
                        'type' => 'text',
                        'text' => $matches[1][$index][0],
                        'marks' => [['type' => 'bold'], ['type' => 'italic']],
                    ];
                } elseif ($matches[2][$index][1] !== -1) {
                    $nodes[] = [
                        'type' => 'text',
                        'text' => $matches[2][$index][0],
                        'marks' => [['type' => 'bold']],
                    ];
                } elseif ($matches[3][$index][1] !== -1) {
                    $nodes[] = [
                        'type' => 'text',
                        'text' => $matches[3][$index][0],
                        'marks' => [['type' => 'italic']],
                    ];
                }

                $offset = $matchOffset + strlen($fullMatch[0]);
            }
        }

        if ($offset < strlen($line)) {
            $nodes[] = ['type' => 'text', 'text' => substr($line, $offset)];
        }

        return $nodes;
    }

    /**
     * Satır sonlarını hardBreak düğümüne çevirerek düz metin düğümleri üretir (biçim işaretleri yok).
     *
     * @return list<array<string, mixed>>
     */
    private static function plainToInlineNodes(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $text));
        $nodes = [];

        foreach ($lines as $index => $line) {
            if ($index > 0) {
                $nodes[] = ['type' => 'hardBreak'];
            }

            if ($line !== '') {
                $nodes[] = ['type' => 'text', 'text' => $line];
            }
        }

        return $nodes;
    }

    /**
     * Tek satırlık düz metin düğümü listesi (kaynak, yazar, tarih gibi hardBreak içermeyen düğümler için).
     *
     * @return list<array<string, mixed>>
     */
    private static function plainTextNodes(string $text): array
    {
        return $text === '' ? [] : [['type' => 'text', 'text' => $text]];
    }

    /**
     * TipTap satır içi düğümlerini InlineMarkup (**kalın**, *italik*) metnine çevirir.
     * İzin dışı işaretler (bağlantı, renk, altı çizili vb.) atılır; yalnızca bold ve italic korunur.
     */
    private static function serializeInline(mixed $children): string
    {
        if (! is_array($children)) {
            return '';
        }

        /** @var list<array{type: 'break'}|array{type: 'text', text: string, bold: bool, italic: bool}> $runs */
        $runs = [];

        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }

            $childType = is_string($child['type'] ?? null) ? $child['type'] : '';

            if ($childType === 'hardBreak') {
                $runs[] = ['type' => 'break'];

                continue;
            }

            if ($childType !== 'text' || ! is_string($child['text'] ?? null) || $child['text'] === '') {
                continue;
            }

            $bold = false;
            $italic = false;

            foreach (is_array($child['marks'] ?? null) ? $child['marks'] : [] as $mark) {
                if (! is_array($mark) || ! is_string($mark['type'] ?? null)) {
                    continue;
                }

                if ($mark['type'] === 'bold') {
                    $bold = true;
                } elseif ($mark['type'] === 'italic') {
                    $italic = true;
                }
            }

            $lastIndex = count($runs) - 1;

            if (
                $lastIndex >= 0
                && $runs[$lastIndex]['type'] === 'text'
                && $runs[$lastIndex]['bold'] === $bold
                && $runs[$lastIndex]['italic'] === $italic
            ) {
                $runs[$lastIndex]['text'] .= $child['text'];
            } else {
                $runs[] = ['type' => 'text', 'text' => $child['text'], 'bold' => $bold, 'italic' => $italic];
            }
        }

        $output = '';

        foreach ($runs as $run) {
            if ($run['type'] === 'break') {
                $output .= "\n";

                continue;
            }

            $output .= self::wrapMarks($run['text'], $run['bold'], $run['italic']);
        }

        return trim(str_replace(["\r\n", "\r"], "\n", $output));
    }

    /**
     * Başındaki ve sonundaki boşlukları işaretleyicinin dışına çıkarır ki InlineMarkup düzenli ifadesi
     * (*metin* için başta boşluk kabul etmez) her zaman temiz HTML üretsin.
     */
    private static function wrapMarks(string $text, bool $bold, bool $italic): string
    {
        if (! $bold && ! $italic) {
            return $text;
        }

        $marker = match (true) {
            $bold && $italic => '***',
            $bold => '**',
            default => '*',
        };

        if (preg_match('/^(\s*)(.*?)(\s*)$/us', $text, $match) !== 1 || $match[2] === '') {
            return $text;
        }

        return $match[1].$marker.$match[2].$marker.$match[3];
    }

    /**
     * Biçim işaretlerini yok sayarak yalnızca düz metni ve satır sonlarını çıkarır.
     */
    private static function serializePlain(mixed $children): string
    {
        if (! is_array($children)) {
            return '';
        }

        $output = '';

        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }

            $childType = is_string($child['type'] ?? null) ? $child['type'] : '';

            if ($childType === 'hardBreak') {
                $output .= "\n";
            } elseif ($childType === 'text' && is_string($child['text'] ?? null)) {
                $output .= $child['text'];
            }
        }

        return trim(str_replace(["\r\n", "\r"], "\n", $output));
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @return array<string, mixed>
     */
    private static function paragraphNode(array $content): array
    {
        return self::nodeWithContent('paragraph', $content);
    }

    /**
     * @param  list<array<string, mixed>>  $content
     * @param  array<string, mixed>  $attrs
     * @return array<string, mixed>
     */
    private static function nodeWithContent(string $type, array $content, array $attrs = []): array
    {
        $node = ['type' => $type];

        if ($attrs !== []) {
            $node['attrs'] = $attrs;
        }

        if ($content !== []) {
            $node['content'] = $content;
        }

        return $node;
    }

    private static function clampFootnoteNumber(int $number): int
    {
        return max(1, min(999, $number));
    }

    /**
     * @return list<string>
     */
    private static function extractStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $lines = [];

        foreach ($items as $item) {
            if (is_array($item) && count($item) === 1) {
                $item = reset($item);
            }

            if (is_scalar($item)) {
                $trimmed = trim(str_replace(["\r\n", "\r"], "\n", (string) $item));

                if ($trimmed !== '') {
                    $lines[] = $trimmed;
                }
            }
        }

        return $lines;
    }
}
