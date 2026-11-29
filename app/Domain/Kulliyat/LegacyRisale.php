<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

/**
 * Eski sitedeki bir risale (LegacyRisaleler::parse()). Alan eşlemesi docs/kararlar.md K-C5-…'te:
 * no → series_number, slug → slug, title → title, subtitle → subtitle, blocks → body (içerik blokları),
 * img → kapak medyası (cover), pdf → PDF medyası (pdf).
 */
final readonly class LegacyRisale
{
    /**
     * @param  list<array{type: string, data: array<string, mixed>}>  $blocks
     */
    public function __construct(
        public int $number,
        public string $slug,
        public string $title,
        public string $subtitle,
        public array $blocks,
        public string $coverUrl,
        public string $pdfUrl,
        public int $legacyBlockCount = 0,
    ) {}
}
