<?php

declare(strict_types=1);

namespace App\Support\Media;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * PDF sayfa sayısı (saf PHP, TG-ARC-01). smalot/pdfparser bütün dosyayı belleğe aldığı için yalnızca
 * `media.pdf_parse_max_bytes` boyutuna kadar kullanılır; daha büyük dosyalarda sayfa ağacının kökündeki
 * "/Type /Pages … /Count N" değeri parça parça taranır. Bulunamazsa null.
 */
final class PdfPageCounter
{
    private const int CHUNK = 1024 * 1024;

    public function count(string $path): ?int
    {
        $size = @filesize($path);
        $limit = config('media.pdf_parse_max_bytes');
        $limit = is_numeric($limit) ? (int) $limit : 0;

        if ($size !== false && $size <= $limit) {
            $count = $this->parse($path);

            if ($count !== null) {
                return $count;
            }
        }

        return $this->scan($path);
    }

    private function parse(string $path): ?int
    {
        try {
            $config = new Config;
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(32 * 1024 * 1024);

            $count = count(new Parser([], $config)->parseFile($path)->getPages());

            return $count > 0 ? $count : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function scan(string $path): ?int
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        $max = 0;
        $tail = '';

        try {
            while (! feof($handle)) {
                $chunk = (string) fread($handle, self::CHUNK);
                $buffer = $tail.$chunk;

                if (preg_match_all('#/Type\s*/Pages\b[^>]{0,200}?/Count\s+(\d+)|/Count\s+(\d+)[^>]{0,200}?/Type\s*/Pages\b#', $buffer, $matches, PREG_SET_ORDER) > 0) {
                    foreach ($matches as $match) {
                        $value = ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '0');
                        $max = max($max, (int) $value);
                    }
                }

                $tail = substr($chunk, -256);
            }
        } finally {
            fclose($handle);
        }

        return $max > 0 ? $max : null;
    }
}
