<?php

declare(strict_types=1);

namespace Tests\Support\Media;

use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaPath;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Models\Media;

/**
 * Dosya işlemeden medya kaydı oluşturur (ilişki, yetki ve önbellek testleri için).
 */
final class CreatesMedia
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function make(MediaType $type = MediaType::Image, MediaStatus $status = MediaStatus::Ready, array $attributes = []): Media
    {
        $format = match ($type) {
            MediaType::Image => MediaFormat::Jpeg,
            MediaType::Audio => MediaFormat::Mp3,
            MediaType::Pdf => MediaFormat::Pdf,
        };

        $media = new Media;
        $media->forceFill([
            'type' => $type,
            'status' => $status,
            'disk' => 'media',
            'path' => MediaPath::generate($format),
            'mime_type' => $format->mimeType(),
            'original_name' => 'dosya.'.$format->extension(),
            'title' => 'Dosya '.bin2hex(random_bytes(2)),
            'size' => 1234,
            'width' => $type === MediaType::Image ? 800 : null,
            'height' => $type === MediaType::Image ? 600 : null,
            ...$attributes,
        ])->save();

        return $media;
    }
}
