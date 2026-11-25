<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Eski sitenin veri dosyalarındaki (assets/data.js, assets/risaleler.js) JavaScript nesne değişmezlerini saf PHP ile
 * diziye çevirir (veri aktarımı TG-DB-12; sunucuda node ve exec yoktur, TG-ARC-01).
 *
 * Dosyalar bugün tools/sync-tefekkur.js'in JSON.stringify çıktısıdır, ama data.js'in başındaki not "içerik eklemek
 * için bu dosyayı düzenleyin" der: elle düzenlenmiş bir dosyada JSON olmayan JavaScript sözdizimi de bulunabilir.
 * Bu ayrıştırıcı JSON'un tamamını ve elle yazımda görülen JavaScript eklerini kabul eder:
 *   - // ve /* *\/ yorumları
 *   - tek tırnak, çift tırnak ve (yer tutucusuz) ters tırnaklı dizgiler; \n \t \r \b \f \v \0 \xHH \uHHHH \u{H…}
 *     kaçışları, UTF-16 vekil çiftleri ve satır devamı (ters bölü + satır sonu)
 *   - tırnaksız anahtarlar (Unicode harfli tanımlayıcılar dahil) ve sayısal anahtarlar
 *   - sondaki virgüller, +/- işaretli sayılar, 0x onaltılık sayılar, .5 / 5. biçimleri
 *   - true, false, null, undefined (null olur)
 * Hesaplama, değişken başvurusu, fonksiyon veya ${} yer tutucusu içeren değer reddedilir (veri değildir).
 * Hata iletisi satır ve sütun verir.
 */
final class JsLiteral
{
    private const int MAX_DEPTH = 64;

    private int $position = 0;

    private readonly int $length;

    private function __construct(private readonly string $source)
    {
        $this->length = strlen($source);
    }

    /**
     * Tek bir değişmezi (nesne, dizi, dizgi, sayı, true/false/null) çözer; sonrasında yalnızca boşluk, yorum ve
     * noktalı virgül olabilir.
     *
     * @throws LegacySourceError
     */
    public static function parse(string $source): mixed
    {
        $parser = new self(self::withoutBom($source));
        $value = $parser->value(0);
        $parser->skipIgnorable();

        while ($parser->peek() === ';') {
            $parser->position++;
            $parser->skipIgnorable();
        }

        if ($parser->position < $parser->length) {
            throw $parser->error('Değerden sonra beklenmeyen karakter');
        }

        return $value;
    }

    /**
     * "window.TD = {…};" biçimindeki atamaları sırasıyla çözer: ad → değer. Atamalardan önce, arasında ve sonra yalnızca
     * boşluk, yorum ve noktalı virgül bulunabilir. Ad "window.", "self." veya "globalThis." önekiyle ya da
     * "var/let/const" ile yazılabilir.
     *
     * @return array<string, mixed>
     *
     * @throws LegacySourceError
     */
    public static function assignments(string $source): array
    {
        $parser = new self(self::withoutBom($source));
        $result = [];

        while (true) {
            $parser->skipIgnorable();

            while ($parser->peek() === ';') {
                $parser->position++;
                $parser->skipIgnorable();
            }

            if ($parser->position >= $parser->length) {
                break;
            }

            $name = $parser->assignmentTarget();
            $parser->skipIgnorable();
            $parser->expect('=');
            $result[$name] = $parser->value(0);
        }

        return $result;
    }

    private static function withoutBom(string $source): string
    {
        return str_starts_with($source, "\u{FEFF}") ? substr($source, 3) : $source;
    }

    private function assignmentTarget(): string
    {
        $first = $this->identifier();

        if (in_array($first, ['var', 'let', 'const'], true)) {
            $this->skipIgnorable();

            return $this->identifier();
        }

        if (in_array($first, ['window', 'self', 'globalThis'], true) && $this->peekAfterIgnorable() === '.') {
            $this->skipIgnorable();
            $this->position++;
            $this->skipIgnorable();

            return $this->identifier();
        }

        return $first;
    }

    private function value(int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw $this->error('İç içe geçme çok derin');
        }

        $this->skipIgnorable();
        $char = $this->peek();

