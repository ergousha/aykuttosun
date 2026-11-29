<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\MediaFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Görselin genişlik başına WebP varyantı (TG-APP-19). Dosya, ana dosyanın diskindedir.
 *
 * @property int $id
 * @property int $media_id
 * @property MediaFormat $format
 * @property int $width
 * @property int $height
 * @property string $path
 * @property int $size
 * @property-read Media|null $media
 */
#[Unguarded]
#[Table(name: 'media_variants')]
class MediaVariant extends Model
{
    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function url(): string
    {
        return Storage::disk($this->media->disk ?? Media::disk())->url($this->path);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'format' => MediaFormat::class,
            'width' => 'integer',
            'height' => 'integer',
            'size' => 'integer',
        ];
    }
}
