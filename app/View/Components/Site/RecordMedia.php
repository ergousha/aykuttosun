<?php

declare(strict_types=1);

namespace App\View\Components\Site;

use App\Domain\Media\MediaRole;
use App\Models\Media;
use Illuminate\Database\Eloquent\Model;

/**
 * Kaydın roldeki ilk yayımlanmış medyası (HasMedia::firstMedia). Model HasMedia kullanmıyorsa veya dosya
 * henüz yayımlanmadıysa null; bileşenler bu durumda hiçbir işaretleme üretmez (TG-APP-21).
 */
final class RecordMedia
{
    public static function first(?Model $record, MediaRole $role): ?Media
    {
        if (! $record instanceof Model || ! method_exists($record, 'firstMedia')) {
            return null;
        }

        $media = $record->firstMedia($role);

        return $media instanceof Media && $media->url() !== null ? $media : null;
    }
}
