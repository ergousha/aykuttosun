<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Media\MediaStatus;
use App\Models\Media;
use App\Support\Media\MediaProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/**
 * Büyük yüklemelerin işlenmesi (TG-APP-19). database kuyruğu zamanlayıcıyla her dakika boşaltılır
 * (K-AD-01); iş sunucunun 60 sn sınırı içinde kalacak şekilde tek dosya işler.
 */
#[Timeout(50)]
#[Tries(2)]
final class ProcessMedia implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $mediaId) {}

    public function handle(MediaProcessor $processor): void
    {
        $media = Media::withTrashed()->find($this->mediaId);

        if ($media instanceof Media && $media->status === MediaStatus::Pending) {
            $processor->process($media);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $media = Media::withTrashed()->find($this->mediaId);

        if ($media instanceof Media && $media->status === MediaStatus::Pending) {
            app(MediaProcessor::class)->markFailed($media, 'Dosya işlenirken zaman aşımı veya hata oluştu.');
        }
    }
}
