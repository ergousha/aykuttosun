<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use App\Domain\Blocks\BlockType;
use App\Domain\Text\ArabicDetector;

/**
 * PDF satırlarından içerik blokları kurar (K-C0-09). Saf PHP; PdfTextExtractor'ın çıktısıyla veya elle
 * kurulan satırlarla (testler) çalışır. Kurallar sezgiseldir; sonuç her zaman TASLAKTIR ve editör gözden geçirir.
 *
 * 1. Sayfa üst/alt bilgileri: sayfaların en az yarısında (rakamlar yok sayılarak) tekrarlanan kısa satırlar ve
 *    yalnızca sayfa numarası olan satırlar atılır.
 * 2. Aynı görsel satırdaki parçalar (üst simge dipnot işareti dahil) birleşir; küçük puntolu üst simge rakam
 *    "[n]" olur. Metindeki "[n]" işaretleri korunur.
 * 3. Başlık tahmini: ilk sayfanın başındaki iri puntolu satırlar, yoksa ilk kısa satır, yoksa belge bilgisi,
 *    yoksa verilen yedek ad.
 * 4. Ara başlık (H2/H3): gövdeden iri punto; "1." / "1.2" / "IV." numaralı; TAMAMI BÜYÜK HARF; "Giriş", "Sonuç"
 *    gibi bilinen sözcükler; konumsuz metinde paragraf sınırında, kısa, noktalamasız ve büyük harfle devam eden
 *    satır. Belgenin son satırı başlık sayılmaz.
 * 5. Paragraflar: sert satır sonları birleşir, satır sonu kısa çizgisi küçük harfle devam ediyorsa kaldırılır.
 *    Paragraf sınırı: boş satır, büyük satır aralığı, ilk satır girintisi veya noktalamayla biten kısa satır.
 * 6. Liste: "•", "-", "–", "*" ile veya "1)" / numaralı (başlık değilse) başlayan satırlar; konumlu metinde
 *    madde işareti kaybolmuş, girintili kısa satırlar.
 * 7. Dipnot: "[n] metin" ile (veya küçük puntoda "n metin") başlayan satırlar.
 * 8. Çoğunluğu Arap harfli paragraf arabic bloğu olur.
 */
final class PdfDraftBuilder
{
    public const string UNTITLED = 'Adsız taslak';

    public const int HEADING_MAX_LENGTH = 90;

    /** @var list<string> */
    private const array HEADING_WORDS = [
        'giriş', 'sonuç', 'önsöz', 'ön söz', 'takdim', 'mukaddime', 'başlangıç', 'sonsöz', 'son söz', 'kaynakça',
        'kaynaklar', 'bibliyografya', 'özet', 'içindekiler', 'dipnotlar', 'notlar', 'ekler', 'hâtime', 'hatime',
        'netice', 'değerlendirme', 'sunuş',
    ];

    private const string TERMINAL = '/[.!?…:;"”»)\]]$/u';

    private const string BULLET = '/^[•·▪◦‣●○■□\-–—*]\s+(.+)$/u';

    private const string ORDERED = '/^(\d{1,2})[.)]\s+(.+)$/u';

    private const string NUMBERED_HEADING = '/^(?:\d+(?:\.\d+)*\.?|[IVXLCDM]+\.)\s+\p{L}/u';

    private const string FOOTNOTE = '/^\[(\d{1,3})\]\s+(.+)$/u';

    private const string PAGE_NUMBER = '/^(?:(?:sayfa|s\.)\s*)?[-–—]?\s*\d{1,4}\s*(?:[-–—]\s*)?(?:(?:\/|of|\/ )\s*\d{1,4})?$/iu';

    private float $bodySize = 0.0;

    private float $lineGap = 0.0;

    private float $leftMargin = 0.0;

    private int $typicalLength = 60;

    /** @var list<float> iri puntolu başlık boyutları, büyükten küçüğe */
    private array $headingSizes = [];

    /** @var list<array{type: string, data: array<string, mixed>}> */
    private array $blocks = [];

    /** @var list<PdfLine> */
    private array $paragraph = [];

    /** @var array{style: string, items: list<string>}|null */
    private ?array $list = null;

    /** @var array{number: int, text: string}|null */
    private ?array $footnote = null;

