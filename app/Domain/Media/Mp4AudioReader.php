<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * M4A (MPEG-4 ses) dosyasını ffmpeg olmadan okur (TG-ARC-01): ilk kutu ftyp olmalıdır; moov/mvhd'den
 * süre, moov/trak/mdia/hdlr'den iz türleri ("soun", "vide") okunur. Yalnızca kutu başlıkları ve
 * küçük kutular okunur; dosya belleğe alınmaz.
 */
final class Mp4AudioReader
{
    private const array CONTAINERS = ['moov', 'trak', 'mdia'];

    private const int MAX_DEPTH = 4;

    public static function read(string $path): ?AudioInfo
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            return null;
        }

        try {
            $size = fstat($handle)['size'] ?? 0;
            $first = self::boxHeader($handle, 0, $size);

            if ($first === null || $first['type'] !== 'ftyp') {
                return null;
            }

            $state = ['duration' => null, 'audio' => false, 'video' => false, 'moov' => false];
            self::walk($handle, 0, $size, 0, $state);

            if (! $state['moov']) {
                return null;
            }

            return new AudioInfo($state['duration'], $state['audio'], $state['video']);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     * @param  array{duration: float|null, audio: bool, video: bool, moov: bool}  $state
     */
    private static function walk($handle, int $start, int $end, int $depth, array &$state): void
    {
        $offset = $start;

        while ($offset + 8 <= $end) {
            $box = self::boxHeader($handle, $offset, $end);

            if ($box === null) {
                return;
            }

            $contentStart = $offset + $box['header'];
            $contentEnd = $offset + $box['size'];

            if ($box['type'] === 'moov') {
                $state['moov'] = true;
            }

            if ($box['type'] === 'mvhd') {
                $state['duration'] = self::movieDuration($handle, $contentStart);
            } elseif ($box['type'] === 'hdlr') {
                $handler = self::handlerType($handle, $contentStart);
                $state['audio'] = $state['audio'] || $handler === 'soun';
                $state['video'] = $state['video'] || $handler === 'vide';
            } elseif (in_array($box['type'], self::CONTAINERS, true) && $depth < self::MAX_DEPTH) {
                self::walk($handle, $contentStart, $contentEnd, $depth + 1, $state);
            }

            $offset = $contentEnd;
        }
    }

    /**
     * @param  resource  $handle
     * @return array{type: string, size: int, header: int}|null
     */
    private static function boxHeader($handle, int $offset, int $end): ?array
    {
        if (fseek($handle, $offset) !== 0) {
            return null;
        }

        $header = (string) fread($handle, 8);

        if (strlen($header) < 8) {
            return null;
        }

        $size = self::uint($header, 0, 4);
        $type = substr($header, 4, 4);
        $headerLength = 8;

        if ($size === 1) {
            $large = (string) fread($handle, 8);
            $size = strlen($large) === 8 ? self::uint($large, 0, 8) : 0;
            $headerLength = 16;
        } elseif ($size === 0) {
            $size = $end - $offset;
        }

        if ($size < $headerLength || $offset + $size > $end || preg_match('/^[\x20-\x7E]{4}$/', $type) !== 1) {
            return null;
        }

        return ['type' => $type, 'size' => $size, 'header' => $headerLength];
    }

    /**
     * @param  resource  $handle
     */
    private static function movieDuration($handle, int $start): ?float
    {
        fseek($handle, $start);
        $data = (string) fread($handle, 32);

        if (strlen($data) < 20) {
            return null;
        }

        $version = ord($data[0]);

        if ($version === 1) {
            if (strlen($data) < 32) {
                return null;
            }

            $timescale = self::uint($data, 20, 4);
            $duration = self::uint($data, 24, 8);
        } else {
            $timescale = self::uint($data, 12, 4);
            $duration = self::uint($data, 16, 4);
        }

        return $timescale > 0 ? $duration / $timescale : null;
    }

    /**
     * @param  resource  $handle
     */
    private static function handlerType($handle, int $start): string
    {
        fseek($handle, $start + 8);

        return (string) fread($handle, 4);
    }

    private static function uint(string $data, int $offset, int $length): int
    {
        $value = 0;

        for ($i = 0; $i < $length; $i++) {
            $value = ($value << 8) | ord($data[$offset + $i]);
        }

        return $value;
    }
}
