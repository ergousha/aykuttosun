<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSchedule;
use App\Domain\Zoom\ZoomMode;
use App\Exceptions\ZoomException;
use App\Models\Event;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Zoom API toplantı oluşturma ve senkronizasyon servisi (#66, #75, Epic #41).
 *
 * - `POST /v2/users/{host}/meetings` ile toplantı ayarları (`approval_type: 1`, `allow_multiple_devices: true`,
 *   `use_pmi: false`, `join_before_host: true`, `jbh_time: 0`, `waiting_room: false`, `mute_upon_entry: true`,
 *   `registrants_confirmation_email: false`) uygulanır.
 * - Hemen ardından `PATCH /v2/meetings/{id}` ile aynı ayarların Zoom tarafında kesinleştiği garanti edilir.
 * - Tarih/saat veya başlık değişikliklerinde `PATCH`, iptalde `DELETE` ile Zoom senkronize edilir.
 */
final readonly class ZoomMeetingProvisioner
{
    public const string TIMEZONE = 'Europe/Istanbul';

    private const int MIN_DURATION_MINUTES = 15;

    private const int MAX_DURATION_MINUTES = 1440;

    public function __construct(
        private ZoomConfig $config,
        private ZoomClient $client,
    ) {}

    public function provision(Event $event): Event
    {
        if (! $event->isApiEmbeddedZoom()) {
            return $event;
        }

        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            throw ZoomException::notConfigured();
        }

        $created = $this->client->createMeeting($this->meetingPayload($event));
        $meetingId = $created['id'];

        $event->forceFill([
            'zoom_external_id' => $meetingId,
            'zoom_meeting_id' => $meetingId,
            'zoom_url' => $created['join_url'],
            'zoom_passcode' => $created['password'] !== '' ? $created['password'] : null,
            'zoom_settings_synced_at' => null,
        ]);
        $event->saveQuietly();

        try {
            // Takip PATCH çağrısı (en iyi çaba): Zoom'un onay e-postasını kesin olarak kapalı tuttuğunu garanti eder (#66).
            $this->client->updateMeeting($meetingId, [
                'settings' => $this->securitySettings(),
            ]);

            $event->forceFill([
                'zoom_settings_synced_at' => CarbonImmutable::now(),
            ]);
            $event->saveQuietly();
        } catch (ZoomException $exception) {
            report($exception);
        }

        return $event;
    }

    public function syncSchedule(Event $event): Event
    {
        if (! $event->isApiEmbeddedZoom() || $event->zoom_external_id === null) {
            return $event;
        }

        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            throw ZoomException::notConfigured();
        }

        try {
            $this->client->updateMeeting($event->zoom_external_id, $this->meetingPayload($event));
        } catch (ZoomException $exception) {
            // Toplantı Zoom tarafında silindiyse (404) yeni toplantı açarak kendi kendini onarır.
            if ($exception->status === 404) {
                $this->clearExternalFields($event);

                return $this->provision($event);
            }

            throw $exception;
        }

        $event->forceFill([
            'zoom_settings_synced_at' => CarbonImmutable::now(),
        ]);
        $event->saveQuietly();

        return $event;
    }

    public function handleCancellation(Event $event): Event
    {
        if (! $event->isApiEmbeddedZoom() || $event->zoom_external_id === null) {
            return $event;
        }

        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            return $event;
        }

        $this->client->deleteMeeting($event->zoom_external_id);
        $this->clearExternalFields($event);

        return $event;
    }

    /**
     * Etkinlik `api_embedded` kipinden veya Zoom mecrasından ayrıldığında eski Zoom toplantısını temizler.
     */
    public function deleteExternalMeeting(string $externalMeetingId): void
    {
        if (trim($externalMeetingId) === '') {
            return;
        }

        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            return;
        }

        $this->client->deleteMeeting($externalMeetingId);
    }

    /**
     * Yaklaşan (henüz bitmemiş ve iptal edilmemiş) gömülü Zoom toplantılarını güncel ayarlarla eşitler (#75).
     *
     * @return array{synced: int, failed: int}
     *
     * @throws ZoomException
     */
    public function syncUpcomingMeetings(?DateTimeInterface $now = null): array
    {
        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            throw ZoomException::notConfigured();
        }

        $nowUtc = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $openEndedCutoff = $nowUtc->subMinutes(EventSchedule::OPEN_ENDED_MINUTES);

        $events = Event::query()
            ->where('medium', EventMedium::Zoom->value)
            ->where('zoom_mode', ZoomMode::ApiEmbedded->value)
            ->whereNotNull('zoom_external_id')
            ->whereNull('cancelled_at')
            ->where(static function (Builder $query) use ($nowUtc, $openEndedCutoff): void {
                $query->where('ends_at', '>', $nowUtc)
                    ->orWhere(static function (Builder $openEnded) use ($openEndedCutoff): void {
                        $openEnded->whereNull('ends_at')
                            ->where('starts_at', '>', $openEndedCutoff);
                    });
            })
            ->orderBy('starts_at')
            ->get();

        $synced = 0;
        $failed = 0;

        foreach ($events as $event) {
            if ($event->eventSchedule()->isOver($nowUtc)) {
                continue;
            }

            try {
                $this->syncSchedule($event);
                $synced++;
            } catch (ZoomException $exception) {
                report($exception);
                $failed++;
            }
        }

        return ['synced' => $synced, 'failed' => $failed];
    }

    private function clearExternalFields(Event $event): void
    {
        $event->forceFill([
            'zoom_external_id' => null,
            'zoom_meeting_id' => null,
            'zoom_url' => null,
            'zoom_passcode' => null,
            'zoom_settings_synced_at' => null,
        ]);
        $event->saveQuietly();
    }

    /**
     * @return array<string, mixed>
     */
    private function meetingPayload(Event $event): array
    {
        return [
            'topic' => $event->title,
            'type' => 2,
            'start_time' => $event->starts_at->setTimezone(self::TIMEZONE)->format('Y-m-d\TH:i:s'),
            'duration' => $this->durationMinutes($event),
            'timezone' => self::TIMEZONE,
            'settings' => $this->securitySettings(),
        ];
    }

    /**
     * @return array<string, bool|int>
     */
    private function securitySettings(): array
    {
        return [
            'approval_type' => 1,
            'allow_multiple_devices' => true,
            'use_pmi' => false,
            'join_before_host' => true,
            'jbh_time' => 0,
            'waiting_room' => false,
            'mute_upon_entry' => true,
            'registrants_confirmation_email' => false,
            'registrants_email_notification' => false,
        ];
    }

    private function durationMinutes(Event $event): int
    {
        $end = $event->eventSchedule()->effectiveEndsAt();
        $minutes = (int) round($event->starts_at->diffInMinutes($end));

        if ($minutes <= 0) {
            return EventSchedule::OPEN_ENDED_MINUTES;
        }

        return min(self::MAX_DURATION_MINUTES, max(self::MIN_DURATION_MINUTES, $minutes));
    }
}