    public function build(PdfText $text, ?string $fallbackTitle = null): PdfDraft
    {
        $this->reset();

        $pages = $this->dropRunningLines($text->pages);
        $lines = $this->joinVisualLines($pages);
        $this->measure($lines);

        [$title, $lines] = $this->extractTitle($lines, $text->title, $fallbackTitle);
        $this->measureHeadings($lines);

        $this->assemble($lines);

        $warnings = [];

        if ($text->truncated) {
            $warnings[] = 'Belge uzun olduğu için yalnızca ilk '.count($text->pages).' sayfa aktarıldı ('.$text->pageCount.' sayfadan); kalanını elle ekleyin.';
        }

        return new PdfDraft($title, $this->blocks, $text->pageCount, $warnings);
    }

    private function reset(): void
    {
        $this->bodySize = 0.0;
        $this->lineGap = 0.0;
        $this->leftMargin = 0.0;
        $this->typicalLength = 60;
        $this->headingSizes = [];
        $this->blocks = [];
        $this->paragraph = [];
        $this->list = null;
        $this->footnote = null;
    }

    // --- 1. Üst/alt bilgi ve sayfa numaraları ---------------------------------------------------------------

    /**
     * @param  list<list<PdfLine>>  $pages
     * @return list<list<PdfLine>>
     */
    private function dropRunningLines(array $pages): array
    {
        $pages = array_map(fn (array $lines): array => array_map(fn (PdfLine $line): PdfLine => $line->withText($this->clean($line->text)), $lines), $pages);
        $repeated = [];

        if (count($pages) >= 2) {
            $seen = [];

            foreach ($pages as $lines) {
                $keys = [];

                foreach ($lines as $line) {
                    $key = self::runningKey($line->text);

                    if ($key !== null) {
                        $keys[$key] = true;
                    }
                }

                foreach (array_keys($keys) as $key) {
                    $seen[$key] = ($seen[$key] ?? 0) + 1;
                }
            }

            $threshold = max(2, (int) ceil(count($pages) / 2));
            $repeated = array_filter($seen, static fn (int $count): bool => $count >= $threshold);
        }

        $result = [];

        foreach ($pages as $lines) {
            $result[] = array_values(array_filter($lines, static function (PdfLine $line) use ($repeated): bool {
                $key = self::runningKey($line->text);

                return $key === null || ! isset($repeated[$key]);
            }));
        }

        return $result;
    }

    private static function runningKey(string $text): ?string
    {
        $text = trim($text);

        if ($text === '' || mb_strlen($text) > 100) {
            return null;
        }

        return mb_strtolower((string) preg_replace('/\d+/u', '#', $text));
    }

    private function clean(string $text): string
    {
        $text = (string) preg_replace('/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{205F}\x{3000}\t]/u', ' ', $text);
        $text = (string) preg_replace('/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}\x{200B}\x{FEFF}]/u', '', $text);
        // Satır içindeki yumuşak kısa çizgi görünmez; satır sonundaki birleştirmede ele alınır.
        $text = (string) preg_replace('/\x{00AD}(?!\s*$)/u', '', $text);
        $leading = str_starts_with($text, ' ') ? ' ' : '';

        return $leading.trim((string) preg_replace('/ {2,}/', ' ', $text));
    }

    // --- 2. Aynı görsel satırdaki parçalar ------------------------------------------------------------------

    /**
     * @param  list<list<PdfLine>>  $pages
     * @return list<PdfLine|null> null: boş satır (kesin paragraf sınırı)
     */
    private function joinVisualLines(array $pages): array
    {
        $result = [];

        foreach ($pages as $lines) {
            /** @var PdfLine|null $previous */
            $previous = null;

            foreach ($lines as $line) {
                $text = $line->text;

                if (trim($text) === '') {
                    if ($previous !== null) {
                        $result[] = $previous;
                    }

                    $result[] = null;
                    $previous = null;

                    continue;
                }

                if ($previous !== null && $this->sameVisualLine($previous, $line)) {
                    $previous = $previous->withText($this->appendSegment($previous, $line));

                    continue;
                }

                if ($previous !== null && preg_match('/^\[\d{1,3}\]$/u', trim($text)) === 1 && ! $line->hasGeometry()) {
                    $previous = $previous->withText(rtrim($previous->text).trim($text));

                    continue;
                }

                if ($previous !== null && str_starts_with($text, ' ') && ! $line->hasGeometry() && preg_match('/\]$/u', $previous->text) === 1) {
                    $previous = $previous->withText(rtrim($previous->text).' '.trim($text));

                    continue;
                }

                if ($previous !== null) {
                    $result[] = $previous;
                }

                $previous = $line->withText(trim($text));

                if ($this->isPageNumber($previous->text)) {
                    $previous = null;
                }
            }

            if ($previous !== null) {
                $result[] = $previous;
            }
        }

        return $result;
    }

