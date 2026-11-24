<?php

declare(strict_types=1);

namespace Tests\Support\Pdf;

/**
 * Testler için metinli küçük PDF üretir (Helvetica, WinAnsi: ASCII ve ö ü ç â î û gibi Latin-1 harfleri; ğ ş ı
 * yazılamaz). Her sayfa satır listesidir; satırlar yukarıdan aşağı 16 birim aralıkla yazılır. Satır metin ya da
 * [metin, punto] olabilir (varsayılan 12 punto; iri puntolu başlıklar için). $encrypted: trailer'a /Encrypt eklenir.
 */
final class TextPdf
{
    /**
     * @param  list<list<string|array{0: string, 1: float|int}>>  $pages
     */
    public static function make(array $pages, bool $encrypted = false, ?string $title = null): string
    {
        $objects = [];
        $kids = [];
        $count = count($pages);

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        foreach ($pages as $index => $lines) {
            $pageId = 4 + $index * 2;
            $contentId = $pageId + 1;
            $kids[] = $pageId.' 0 R';
            $stream = "BT /F1 12 Tf 72 760 Td 16 TL\n";

            foreach ($lines as $line) {
                [$text, $size] = is_array($line) ? $line : [$line, 12];
                $text = mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
                $stream .= '/F1 '.$size.' Tf ('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text).") Tj T*\n";
            }

            $stream .= 'ET';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$count.' >>';
        $info = 4 + $count * 2;
        $objects[$info] = '<< /Title ('.($title ?? '').') >>';

        if ($encrypted) {
            $objects[$info + 1] = '<< /Filter /Standard /V 1 /R 2 /O (x) /U (y) /P -4 >>';
        }
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }

        $trailer = '/Size '.(count($objects) + 1).' /Root 1 0 R /Info '.$info.' 0 R';

        if ($encrypted) {
            $trailer .= ' /Encrypt '.($info + 1).' 0 R';
        }

        return $pdf.'trailer'."\n<< ".$trailer." >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
