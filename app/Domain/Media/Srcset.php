<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * srcset değeri üretir: "/media/a-320.webp 320w, /media/a-640.webp 640w". Genişliğe göre sıralar,
 * aynı genişliği bir kez yazar.
 */
final class Srcset
{
    /**
     * @param  iterable<array{url: string, width: int}>  $candidates
     */
    public static function build(iterable $candidates): string
    {
        $byWidth = [];

        foreach ($candidates as $candidate) {
            if ($candidate['width'] > 0 && $candidate['url'] !== '') {
                $byWidth[$candidate['width']] ??= $candidate['url'];
            }
        }

        ksort($byWidth);

        $parts = [];

        foreach ($byWidth as $width => $url) {
            $parts[] = str_replace([' ', ','], ['%20', '%2C'], $url).' '.$width.'w';
        }

        return implode(', ', $parts);
    }
}