    private function sameVisualLine(PdfLine $previous, PdfLine $line): bool
    {
        if (! $previous->hasGeometry() || ! $line->hasGeometry()) {
            return false;
        }

        $size = max((float) $previous->size, (float) $line->size);

        return abs((float) $line->y - (float) $previous->y) < 0.6 * $size && (float) $line->x > (float) $previous->x;
    }

    private function appendSegment(PdfLine $previous, PdfLine $segment): string
    {
        $text = trim($segment->text);
        $isMarker = preg_match('/^\d{1,3}$/u', $text) === 1 && (float) $segment->size < 0.9 * (float) $previous->size;

        if ($isMarker) {
            return rtrim($previous->text).'['.$text.']';
        }

        if (preg_match('/^\[\d{1,3}\]$/u', $text) === 1) {
            return rtrim($previous->text).$text;
        }

        return rtrim($previous->text).' '.$text;
    }

    private function isPageNumber(string $text): bool
    {
        return preg_match(self::PAGE_NUMBER, trim($text)) === 1;
    }

    // --- 3. Ölçüler --------------------------------------------------------------------------------------------

    /**
     * @param  list<PdfLine|null>  $lines
     */
    private function measure(array $lines): void
    {
        $sizes = [];
        $lengths = [];

        foreach ($lines as $line) {
            if ($line === null) {
                continue;
            }

            $length = mb_strlen($line->text);

            if ($length >= 20) {
                $lengths[] = $length;
            }

            if ($line->hasGeometry()) {
                $key = (string) (round((float) $line->size * 2) / 2);
                $sizes[$key] = ($sizes[$key] ?? 0) + $length;
            }
        }

        if ($lengths !== []) {
            sort($lengths);
            $this->typicalLength = $lengths[(int) floor((count($lengths) - 1) * 0.8)];
        }

        if ($sizes === []) {
            return;
        }

        arsort($sizes);
        $this->bodySize = (float) array_key_first($sizes);

        $gaps = [];
        $margins = [];
        $previous = null;

        foreach ($lines as $line) {
            if ($line === null || ! $line->hasGeometry() || ! $this->isBodySize($line)) {
                $previous = $line === null ? null : $previous;

                continue;
            }

            $margins[] = (string) round((float) $line->x);

            if ($previous !== null && $previous->page === $line->page) {
                $gap = (float) $previous->y - (float) $line->y;

                if ($gap > 0 && $gap < 3 * $this->bodySize) {
                    $gaps[] = $gap;
                }
            }

            $previous = $line;
        }

        if ($gaps !== []) {
            sort($gaps);
            $this->lineGap = $gaps[intdiv(count($gaps), 2)];
        }

        if ($margins !== []) {
            $counts = array_count_values($margins);
            arsort($counts);
            $this->leftMargin = (float) array_key_first($counts);
        }

    }

    /**
     * Başlık dışındaki iri punto boyutları (H2/H3 ayrımı için), büyükten küçüğe.
     *
     * @param  list<PdfLine|null>  $lines
     */
    private function measureHeadings(array $lines): void
    {
        $sizes = [];

        foreach ($lines as $line) {
            if ($line !== null && $this->isLarge($line)) {
                $sizes[(string) round((float) $line->size, 1)] = true;
            }
        }

        $this->headingSizes = array_map(floatval(...), array_keys($sizes));
        rsort($this->headingSizes);
    }

    private function isBodySize(PdfLine $line): bool
    {
        return $this->bodySize > 0 && abs((float) $line->size - $this->bodySize) <= 0.5;
    }

    private function isLarge(PdfLine $line): bool
    {
        return $this->bodySize > 0 && $line->hasGeometry() && (float) $line->size >= 1.12 * $this->bodySize;
    }

    private function isSmall(PdfLine $line): bool
    {
        return $this->bodySize > 0 && $line->hasGeometry() && (float) $line->size <= 0.9 * $this->bodySize;
    }

    // --- 4. Başlık ---------------------------------------------------------------------------------------------

