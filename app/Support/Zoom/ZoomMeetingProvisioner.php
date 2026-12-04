<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Events\EventSchedule;
use App\Exceptions\ZoomException;
use App\Models\Event;
use Carbon\CarbonImmutable;

/**
 * Zoom API toplantı oluşturma ve senkronizasyon servisi (#66, Epic #41).
 *
 * - `POST /v2/users/{host}/meetings` ile güvenlik bayrakları (`approval_type: 1`, `allow_multiple_devices: false`,
 *   `use_pmi: false`, `join_before_host: false`, `registrants_confirmation_email: false`) uygulanır.
 * - Hemen ardından `PATCH /v2/meetings/{id}` ile `registrants_confirmation_email: false` garantilenir.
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

        // Takip PATCH çağrısı: Zoom'un onay e-postasını kesin olarak kapalı tuttuğunu garanti eder (#66).
        $this->client->updateMeeting($meetingId, [
            'settings' => $this->securitySettings(),
        ]);

        $event->forceFill([
            'zoom_external_id' => $meetingId,
            'zoom_meeting_id' => $meetingId,
            'zoom_url' => $created['join_url'],
            'zoom_passcode' => $created['password'] !== '' ? $created['password'] : null,
            'zoom_settings_synced_at' => CarbonImmutable::now(),
        ]);
        $event->saveQuietly();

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

        $this->client->updateMeeting($event->zoom_external_id, $this->meetingPayload($event));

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

        $event->forceFill([
            'zoom_settings_synced_at' => CarbonImmutable::now(),
        ]);
        $event->saveQuietly();

        return $event;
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
            'allow_multiple_devices' => false,
            'use_pmi' => false,
            'join_before_host' => false,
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
