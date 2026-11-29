<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * Toplu söz içe aktarma (İG §4.4, TG §9.3 "toplu içe aktarma"): yapıştırılan metin (her satıra bir söz) veya
 * CSV dosyası → söz listesi → mükerrer işaretli önizleme. Kurallar (docs/kararlar.md K-C4-05):
 *
 *   - Satır başına bir söz; boş satırlar, yalnızca noktalamadan oluşan satırlar atlanır.
 *   - Baştaki madde işaretleri ("- ", "• ", "* ", "12. ", "12) ") ve satırı bütünüyle saran tırnaklar atılır.
 *   - CSV: UTF-8 (BOM atılır), ayraç virgül / noktalı virgül / sekme (ilk satırdan sezilir), tırnaklı alanlar.
 *     "metin", "söz", "soz", "text" başlıklı sütun varsa o, yoksa ilk sütun okunur; başlık satırı atlanır.
 *   - Önizleme: her satır havuzdaki sözlerle (DuplicateDetector) ve kendinden önceki satırlarla karşılaştırılır.
 */
final class SayingImport
{
    public const int MAX_LINES = 500;

    private const array HEADER_NAMES = ['metin', 'söz', 'soz', 'sözler', 'sozler', 'text', 'saying'];

    /**
     * @return list<array{line: int, text: string}>
     */
    public static function fromText(string $text): array
    {
        $result = [];

        foreach (preg_split('/\R/u', self::stripBom($text)) ?: [] as $index => $line) {
            $clean = self::cleanLine($line);

            if ($clean !== null) {
                $result[] = ['line' => $index + 1, 'text' => $clean];
            }
        }

        return array_slice($result, 0, self::MAX_LINES);
    }

    /**
     * @return list<array{line: int, text: string}>
     */
    public static function fromCsv(string $csv): array
    {
        $csv = self::stripBom($csv);
        $rows = self::csvRows($csv, self::delimiter($csv));

        if ($rows === []) {
            return [];
        }

        $column = 0;
        $start = 0;
        $header = array_map(SayingText::normalize(...), $rows[0]['cells']);

        foreach ($header as $index => $name) {
            if (in_array($name, array_map(SayingText::normalize(...), self::HEADER_NAMES), true)) {
                $column = $index;
                $start = 1;

                break;
            }
        }

        $result = [];

        foreach (array_slice($rows, $start) as $row) {
            $clean = self::cleanLine($row['cells'][$column] ?? '');

            if ($clean !== null) {
                $result[] = ['line' => $row['line'], 'text' => $clean];
            }
        }

        return array_slice($result, 0, self::MAX_LINES);
    }

    /**
     * Satırlar birden çok kaynaktan gelebilir (yapıştırılan metin + CSV; ikisi de 1'den numaralanır): kaynak adı
     * 'source' anahtarındadır ("CSV") ve önceki satırlar önizleme sırasıyla tutulur, numarayla değil (K-CD-09).
     *
     * @param  list<array{line: int, text: string, source?: string}>  $lines
     * @param  iterable<int, string>  $existing  havuzdaki sözler: kimlik → metin
     * @return list<ImportLine>
     */
    public static function preview(array $lines, iterable $existing, DuplicateDetector $detector): array
    {
        $pool = [];

        foreach ($existing as $id => $text) {
            $pool[$id] = $text;
        }

        /** @var list<array{normalized: string, label: string}> $seen */
        $seen = [];
        $preview = [];

        foreach ($lines as $row) {
            $normalized = SayingText::normalize($row['text']);
            $earlier = array_find($seen, fn (array $seenLine): bool => $seenLine['normalized'] === $normalized || SimilarityMeter::isSimilar($normalized, $seenLine['normalized'], $detector->threshold()));
            $line = new ImportLine($row['line'], $row['text'], $detector->find($row['text'], $pool), $earlier['label'] ?? null, $row['source'] ?? null);

            $preview[] = $line;
            $seen[] = ['normalized' => $normalized, 'label' => $line->label()];
        }

        return $preview;
    }

    /**
     * CSV satırları önizlemede "CSV 3. satır" olarak anılır.
     *
     * @param  list<array{line: int, text: string}>  $lines
     * @return list<array{line: int, text: string, source: string}>
     */
    public static function fromSource(array $lines, string $source): array
    {
        return array_map(static fn (array $line): array => [...$line, 'source' => $source], $lines);
    }

    private static function cleanLine(string $line): ?string
    {
        $line = SayingText::clean(str_replace("\u{FEFF}", '', $line));
        $line = (string) preg_replace('/^(?:[-•*·–—]\s+|\d{1,4}[.)]\s+)/u', '', $line);
        $line = SignedQuote::unquote($line);

        return SayingText::normalize($line) === '' ? null : $line;
    }

    private static function stripBom(string $text): string
    {
        return str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;
    }

    private static function delimiter(string $csv): string
    {
        $first = strtok($csv, "\r\n");
        $first = $first === false ? '' : $first;
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $best = array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }

    /**
     * Tırnaklı alanları (içinde ayraç ve satır sonu olabilir, "" kaçışı) destekleyen küçük CSV ayrıştırıcı.
     *
     * @return list<array{line: int, cells: list<string>}>
     */
    private static function csvRows(string $csv, string $delimiter): array
    {
        $rows = [];
        $cells = [];
        $cell = '';
        $quoted = false;
        $line = 1;
        $rowLine = 1;
        $chars = mb_str_split($csv);
        $count = count($chars);

        for ($i = 0; $i < $count; $i++) {
            $char = $chars[$i];

            if ($quoted) {
                if ($char === '"' && ($chars[$i + 1] ?? '') === '"') {
                    $cell .= '"';
                    $i++;
                } elseif ($char === '"') {
                    $quoted = false;
                } else {
                    $line += $char === "\n" ? 1 : 0;
                    $cell .= $char;
                }

                continue;
            }

            if ($char === '"' && trim($cell) === '') {
                $quoted = true;
                $cell = '';
            } elseif ($char === $delimiter) {
                $cells[] = $cell;
                $cell = '';
            } elseif ($char === "\n" || $char === "\r") {
                if ($char === "\r" && ($chars[$i + 1] ?? '') === "\n") {
                    $i++;
                }

                $cells[] = $cell;
                $rows[] = ['line' => $rowLine, 'cells' => $cells];
                $cells = [];
                $cell = '';
                $line++;
                $rowLine = $line;
            } else {
                $cell .= $char;
            }
        }

        if ($cell !== '' || $cells !== []) {
            $cells[] = $cell;
            $rows[] = ['line' => $rowLine, 'cells' => $cells];
        }

        return array_values(array_filter($rows, static fn (array $row): bool => implode('', $row['cells']) !== ''));
    }
}