    /**
     * @param  list<PdfLine|null>  $lines
     * @return array{string, list<PdfLine|null>}
     */
    private function extractTitle(array $lines, ?string $metaTitle, ?string $fallbackTitle): array
    {
        $first = array_find_key($lines, fn ($line): bool => $line !== null);
        if ($first !== null && $lines[$first] instanceof PdfLine && $lines[$first]->page === 1) {
            $parts = [];
            $index = $first;

            // İlk sayfanın başındaki iri puntolu satırlar (birden çok satıra bölünmüş başlık).
            $titleSize = (float) $lines[$first]->size;

            while (isset($lines[$index]) && $lines[$index] instanceof PdfLine && $lines[$index]->page === 1
                && $this->bodySize > 0 && $titleSize >= 1.3 * $this->bodySize
                && abs((float) $lines[$index]->size - $titleSize) <= 0.5 && count($parts) < 3) {
                $parts[] = $lines[$index]->text;
                $index++;
            }

            if ($parts === [] && $this->looksLikeTitleLine($lines, $first)) {
                $parts[] = $lines[$first]->text;
                $index = $first + 1;
            }

            if ($parts !== []) {
                array_splice($lines, $first, $index - $first);

                return [$this->limitTitle(implode(' ', $parts)), $lines];
            }
        }

        $meta = $this->cleanMetaTitle($metaTitle);

        if ($meta !== null) {
            return [$meta, $lines];
        }

        $fallback = trim((string) $fallbackTitle);

        return [$fallback !== '' ? $this->limitTitle($fallback) : self::UNTITLED, $lines];
    }

    /**
     * @param  list<PdfLine|null>  $lines
     */
    private function looksLikeTitleLine(array $lines, int $index): bool
    {
        $line = $lines[$index] ?? null;
        $next = $lines[$index + 1] ?? null;

        if (! $line instanceof PdfLine || ! $next instanceof PdfLine && ! isset($lines[$index + 2])) {
            return false;
        }

        $text = $line->text;

        return mb_strlen($text) <= 120
            && mb_strlen($text) <= 0.75 * $this->typicalLength
            && preg_match('/[.,;:]$/u', $text) !== 1
            && preg_match('/^\p{Ll}/u', $text) !== 1
            && ! $this->isSmall($line);
    }

    private function cleanMetaTitle(?string $title): ?string
    {
        $title = trim((string) preg_replace('/^Microsoft (?:Word|PowerPoint) - /u', '', (string) $title));
        $title = trim((string) preg_replace('/\.(?:docx?|odt|pdf|rtf|pages)$/iu', '', $title));

        if ($title === '' || in_array(mb_strtolower($title), ['about:blank', 'untitled', 'adsız', 'document', 'belge'], true)) {
            return null;
        }

        return $this->limitTitle($title);
    }

