<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use Closure;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * PDF'ten satırları okur (saf PHP, smalot/pdfparser; harici komut yok, TG-ARC-01). Metin smalot'un
 * getText() çıktısından alınır (kelime aralıkları doğru); satırların konumu ve yazı boyutu getDataTm()'den
 * eşlenir. Sayılar uyuşmazsa satırlar konumsuz kalır ve taslak yalnızca metin kurallarıyla kurulur.
 *
 * Paylaşımlı barındırma sınırları (256 MB, 60 sn; K-C0-09): en fazla $maxBytes (varsayılan 20 MB,
 * config media.pdf_parse_max_bytes), en fazla $maxPages sayfa ve $maxSeconds süre; sınırı aşan sayfalar
 * atlanır ve PdfText::$truncated true olur. Görsel içerik bellekte tutulmaz.
 */
final readonly class PdfTextExtractor
{
    public const int DEFAULT_MAX_BYTES = 20 * 1024 * 1024;

    public const int DEFAULT_MAX_PAGES = 300;

    public const float DEFAULT_MAX_SECONDS = 35.0;

    /** Aynı satırda sayılan dikey sapma (PDF birimi). */
    private const float SAME_LINE = 0.5;

    /** @var Closure(): float */
    private Closure $clock;

    /**
     * @param  (Closure(): float)|null  $clock  saniye cinsinden şimdiki an (testlerde sahte)
     */
    public function __construct(
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxPages = self::DEFAULT_MAX_PAGES,
        private float $maxSeconds = self::DEFAULT_MAX_SECONDS,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
    }

    /**
     * @throws PdfDraftFailed
     */
    public function extract(string $path): PdfText
    {
        $size = is_file($path) ? filesize($path) : false;

        if ($size === false || $size === 0) {
            throw PdfDraftFailed::unreadable();
        }

        if ($size > $this->maxBytes) {
            throw PdfDraftFailed::tooLarge($this->maxBytes);
        }

        $head = (string) file_get_contents($path, false, null, 0, 1024);

        if (! str_contains($head, '%PDF-')) {
            throw PdfDraftFailed::unreadable();
        }

        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDataTmFontInfoHasToBeIncluded(true);

        try {
            $document = new Parser([], $config)->parseFile($path);
            $pages = $document->getPages();
            $details = $document->getDetails();
        } catch (Throwable $exception) {
            throw str_contains(strtolower($exception->getMessage()), 'secured') ? PdfDraftFailed::encrypted() : PdfDraftFailed::unreadable();
        }

        $started = ($this->clock)();
        $result = [];
        $truncated = count($pages) > $this->maxPages;

        foreach (array_slice(array_values($pages), 0, $this->maxPages) as $index => $page) {
            if ($index > 0 && ($this->clock)() - $started > $this->maxSeconds) {
                $truncated = true;

                break;
            }

            $result[] = $this->lines($page, $index + 1);
        }

        $title = $details['Title'] ?? null;

        return new PdfText($result, count($pages), is_string($title) ? $title : null, $truncated);
    }

    /**
     * @return list<PdfLine>
     */
    private function lines(Page $page, int $number): array
    {
        try {
            $texts = explode("\n", str_replace(["\r\n", "\r"], "\n", $page->getText()));
        } catch (Throwable) {
            return [];
        }

        try {
            $geometry = $this->geometry($page);
        } catch (Throwable) {
            $geometry = [];
        }

        $useGeometry = count($geometry) === count($texts);
        $lines = [];

        foreach ($texts as $index => $text) {
            $box = $useGeometry ? $geometry[$index] : null;
            $lines[] = new PdfLine($text, $number, $box['x'] ?? null, $box['y'] ?? null, $box['size'] ?? null);
        }

        return $lines;
    }

    /**
     * İçerik akışı sırasıyla satır konumları: dikey konum değişince yeni satır başlar (getText ile aynı kural).
     *
     * @return list<array{x: float, y: float, size: float}>
     */
    private function geometry(Page $page): array
    {
        $lines = [];
        $current = null;

        foreach ($page->getDataTm() as $row) {
            $matrix = is_array($row[0] ?? null) ? $row[0] : [];
            $x = (float) ($matrix[4] ?? 0);
            $y = (float) ($matrix[5] ?? 0);
            $size = abs((float) ($row[3] ?? 0)) * (abs((float) ($matrix[3] ?? 1)) ?: 1.0);

            if ($current === null || abs($y - $current['y']) > self::SAME_LINE) {
                if ($current !== null) {
                    $lines[] = $current;
                }

                $current = ['x' => $x, 'y' => $y, 'size' => $size];
            }
        }

        if ($current !== null) {
            $lines[] = $current;
        }

        return $lines;
    }
}
