<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * MP3 süresini ffmpeg olmadan, yalnızca başlıkları okuyarak bulur (TG-ARC-01):
 * ID3v2 etiketi atlanır, ilk geçerli MPEG ses çerçevesi bulunur; Xing/Info veya VBRI başlığı varsa
 * çerçeve sayısından, yoksa sabit bit hızından (CBR) hesaplanır. Ardışık iki geçerli çerçeve (veya
 * Xing/VBRI başlığı) bulunamazsa dosya MP3 sayılmaz (null).
 */
final class Mp3Reader
{
    private const int SEARCH_WINDOW = 256 * 1024;

    /** @var array<int, array<int, list<int>>> sürüm → katman → bit hızı tablosu (kbps) */
    private const array BITRATES = [
        // MPEG-1
        1 => [
            1 => [0, 32, 64, 96, 128, 160, 192, 224, 256, 288, 320, 352, 384, 416, 448],
            2 => [0, 32, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 384],
            3 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320],
        ],
        // MPEG-2 ve 2.5
        2 => [
            1 => [0, 32, 48, 56, 64, 80, 96, 112, 128, 144, 160, 176, 192, 224, 256],
            2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
            3 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
        ],
    ];

    /** @var array<int, list<int>> sürüm bitleri → örnekleme hızları */
    private const array SAMPLE_RATES = [
        3 => [44100, 48000, 32000], // MPEG-1
        2 => [22050, 24000, 16000], // MPEG-2
        0 => [11025, 12000, 8000],  // MPEG-2.5
    ];

    public static function read(string $path): ?AudioInfo
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            return null;
        }

        try {
            $size = fstat($handle)['size'] ?? 0;
            $offset = self::skipId3v2($handle);

            if (fseek($handle, $offset) !== 0) {
                return null;
            }

            $window = (string) fread($handle, self::SEARCH_WINDOW);

            return self::scan($window, $offset, $size, self::hasId3v1($handle, $size));
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private static function skipId3v2($handle): int
    {
        $offset = 0;

        // Birden çok ID3v2 etiketi art arda gelebilir.
        while (true) {
            fseek($handle, $offset);
            $header = (string) fread($handle, 10);

            if (strlen($header) < 10 || ! str_starts_with($header, 'ID3')) {
                return $offset;
            }

            $tagSize = ((ord($header[6]) & 0x7F) << 21) | ((ord($header[7]) & 0x7F) << 14)
                | ((ord($header[8]) & 0x7F) << 7) | (ord($header[9]) & 0x7F);
            $footer = (ord($header[5]) & 0x10) !== 0 ? 10 : 0;
            $offset += 10 + $tagSize + $footer;
        }
    }

    /**
     * @param  resource  $handle
     */
    private static function hasId3v1($handle, int $size): bool
    {
        if ($size < 128) {
            return false;
        }

        fseek($handle, $size - 128);

        return fread($handle, 3) === 'TAG';
    }

    private static function scan(string $window, int $windowOffset, int $fileSize, bool $id3v1): ?AudioInfo
    {
        $length = strlen($window);

        for ($i = 0; $i + 4 <= $length; $i++) {
            if ($window[$i] !== "\xFF") {
                continue;
            }

            $frame = self::parseHeader(substr($window, $i, 4));

            if ($frame === null) {
                continue;
            }

            $vbr = self::vbrFrames($window, $i, $frame);

            if ($vbr !== null) {
                return new AudioInfo($vbr * $frame['samples'] / $frame['sampleRate']);
            }

            // Yanlış senkron eşleşmesini önlemek için bir sonraki çerçeve de geçerli olmalı.
            $next = $i + $frame['length'];

            if ($next + 4 > $length || self::parseHeader(substr($window, $next, 4)) === null) {
                continue;
            }

            $audioBytes = $fileSize - ($windowOffset + $i) - ($id3v1 ? 128 : 0);

            return new AudioInfo(max(0, $audioBytes) * 8 / ($frame['bitrate'] * 1000));
        }

        return null;
    }

    /**
     * @return array{bitrate: int, sampleRate: int, samples: int, length: int, mpeg1: bool, mono: bool}|null
     */
    private static function parseHeader(string $bytes): ?array
    {
        if (strlen($bytes) < 4) {
            return null;
        }

        $b1 = ord($bytes[1]);
        $b2 = ord($bytes[2]);
        $b3 = ord($bytes[3]);

        if (ord($bytes[0]) !== 0xFF || ($b1 & 0xE0) !== 0xE0) {
            return null;
        }

        $versionBits = ($b1 >> 3) & 0x03;
        $layerBits = ($b1 >> 1) & 0x03;
        $bitrateIndex = ($b2 >> 4) & 0x0F;
        $sampleIndex = ($b2 >> 2) & 0x03;

        if ($versionBits === 1 || $layerBits === 0 || $bitrateIndex === 0 || $bitrateIndex === 15 || $sampleIndex === 3) {
            return null;
        }

        $layer = 4 - $layerBits; // 3 → Layer I, 2 → Layer II, 1 → Layer III
        $mpeg1 = $versionBits === 3;
        $bitrate = self::BITRATES[$mpeg1 ? 1 : 2][$layer][$bitrateIndex];
        $sampleRate = self::SAMPLE_RATES[$versionBits][$sampleIndex];
        $padding = ($b2 >> 1) & 0x01;

        $samples = match ($layer) {
            1 => 384,
            2 => 1152,
            default => $mpeg1 ? 1152 : 576,
        };

        $frameLength = $layer === 1
            ? (intdiv(12 * $bitrate * 1000, $sampleRate) + $padding) * 4
            : intdiv(intdiv($samples, 8) * $bitrate * 1000, $sampleRate) + $padding;

        if ($frameLength < 21) {
            return null;
        }

        return [
            'bitrate' => $bitrate,
            'sampleRate' => $sampleRate,
            'samples' => $samples,
            'length' => $frameLength,
            'mpeg1' => $mpeg1,
            'mono' => (($b3 >> 6) & 0x03) === 3,
        ];
    }

    /**
     * Xing/Info veya VBRI başlığındaki toplam çerçeve sayısı.
     *
     * @param  array{bitrate: int, sampleRate: int, samples: int, length: int, mpeg1: bool, mono: bool}  $frame
     */
    private static function vbrFrames(string $window, int $start, array $frame): ?int
    {
        $sideInfo = $frame['mpeg1'] ? ($frame['mono'] ? 17 : 32) : ($frame['mono'] ? 9 : 17);
        $xing = $start + 4 + $sideInfo;
        $tag = substr($window, $xing, 4);

        if ($tag === 'Xing' || $tag === 'Info') {
            $flags = self::uint32(substr($window, $xing + 4, 4));

            if ($flags !== null && ($flags & 0x01) !== 0) {
                $frames = self::uint32(substr($window, $xing + 8, 4));

                return $frames !== null && $frames > 0 ? $frames : null;
            }

            return null;
        }

        $vbri = $start + 4 + 32;

        if (substr($window, $vbri, 4) === 'VBRI') {
            $frames = self::uint32(substr($window, $vbri + 14, 4));

            return $frames !== null && $frames > 0 ? $frames : null;
        }

        return null;
    }

    private static function uint32(string $bytes): ?int
    {
        if (strlen($bytes) !== 4) {
            return null;
        }

        $value = unpack('N', $bytes);

        return is_array($value) && is_int($value[1] ?? null) ? $value[1] : null;
    }
}
