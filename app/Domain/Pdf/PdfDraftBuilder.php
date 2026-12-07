<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

use App\Domain\Blocks\BlockType;
use App\Domain\Text\ArabicDetector;

/**
 * PDF satırlarından içerik blokları kurar (K-C0-09). Saf PHP; PdfTextExtractor'ın çıktısıyla veya elle
 * kurulan satırlarla (testler) çalışır. Kurallar sezgiseldir; sonuç her zaman TASLAKTIR ve editör gözden geçirir.
 *
 * 1. Sayfa üst/alt bilgileri (K-CD-02): yalnızca sayfanın başındaki veya sonundaki (en çok üç) satırlar aday olur.
 *    Sayfaların en az yarısında bu kenarlarda, rakamlar yok sayılarak aynı olan, her sayfada bir kez geçen ve
 *    gövde satırından kısa satırlar atılır; başlık ve dipnot kalıbına uyan satır asla atılmaz. Atılan satırlar
 *    taslak uyarısında listelenir. Yalnızca sayfa numarası olan satırlar da atılır.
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
 * 7. Dipnot: "[n] metin" ile (veya küçük puntoda "n metin") başlayan satırlar. Numaralar sayfa sayfa yeniden
 *    başlıyorsa (aynı numara iki kez) dipnotlar belge boyunca 1'den yeniden numaralanır; metindeki [n] aynı
 *    sayfadaki (yoksa sonraki, o da yoksa önceki sayfadaki) n numaralı dipnota bağlanır (K-CD-01).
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

    /** Üst/alt bilgi adayı: sayfanın başında ve sonunda bakılan satır sayısı. */
    public const int RUNNING_ZONE = 3;

    /** Metindeki dipnot göndermesinin geçici işareti: \u{E000}numara\u{E001}sayfa\u{E002}. */
    private const string MARKER = '/\x{E000}(\d{1,3})\x{E001}(\d+)\x{E002}/u';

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

    private int $footnotePage = 1;

    /** @var array<int, int> dipnot bloğunun sırası → bulunduğu sayfa */
    private array $footnotePages = [];

    /** @var array<string, string> üst/alt bilgi diye atılan satırlar: anahtar → ilk görülen metin */
    private array $runningLines = [];

    public function build(PdfText $text, ?string $fallbackTitle = null): PdfDraft
    {
        $this->reset();

        $pages = $this->dropRunningLines($text->pages);
        $lines = $this->joinVisualLines($pages);
        $this->measure($lines);

        [$title, $lines] = $this->extractTitle($lines, $text->title, $fallbackTitle);
        $this->measureHeadings($lines);

        $this->assemble($lines);
        $renumbered = $this->resolveFootnotes();

        $warnings = [];

        if ($text->truncated) {
            $warnings[] = 'Belge uzun olduğu için yalnızca ilk '.count($text->pages).' sayfa aktarıldı ('.$text->pageCount.' sayfadan); kalanını elle ekleyin.';
        }

        if ($this->runningLines !== []) {
            $shown = array_slice($this->runningLines, 0, 5);
            $warnings[] = 'Sayfa üst/alt bilgisi sayılıp her sayfadan atılan satırlar: «'.implode('», «', $shown).'»'
                .(count($this->runningLines) > count($shown) ? ' ve '.(count($this->runningLines) - count($shown)).' satır daha' : '')
                .'. Metinde eksik görürseniz PDF ile karşılaştırın.';
        }

        if ($renumbered) {
            $warnings[] = 'Dipnot numaraları sayfa sayfa yeniden başladığı için dipnotlar belge boyunca 1\'den yeniden numaralandı; göndermeleri gözden geçirin.';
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
        $this->footnotePage = 1;
        $this->footnotePages = [];
        $this->runningLines = [];
    }

    // --- 1. Üst/alt bilgi ve sayfa numaraları ---------------------------------------------------------------

    /**
     * @param  list<list<PdfLine>>  $pages
     * @return list<list<PdfLine>>
     */
    private function dropRunningLines(array $pages): array
    {
        $pages = array_map(fn (array $lines): array => array_map(fn (PdfLine $line): PdfLine => $line->withText($this->clean($line->text)), $lines), $pages);

        if (count($pages) < 2) {
            return $pages;
        }

        $threshold = max(2, (int) ceil(count($pages) / 2));
        $candidates = $this->runningCandidates($pages, $threshold);

        if ($candidates === []) {
            return $pages;
        }

        $maxLength = 0.75 * $this->estimateTypicalLength($pages, $candidates);
        $largeSize = 1.12 * $this->estimateBodySize($pages);
        /** @var array<int, array<int, string>> $marked sayfa → satır → anahtar */
        $marked = [];
        /** @var array<string, array<int, true>> $zonePages anahtar → kenarda görüldüğü sayfalar */
        $zonePages = [];

        foreach ($pages as $page => $lines) {
            $text = array_values(array_filter($lines, fn (PdfLine $line): bool => trim($line->text) !== '' && ! $this->isPageNumber($line->text)));
            $indexes = array_keys(array_filter($lines, fn (PdfLine $line): bool => trim($line->text) !== '' && ! $this->isPageNumber($line->text)));

            foreach ([1, -1] as $direction) {
                $count = count($text);

                for ($seen = 0; $seen < min(self::RUNNING_ZONE, $count); $seen++) {
                    $position = $direction === 1 ? $seen : $count - 1 - $seen;
                    $line = $text[$position];
                    $key = $this->runningKey($line->text);

                    if ($key === null || ! isset($candidates[$key]) || $this->isProtectedLine($line, $maxLength, $largeSize)) {
                        break;
                    }

                    $marked[$page][$indexes[$position]] = $key;

                    // Gövdedeki cümlenin parçası olabilecek kenar satırı (küçük harfle başlar; üstte, cümleyi bitirmeden
                    // küçük harfle başlayan satıra bağlanır; altta, üstündeki satır cümleyi bitirmemiştir) tek başına
                    // üst/alt bilgi kanıtı sayılmaz: yalnızca başka sayfalarda kesin kanıtlanmışsa atılır ve içeri
                    // doğru bakılmaz.
                    $inner = $text[$position + $direction] ?? null;

                    if ($this->mayContinueBody($line, $inner, $direction)) {
                        break;
                    }

                    $zonePages[$key][$page] = true;
                }
            }
        }

        $result = [];

        foreach ($pages as $page => $lines) {
            $kept = [];

            foreach ($lines as $index => $line) {
                $key = $marked[$page][$index] ?? null;

                if ($key !== null && count($zonePages[$key] ?? []) >= $threshold) {
                    $this->runningLines[$key] ??= trim($line->text);

                    continue;
                }

                $kept[] = $line;
            }

            $result[] = $kept;
        }

        return $result;
    }

    /**
     * Sayfaların en az $threshold kadarında geçen ve hiçbir sayfada birden çok kez geçmeyen kısa satırlar
     * (her paragrafın sonundaki aynı cümle gibi gövde tekrarları aday olmaz).
     *
     * @param  list<list<PdfLine>>  $pages
     * @return array<string, true>
     */
    private function runningCandidates(array $pages, int $threshold): array
    {
        $pageCounts = [];
        $repeatedOnPage = [];

        foreach ($pages as $lines) {
            $counts = [];

            foreach ($lines as $line) {
                $key = $this->runningKey($line->text);

                if ($key !== null) {
                    $counts[$key] = ($counts[$key] ?? 0) + 1;
                }
            }

            foreach ($counts as $key => $count) {
                $pageCounts[$key] = ($pageCounts[$key] ?? 0) + 1;

                if ($count > 1) {
                    $repeatedOnPage[$key] = true;
                }
            }
        }

        $candidates = [];

        foreach ($pageCounts as $key => $count) {
            if ($count >= $threshold && ! isset($repeatedOnPage[$key])) {
                $candidates[$key] = true;
            }
        }

        return $candidates;
    }

    private function mayContinueBody(PdfLine $line, ?PdfLine $inner, int $direction): bool
    {
        if (preg_match('/^\p{Ll}/u', trim($line->text)) === 1) {
            return true;
        }

        if (! $inner instanceof PdfLine) {
            return false;
        }

        return $direction === 1
            ? ! $this->endsWithTerminal(trim($line->text)) && preg_match('/^\p{Ll}/u', trim($inner->text)) === 1
            : ! $this->endsWithTerminal(trim($inner->text));
    }

    /**
     * Başlık, dipnot veya gövde genişliğinde satır üst/alt bilgi sayılmaz.
     */
    private function isProtectedLine(PdfLine $line, float $maxLength, float $largeSize): bool
    {
        $text = trim($line->text);

        return preg_match(self::FOOTNOTE, $text) === 1
            || preg_match(self::NUMBERED_HEADING, $text) === 1
            || preg_match('/^\p{L}+\s+\d+\s*[:.\-–—]/u', $text) === 1
            || $this->isHeadingWord($text)
            || ($maxLength > 0 && mb_strlen($text) > $maxLength)
            || ($largeSize > 0 && $line->hasGeometry() && (float) $line->size >= $largeSize);
    }

    /**
     * Aday olmayan (gövde) satırların tipik uzunluğu; gövde satırı yoksa 0 (genişlik ölçütü uygulanmaz).
     *
     * @param  list<list<PdfLine>>  $pages
     * @param  array<string, true>  $candidates
     */
    private function estimateTypicalLength(array $pages, array $candidates): float
    {
        $lengths = [];

        foreach ($pages as $lines) {
            foreach ($lines as $line) {
                $length = mb_strlen(trim($line->text));
                $key = $this->runningKey($line->text);

                if ($length >= 20 && ($key === null || ! isset($candidates[$key]))) {
                    $lengths[] = $length;
                }
            }
        }

        if ($lengths === []) {
            return 0.0;
        }

        sort($lengths);

        return (float) $lengths[(int) floor((count($lengths) - 1) * 0.8)];
    }

    /**
     * @param  list<list<PdfLine>>  $pages
     */
    private function estimateBodySize(array $pages): float
    {
        $sizes = [];

        foreach ($pages as $lines) {
            foreach ($lines as $line) {
                if ($line->hasGeometry()) {
                    $key = (string) (round((float) $line->size * 2) / 2);
                    $sizes[$key] = ($sizes[$key] ?? 0) + mb_strlen($line->text);
                }
            }
        }

        if ($sizes === []) {
            return 0.0;
        }

        arsort($sizes);

        return (float) array_key_first($sizes);
    }

    private function runningKey(string $text): ?string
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
                $this->footnotePage = $line->page;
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
                $this->blocks[] = $this->block(BlockType::Heading, ['level' => $this->headingLevel($line), 'text' => $this->headingText($this->mark($text, $line->page))]);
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
            $this->startItem('unordered', $this->mark($match[1], $line->page));

            return true;
        }

        if (preg_match(self::ORDERED, $text, $match) === 1 && ($breaksHere || $this->list !== null)) {
            $this->startItem('ordered', $this->mark($match[2], $line->page));

            return true;
        }

        if ($this->isIndented($line) && mb_strlen($text) <= 0.75 * $this->typicalLength
            && ($this->list !== null || ($next instanceof PdfLine && $this->isIndented($next)))
            && (! $previous instanceof PdfLine || $breaksHere || $this->list !== null || ! $this->isIndented($previous))) {
            if ($this->list !== null && $this->list['items'] !== [] && preg_match('/[.,;:!?]$/u', end($this->list['items'])) !== 1 && preg_match('/^\p{Ll}/u', $text) === 1) {
                $last = array_key_last($this->list['items']);
                $this->list['items'][$last] = self::joinText($this->list['items'][$last], $this->mark($text, $line->page));

                return true;
            }

            $this->startItem($this->list['style'] ?? 'unordered', $this->mark($text, $line->page));

            return true;
        }

        // Madde metninin alt satırı (girintili devam).
        if ($this->list !== null && $this->isIndented($line) && ! $breaksHere) {
            $last = array_key_last($this->list['items']);

            if ($last !== null) {
                $this->list['items'][$last] = self::joinText($this->list['items'][$last], $this->mark($text, $line->page));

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
            $text = self::joinText($text, $this->mark($line->text, $line->page));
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
            $this->footnotePages[count($this->blocks)] = $this->footnotePage;
            $this->blocks[] = $this->block(BlockType::Footnote, $this->footnote);
        }

        $this->footnote = null;
    }

    /**
     * Metindeki [n] göndermesini sayfasıyla işaretler; resolveFootnotes() yeniden [n] yazar.
     */
    private function mark(string $text, int $page): string
    {
        return (string) preg_replace('/\[(\d{1,3})\]/u', "\u{E000}$1\u{E001}".$page."\u{E002}", $text);
    }

    /**
     * Dipnot numaraları belgede tekse göndermeler olduğu gibi kalır. Sayfa sayfa yeniden başlıyorsa dipnotlar
     * blok sırasıyla 1'den numaralanır ve her gönderme aynı sayfadaki (yoksa en yakın sonraki, sonra en yakın
     * önceki sayfadaki) aynı numaralı dipnota bağlanır.
     *
     * @return bool yeniden numaralandı mı
     */
    private function resolveFootnotes(): bool
    {
        $numbers = [];

        foreach (array_keys($this->footnotePages) as $index) {
            $numbers[$index] = (int) ($this->blocks[$index]['data']['number'] ?? 0);
        }

        $renumber = count($numbers) !== count(array_unique($numbers));
        /** @var array<int, array<int, int>> $byPage sayfa → eski numara → yeni numara */
        $byPage = [];
        /** @var array<int, int> $newNumbers */
        $newNumbers = [];
        $next = 0;

        foreach ($numbers as $index => $number) {
            $new = $renumber ? ++$next : $number;
            $byPage[$this->footnotePages[$index]][$number] ??= $new;
            $newNumbers[$index] = $new;
        }

        ksort($byPage);
        $unmark = (fn (string $text): string => (string) preg_replace_callback(self::MARKER, static function (array $match) use ($byPage): string {
            $number = (int) $match[1];
            $page = (int) $match[2];
            $found = $byPage[$page][$number] ?? null;

            foreach ($byPage as $notePage => $notes) {
                if ($found === null && $notePage > $page && isset($notes[$number])) {
                    $found = $notes[$number];
                }
            }

            foreach (array_reverse($byPage, true) as $notePage => $notes) {
                if ($found === null && $notePage < $page && isset($notes[$number])) {
                    $found = $notes[$number];
                }
            }

            return '['.($found ?? $number).']';
        }, $text));

        $updated = [];

        foreach ($this->blocks as $index => $block) {
            $data = $block['data'];

            if (isset($newNumbers[$index])) {
                $data['number'] = $newNumbers[$index];
            }

            if (is_string($data['text'] ?? null)) {
                $data['text'] = $unmark($data['text']);
            }

            if (is_array($data['items'] ?? null)) {
                $data['items'] = array_map(static fn (mixed $item): mixed => is_string($item) ? $unmark($item) : $item, $data['items']);
            }

            $updated[] = ['type' => $block['type'], 'data' => $data];
        }

        $this->blocks = $updated;

        return $renumber;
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