        return match (true) {
            $char === null => throw $this->error('Değer bekleniyordu, dosya bitti'),
            $char === '{' => $this->object($depth),
            $char === '[' => $this->array($depth),
            $char === '"', $char === "'", $char === '`' => $this->string(),
            $char === '-', $char === '+', $char === '.', ctype_digit($char) => $this->number(),
            default => $this->keyword(),
        };
    }

    /**
     * @return array<array-key, mixed>
     */
    private function object(int $depth): array
    {
        $this->position++;
        $result = [];

        while (true) {
            $this->skipIgnorable();
            $char = $this->peek();

            if ($char === '}') {
                $this->position++;

                return $result;
            }

            $key = match (true) {
                $char === '"', $char === "'", $char === '`' => $this->string(),
                $char !== null && (ctype_digit($char) || $char === '.') => $this->numericKey(),
                default => $this->identifier(),
            };

            $this->skipIgnorable();
            $this->expect(':');
            $result[$key] = $this->value($depth + 1);
            $this->skipIgnorable();

            if ($this->peek() === ',') {
                $this->position++;

                continue;
            }

            if ($this->peek() !== '}') {
                throw $this->error('Nesnede "," veya "}" bekleniyordu');
            }
        }
    }

    /**
     * @return list<mixed>
     */
    private function array(int $depth): array
    {
        $this->position++;
        $result = [];

        while (true) {
            $this->skipIgnorable();

            if ($this->peek() === ']') {
                $this->position++;

                return $result;
            }

            if ($this->peek() === ',') {
                throw $this->error('Dizide boş öğe');
            }

            $result[] = $this->value($depth + 1);
            $this->skipIgnorable();

            if ($this->peek() === ',') {
                $this->position++;

                continue;
            }

            if ($this->peek() !== ']') {
                throw $this->error('Dizide "," veya "]" bekleniyordu');
            }
        }
    }

    private function string(): string
    {
        $quote = $this->source[$this->position];
        $start = $this->position;
        $this->position++;
        $result = '';

        while (true) {
            if ($this->position >= $this->length) {
                $this->position = $start;

                throw $this->error('Kapanmamış dizgi');
            }

            $char = $this->source[$this->position];

            if ($char === $quote) {
                $this->position++;

                return $result;
            }

            if ($char === '\\') {
                $result .= $this->escape();

                continue;
            }

            if ($quote === '`' && $char === '$' && $this->peek(1) === '{') {
                throw $this->error('Ters tırnaklı dizgide ${…} yer tutucusu desteklenmez');
            }

            if (($char === "\n" || $char === "\r") && $quote !== '`') {
                throw $this->error('Dizgi satır sonunda kapanmadan bitti');
            }

            $result .= $char;
            $this->position++;
        }
    }

    private function escape(): string
    {
        $this->position++;
        $char = $this->source[$this->position] ?? null;
        $this->position++;

        return match ($char) {
            null => throw $this->error('Kaçış dizisi yarıda kaldı'),
            'n' => "\n",
            't' => "\t",
            'r' => "\r",
            'b' => "\x08",
            'f' => "\f",
            'v' => "\v",
            '0' => ctype_digit($this->peek() ?? '') ? throw $this->error('Sekizlik kaçış desteklenmez') : "\0",
            'x' => $this->codePoint($this->hexDigits(2)),
            'u' => $this->unicodeEscape(),
            "\r" => $this->peek() === "\n" ? $this->skipOne('') : '',
            "\n" => '',
            default => $char,
        };
    }

    private function unicodeEscape(): string
    {
        if ($this->peek() === '{') {
            $this->position++;
            $end = strpos($this->source, '}', $this->position);

            if ($end === false || $end === $this->position || $end - $this->position > 6) {
                throw $this->error('Geçersiz \\u{…} kaçışı');
            }

            $hex = substr($this->source, $this->position, $end - $this->position);

            if (! ctype_xdigit($hex) || hexdec($hex) > 0x10FFFF) {
                throw $this->error('Geçersiz \\u{…} kaçışı');
            }

            $this->position = $end + 1;

            return $this->codePoint((int) hexdec($hex));
        }

        $unit = $this->hexDigits(4);

        // UTF-16 vekil çifti: "😀" tek karakterdir.
        if ($unit >= 0xD800 && $unit <= 0xDBFF && substr($this->source, $this->position, 2) === '\\u') {
            $low = substr($this->source, $this->position + 2, 4);

            if (strlen($low) === 4 && ctype_xdigit($low) && hexdec($low) >= 0xDC00 && hexdec($low) <= 0xDFFF) {
                $this->position += 6;

                return $this->codePoint(0x10000 + (($unit - 0xD800) << 10) + ((int) hexdec($low) - 0xDC00));
            }
        }

        return $this->codePoint($unit);
    }

    private function hexDigits(int $count): int
    {
        $hex = substr($this->source, $this->position, $count);

        if (strlen($hex) !== $count || ! ctype_xdigit($hex)) {
            throw $this->error('Geçersiz onaltılık kaçış');
        }

        $this->position += $count;

        return (int) hexdec($hex);
    }

    private function codePoint(int $codePoint): string
    {
        // Eşi olmayan vekil yarısı geçerli UTF-8 değildir; Unicode yerine koyma karakteri yazılır.
        if ($codePoint >= 0xD800 && $codePoint <= 0xDFFF) {
            return "\u{FFFD}";
        }

        return mb_chr($codePoint, 'UTF-8') ?: "\u{FFFD}";
    }

    private function skipOne(string $result): string
    {
        $this->position++;

        return $result;
    }

    private function number(): int|float
    {
        $rest = substr($this->source, $this->position);

        if (preg_match('/^[+-]?0[xX][0-9a-fA-F]+/', $rest, $match) === 1) {
            $this->position += strlen($match[0]);
            $sign = $match[0][0] === '-' ? -1 : 1;

            return $sign * (int) hexdec(ltrim($match[0], '+-0xX') ?: '0');
        }

        if (preg_match('/^[+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?/', $rest, $match) !== 1) {
            throw $this->error('Geçersiz sayı');
        }

        $this->position += strlen($match[0]);
        $text = ltrim($match[0], '+');

        if (preg_match('/^-?\d+$/', $text) === 1 && filter_var($text, FILTER_VALIDATE_INT) !== false) {
            return (int) $text;
        }

        return (float) $text;
    }

    private function numericKey(): string
    {
        $number = $this->number();

        return is_int($number) ? (string) $number : rtrim(rtrim(sprintf('%.15F', $number), '0'), '.');
    }

    private function keyword(): mixed
    {
        $start = $this->position;

        if (preg_match('/\G[\p{L}\p{Nl}$_]/u', $this->source, $match, 0, $this->position) !== 1) {
            throw $this->error('Değer bekleniyordu');
        }

        $word = $this->identifier();

        return match ($word) {
            'true' => true,
            'false' => false,
            'null', 'undefined' => null,
            default => throw $this->errorAt($start, 'Veri olmayan değer: '.$word),
        };
    }

    private function identifier(): string
    {
        if (preg_match('/\G[\p{L}\p{Nl}$_][\p{L}\p{Nl}\p{Mn}\p{Mc}\p{Nd}\p{Pc}$\x{200C}\x{200D}]*/u', $this->source, $match, 0, $this->position) !== 1) {
            throw $this->error('Anahtar veya ad bekleniyordu');
        }

        $this->position += strlen($match[0]);

        return $match[0];
    }

    private function expect(string $char): void
    {
        if ($this->peek() !== $char) {
            throw $this->error('"'.$char.'" bekleniyordu');
        }

        $this->position++;
    }

    private function skipIgnorable(): void
    {
        while ($this->position < $this->length) {
            $char = $this->source[$this->position];

            if ($char === ' ' || $char === "\t" || $char === "\n" || $char === "\r" || $char === "\f" || $char === "\v") {
                $this->position++;

                continue;
            }

            // Bölünmez boşluk, satır/paragraf ayırıcı ve sıfır genişlikli bölünmez boşluk (BOM) da boşluktur.
            foreach (["\u{00A0}", "\u{2028}", "\u{2029}", "\u{FEFF}"] as $space) {
                if (substr_compare($this->source, $space, $this->position, strlen($space)) === 0) {
                    $this->position += strlen($space);

                    continue 2;
                }
            }

            if ($char === '/' && $this->peek(1) === '/') {
                $end = strpos($this->source, "\n", $this->position);
                $this->position = $end === false ? $this->length : $end + 1;

                continue;
            }

            if ($char === '/' && $this->peek(1) === '*') {
                $end = strpos($this->source, '*/', $this->position + 2);

                if ($end === false) {
                    throw $this->error('Kapanmamış yorum');
                }

                $this->position = $end + 2;

                continue;
            }

            return;
        }
    }

    private function peek(int $offset = 0): ?string
    {
        return $this->source[$this->position + $offset] ?? null;
    }

    private function peekAfterIgnorable(): ?string
    {
        $saved = $this->position;
        $this->skipIgnorable();
        $char = $this->peek();
        $this->position = $saved;

        return $char;
    }

    private function error(string $message): LegacySourceError
    {
        return $this->errorAt($this->position, $message);
    }

    private function errorAt(int $position, string $message): LegacySourceError
    {
        $before = substr($this->source, 0, min($position, $this->length));
        $line = substr_count($before, "\n") + 1;
        $lineStart = strrpos($before, "\n");
        $column = mb_strlen($lineStart === false ? $before : substr($before, $lineStart + 1)) + 1;

        return new LegacySourceError($message.' (satır '.$line.', sütun '.$column.').', $line, $column);
    }
}
