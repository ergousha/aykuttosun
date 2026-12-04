<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\EventMedium;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Zoom\ZoomMode;
use App\Models\Event;
use App\Models\TalkSeries;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Etkinlik fabrikası (testler ve senaryo tohumları). Varsayılan: bir hafta sonra 19:00 UTC (22:00 İstanbul) başlayan,
 * 90 dakikalık, başvuruya açık TASLAK Zoom dersi; kontenjan sınırsız, elle onay. Zoom bilgileri sahte ama geçerli
 * biçimdedir (gerçek Zoom'a hiç istek atılmaz, TG-TST-06).
 *
 *     Event::factory()->published()->create()
 *     Event::factory()->published()->capacity(2)->create()
 *     Event::factory()->published()->youtube()->create()
 *     Event::factory()->published()->past()->create()
 *
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    public const string ZOOM_URL = 'https://us02web.zoom.us/j/81234567890?pwd=SahteParolaYalnizcaTest';

    public const string ZOOM_PASSCODE = 'irfan2026';

    public const string ZOOM_MEETING_ID = '812 3456 7890';

    #[\Override]
    protected $model = Event::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $start = Carbon::now()->addWeek()->setTime(19, 0)->toImmutable();

        return [
            'title' => 'Kelâm-ı Kadîm Dersi',
            'summary' => 'Haftalık Zoom dersi; katılım talebiyle.',
            'description' => [['type' => 'paragraph', 'data' => ['text' => 'Ders her hafta Zoom üzerinden yapılır.']]],
            'medium' => EventMedium::Zoom,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(90),
            'registration_required' => true,
            'approval_mode' => ApprovalMode::Manual,
            'zoom_url' => self::ZOOM_URL,
            'zoom_meeting_id' => self::ZOOM_MEETING_ID,
            'zoom_passcode' => self::ZOOM_PASSCODE,
            'joining_note' => 'Derse 5 dakika önce giriş yapınız.',
        ];
    }

    public function published(?Carbon $at = null): static
    {
        return $this->state(fn (): array => [
            'status' => ContentStatus::Published,
            'published_at' => $at ?? Carbon::now()->subMinute(),
        ]);
    }

    public function youtube(?string $url = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'): static
    {
        return $this->state(fn (): array => [
            'title' => 'İrfan Sohbetleri',
            'summary' => 'YouTube canlı yayın.',
            'medium' => EventMedium::YouTube,
            'public_url' => $url,
            'registration_required' => false,
        ]);
    }

    public function inPerson(string $location = 'Konya, Mevlânâ Kültür Merkezi'): static
    {
        return $this->state(fn (): array => [
            'title' => 'Mesnevî Sohbeti (yüz yüze)',
            'medium' => EventMedium::InPerson,
            'location' => $location,
        ]);
    }

    public function startingAt(Carbon $start, int $minutes = 90): static
    {
        return $this->state(fn (): array => [
            'starts_at' => $start->toImmutable(),
            'ends_at' => $start->toImmutable()->addMinutes($minutes),
        ]);
    }

    /** Bir hafta önce yapılmış (bitmiş) etkinlik. */
    public function past(): static
    {
        return $this->startingAt(Carbon::now()->subWeek()->setTime(19, 0));
    }

    public function automaticApproval(): static
    {
        return $this->state(fn (): array => ['approval_mode' => ApprovalMode::Automatic]);
    }

    /** Etkinlik ileride ama son başvuru geçmiş. */
    public function registrationClosed(): static
    {
        return $this->state(fn (): array => ['registration_closes_at' => Carbon::now()->subHour()->toImmutable()]);
    }

    public function cancelled(string $note = 'Hocamızın rahatsızlığı nedeniyle ders ertelendi.'): static
    {
        return $this->state(fn (): array => ['cancelled_at' => Carbon::now()->subHour()->toImmutable(), 'cancellation_note' => $note]);
    }

    public function forSeries(TalkSeries $series): static
    {
        return $this->state(fn (): array => ['talk_series_id' => $series->id, 'title' => $series->title]);
    }

    public function apiEmbedded(string $externalId = '81234567890'): static
    {
        return $this->state(fn (): array => [
            'medium' => EventMedium::Zoom,
            'zoom_mode' => ZoomMode::ApiEmbedded,
            'zoom_external_id' => $externalId,
            'zoom_meeting_id' => $externalId,
            'zoom_settings_synced_at' => Carbon::now()->toImmutable(),
        ]);
    }
}