    private function limitTitle(string $title): string
    {
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));

        return mb_strlen($title) > 250 ? rtrim(mb_substr($title, 0, 249)).'…' : $title;
    }

    // --- 5–8. Bloklar ------------------------------------------------------------------------------------------

    /**
     * @param  list<PdfLine|null>  $lines
     */
    private function assemble(array $lines): void
    {
        $count = count($lines);
        $previous = null;
        $boundary = true;

        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];

            if ($line === null) {
                $boundary = true;

                continue;
            }

            $text = $line->text;
            $samePage = $previous instanceof PdfLine && $previous->page === $line->page;
            $breaksHere = $boundary || ($previous instanceof PdfLine && $this->breaksBetween($previous, $line));

            if (preg_match(self::FOOTNOTE, $text, $match) === 1
                || ($this->isSmall($line) && $breaksHere && preg_match('/^(\d{1,3})\s+(\S.*)$/u', $text, $match) === 1)) {
                $this->flushAll();
                $this->footnote = ['number' => (int) $match[1], 'text' => trim($match[2])];
                $previous = $line;
                $boundary = false;

                continue;
            }

            // Dipnotun alt satırları: aynı sayfada, küçük puntoda (konumsuz metinde paragraf sınırına kadar).
            if ($this->footnote !== null && $samePage && ($line->hasGeometry() ? $this->isSmall($line) : ! $breaksHere)) {
                $this->footnote['text'] = self::joinText($this->footnote['text'], $text);
                $previous = $line;

                continue;
            }

            if ($this->footnote !== null) {
                $this->flushFootnote();
                $breaksHere = true;
            }

            $afterSentence = $breaksHere || ($previous instanceof PdfLine && $this->endsWithTerminal($previous->text));

            if ($this->isHeading($line, $afterSentence, $this->nextLine($lines, $i))) {
                $this->flushAll();
                $this->blocks[] = $this->block(BlockType::Heading, ['level' => $this->headingLevel($line), 'text' => $this->headingText($text)]);
                $previous = $line;
                $boundary = true;

                continue;
            }

            if ($this->addListItem($line, $previous, $this->nextLine($lines, $i), $breaksHere)) {
                $previous = $line;
                $boundary = false;

                continue;
            }

            if ($this->list !== null) {
                $this->flushList();
                $breaksHere = true;
            }

            if ($breaksHere) {
                $this->flushParagraph();
            }

            $this->paragraph[] = $line;
            $previous = $line;
            $boundary = false;
        }

        $this->flushAll();
    }

    /**
     * @param  list<PdfLine|null>  $lines
     */
    private function nextLine(array $lines, int $index): ?PdfLine
    {
        for ($i = $index + 1, $count = count($lines); $i < $count; $i++) {
            if ($lines[$i] instanceof PdfLine) {
                return $lines[$i];
            }
        }

        return null;
    }

    private function breaksBetween(PdfLine $previous, PdfLine $line): bool
    {
        if ($previous->page === $line->page && $previous->hasGeometry() && $line->hasGeometry()) {
            $gap = (float) $previous->y - (float) $line->y;
            $size = (float) $line->size;

            if ($this->lineGap > 0 && ($gap > 1.35 * $this->lineGap || $gap < 0)) {
                return true;
            }

            if ((float) $line->x - (float) $previous->x > 0.8 * $size && $this->endsWithTerminal($previous->text)) {
                return true;
            }

            if (abs((float) $line->size - (float) $previous->size) > 0.5) {
                return true;
            }
        }

        // Sayfa sonunda cümle bitiyorsa paragraf da biter (sonraki sayfa yeni paragrafla başlar).
        if ($previous->page !== $line->page && $this->endsWithTerminal($previous->text)) {
            return true;
        }

        return $this->endsParagraph($previous);
    }

    private function endsParagraph(PdfLine $line): bool
    {
        return $this->endsWithTerminal($line->text) && mb_strlen($line->text) < 0.85 * $this->typicalLength;
    }

    private function endsWithTerminal(string $text): bool
    {
        return preg_match(self::TERMINAL, $text) === 1;
    }

    /**
     * @param  bool  $atBoundary  paragraf sınırında veya cümle sonundan sonra: kısa, noktalamasız bir satır ancak
     *                            başlık, liste maddesi ya da imza olabilir (paragrafın ara satırları tam genişliktedir)
     */
    private function isHeading(PdfLine $line, bool $atBoundary, ?PdfLine $next): bool
    {
        $text = $line->text;
        $length = mb_strlen($text);

        if (! $next instanceof PdfLine || $length === 0 || $length > self::HEADING_MAX_LENGTH || preg_match('/\p{L}/u', $text) !== 1) {
            return false;
        }

        if ($this->isLarge($line) && preg_match('/[,;]$/u', $text) !== 1) {
            return true;
        }

        if (! $atBoundary || preg_match('/[.,;:…]$/u', $text) === 1 || preg_match('/^\p{Ll}/u', $text) === 1 || $this->isSmall($line)) {
            return false;
        }

        if (preg_match(self::NUMBERED_HEADING, $text) === 1 && $length <= 60 && preg_match(self::BULLET, $text) !== 1) {
            return true;
        }

        if ($this->isAllCaps($text) || $this->isHeadingWord($text)) {
            return true;
        }

        // Konum bilgisi yoksa: kısa, birkaç kelimelik, büyük harfle devam eden satır.
        return ! $line->hasGeometry()
            && $length <= 0.6 * $this->typicalLength
            && count(preg_split('/\s+/u', $text) ?: []) <= 10
            && preg_match('/^[\p{Lu}\d"“«]/u', $next->text) === 1
            && preg_match('/[!?]$/u', $text) !== 1;
    }

    private function headingLevel(PdfLine $line): int
    {
        if (preg_match('/^\d+\.\d+/u', $line->text) === 1) {
            return 3;
        }

        if ($this->isLarge($line) && count($this->headingSizes) >= 2 && (float) $line->size < $this->headingSizes[0] - 0.5) {
            return 3;
        }

        return 2;
    }

    private function headingText(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    private function isAllCaps(string $text): bool
    {
        $letters = (string) preg_replace('/[^\p{L}]/u', '', $text);

        return mb_strlen($letters) >= 3 && mb_strlen($text) <= 60 && mb_strtoupper($letters) === $letters && mb_strtolower($letters) !== $letters;
    }

    private function isHeadingWord(string $text): bool
    {
        $normalized = mb_strtolower(trim((string) preg_replace('/[^\p{L}\s]/u', '', $text)));
        $normalized = str_replace(['İ', 'i̇'], 'i', $normalized);

        return in_array($normalized, self::HEADING_WORDS, true)
            || (mb_strlen($text) <= 40 && preg_match('/\bbölüm\b/iu', $text) === 1);
    }

    private function addListItem(PdfLine $line, ?PdfLine $previous, ?PdfLine $next, bool $breaksHere): bool
    {
        $text = $line->text;

        if (preg_match(self::BULLET, $text, $match) === 1) {
            $this->startItem('unordered', $match[1]);

            return true;
        }

        if (preg_match(self::ORDERED, $text, $match) === 1 && ($breaksHere || $this->list !== null)) {
            $this->startItem('ordered', $match[2]);

            return true;
        }

        if ($this->isIndented($line) && mb_strlen($text) <= 0.75 * $this->typicalLength
            && ($this->list !== null || ($next instanceof PdfLine && $this->isIndented($next)))
            && (! $previous instanceof PdfLine || $breaksHere || $this->list !== null || ! $this->isIndented($previous))) {
            if ($this->list !== null && $this->list['items'] !== [] && preg_match('/[.,;:!?]$/u', end($this->list['items'])) !== 1 && preg_match('/^\p{Ll}/u', $text) === 1) {
                $last = array_key_last($this->list['items']);
                $this->list['items'][$last] = self::joinText($this->list['items'][$last], $text);

                return true;
            }

            $this->startItem($this->list['style'] ?? 'unordered', $text);

            return true;
        }

        // Madde metninin alt satırı (girintili devam).
        if ($this->list !== null && $this->isIndented($line) && ! $breaksHere) {
            $last = array_key_last($this->list['items']);

            if ($last !== null) {
                $this->list['items'][$last] = self::joinText($this->list['items'][$last], $text);

                return true;
            }
        }

        return false;
    }

    private function isIndented(PdfLine $line): bool
    {
        return $line->hasGeometry() && $this->leftMargin > 0 && (float) $line->x >= $this->leftMargin + 1.5 * (float) $line->size;
    }

    private function startItem(string $style, string $text): void
    {
        if ($this->list !== null && $this->list['style'] !== $style) {
            $this->flushList();
        }

        $this->flushParagraph();
        $this->list ??= ['style' => $style, 'items' => []];
        $this->list['items'][] = trim($text);
    }

    private function flushAll(): void
    {
        $this->flushParagraph();
        $this->flushList();
        $this->flushFootnote();
    }

    private function flushParagraph(): void
    {
        if ($this->paragraph === []) {
            return;
        }

        $text = '';

        foreach ($this->paragraph as $line) {
            $text = self::joinText($text, $line->text);
        }

        $this->paragraph = [];
        $text = trim($text);

        if ($text !== '') {
            $this->blocks[] = $this->block(ArabicDetector::isArabic($text) ? BlockType::Arabic : BlockType::Paragraph, ['text' => $text]);
        }
    }

    private function flushList(): void
    {
        if ($this->list !== null && $this->list['items'] !== []) {
            $this->blocks[] = $this->block(BlockType::List, $this->list);
        }

        $this->list = null;
    }

    private function flushFootnote(): void
    {
        if ($this->footnote !== null) {
            $this->blocks[] = $this->block(BlockType::Footnote, $this->footnote);
        }

        $this->footnote = null;
    }

    /**
     * Sert satır sonunu birleştirir: "gön-" + "derildi" → "gönderildi"; büyük harfle devam eden kısa çizgi
     * (ör. "Hz.-" veya bileşik özel ad) korunur.
     */
    public static function joinText(string $text, string $next): string
    {
        $text = rtrim($text);
        $next = trim($next);

        if ($text === '') {
            return $next;
        }

        if ($next === '') {
            return $text;
        }

        if (preg_match('/\x{00AD}$/u', $text) === 1) {
            return mb_substr($text, 0, -1).$next;
        }

        if (preg_match('/\p{L}-$/u', $text) === 1 && preg_match('/^\p{Ll}/u', $next) === 1) {
            return mb_substr($text, 0, -1).$next;
        }

        return $text.' '.$next;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, data: array<string, mixed>}
     */
    private function block(BlockType $type, array $data): array
    {
        return ['type' => $type->value, 'data' => $data];
    }
}
