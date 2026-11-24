<?php

declare(strict_types=1);

namespace App\Domain\Media;

use finfo;

/**
 * Yüklenen dosyanın denetimi (TG-SEC-11). Sıra: boyut > 0 → içerikten MIME (fileinfo) → izinli biçim →
 * tür başına boyut sınırı → gömülü kod taraması → biçime özgü yapı denetimi (görsel başlığı ve piksel
 * sınırı, MP3 çerçeveleri, M4A kutuları, PDF imzası). Dosya adı ve uzantısı hiç kullanılmaz.
 *
 * @throws RejectedUpload
 */
final readonly class FileInspector
{
    public function __construct(private MediaLimits $limits) {}

    public function inspect(string $path): InspectedFile
    {
        $size = is_file($path) ? filesize($path) : false;

        if ($size === false) {
            throw RejectedUpload::unreadable();
        }

        if ($size === 0) {
            throw RejectedUpload::empty();
        }

        $format = $this->detectFormat($path);
        $type = $format->type();
        $max = $this->limits->maxBytesFor($type);

        if ($size > $max) {
            throw RejectedUpload::tooLarge($type, $size, $max);
        }

        if (PolyglotScanner::containsCode($path)) {
            throw RejectedUpload::embeddedCode();
        }

        return match ($type) {
            MediaType::Image => $this->inspectImage($path, $format, $size),
            MediaType::Audio => $this->inspectAudio($path, $format, $size),
            MediaType::Pdf => $this->inspectPdf($path, $format, $size),
        };
    }

    public function detectFormat(string $path): MediaFormat
    {
        $mime = new finfo(FILEINFO_MIME_TYPE)->file($path);

        if (! is_string($mime) || $mime === '') {
            throw RejectedUpload::unreadable();
        }

        if (str_contains(strtolower($mime), 'svg')) {
            throw RejectedUpload::svg();
        }

        return MediaFormat::fromDetectedMime($mime) ?? throw RejectedUpload::notAllowed($mime);
    }

    private function inspectImage(string $path, MediaFormat $format, int $size): InspectedFile
    {
        $info = @getimagesize($path);

        if ($info === false || $info['mime'] !== $format->mimeType() || $info[0] < 1 || $info[1] < 1) {
            throw RejectedUpload::invalidImage();
        }

        [$width, $height] = [$info[0], $info[1]];

        if ($width * $height > $this->limits->maxPixels || max($width, $height) > $this->limits->maxSide) {
            throw RejectedUpload::imageTooLarge($width, $height, $this->limits->maxPixels, $this->limits->maxSide);
        }

        return new InspectedFile($format, $size, $width, $height);
    }

    private function inspectAudio(string $path, MediaFormat $format, int $size): InspectedFile
    {
        $audio = $format === MediaFormat::Mp3 ? Mp3Reader::read($path) : Mp4AudioReader::read($path);

        if (! $audio instanceof AudioInfo || ! $audio->hasAudio) {
            throw RejectedUpload::invalidAudio();
        }

        if ($audio->hasVideo) {
            throw RejectedUpload::videoTrack();
        }

        return new InspectedFile($format, $size, audio: $audio);
    }

    private function inspectPdf(string $path, MediaFormat $format, int $size): InspectedFile
    {
        $handle = fopen($path, 'rb');
        $head = $handle === false ? '' : (string) fread($handle, 1024);

        if ($handle !== false) {
            fclose($handle);
        }

        // PDF imzası ilk 1024 bayt içinde olabilir (spesifikasyon); fileinfo da buna bakar.
        if (! str_contains($head, '%PDF-')) {
            throw RejectedUpload::invalidPdf();
        }

        return new InspectedFile($format, $size);
    }
}
