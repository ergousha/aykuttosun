<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * İşleme durumu. Yalnızca Ready durumundaki dosya public/media altında yayımlanmıştır.
 */
enum MediaStatus: string
{
    case Pending = 'pending';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'İşleniyor',
            self::Ready => 'Hazır',
            self::Failed => 'Hatalı',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Ready => 'success',
            self::Failed => 'danger',
        };
    }
}
