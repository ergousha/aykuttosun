<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\ZoomException;
use App\Support\Zoom\ZoomClient;
use App\Support\Zoom\ZoomConfig;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * KVKK anonimleştirme sonrası Zoom tarafındaki registrant kaydını siler (#67, TG-SEC-15).
 *
 * Kuyruk yükünde kişisel veri tutulmaz; yalnızca Zoom toplantı numarası ve registrant kimliği taşınır.
 */
#[Backoff(30)]
#[Tries(3)]
final class DeleteZoomRegistrant implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $meetingId,
        public readonly string $registrantId,
    ) {}

    public function handle(ZoomClient $client, ZoomConfig $config): void
    {
        if (! $config->isEnabled() || ! $config->hasOAuthCredentials()) {
            return;
        }

        if (trim($this->meetingId) === '' || trim($this->registrantId) === '') {
            return;
        }

        try {
            $client->deleteRegistrant($this->meetingId, $this->registrantId);
        } catch (ZoomException $exception) {
            if ($exception->isTransient()) {
                throw $exception;
            }

            Log::warning('KVKK temizliğinde Zoom registrant kaydı silinemedi (kalıcı yanıt).', [
                'zoom_meeting_id' => $this->meetingId,
                'status' => $exception->status,
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('KVKK temizliğinde Zoom registrant silme işi tüm denemelerde başarısız oldu.', [
            'zoom_meeting_id' => $this->meetingId,
            'status' => $exception instanceof ZoomException ? $exception->status : null,
            'exception' => $exception::class,
        ]);
    }
}
