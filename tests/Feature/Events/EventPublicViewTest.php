<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Events\EventStatus;
use App\Domain\Events\RegistrationClosure;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\TalkSeries;
use App\Support\Events\CapacityGuard;
use App\Support\Events\EventPublicView;
use Database\Factories\EventFactory;
use Illuminate\Support\Carbon;
use Tests\Support\Media\CreatesMedia;

/*
| Ziyaretçiye giden tek etkinlik biçimi (TG-APP-14; docs/kararlar.md K-D0-01). Zoom bağlantısı, toplantı kimliği,
| şifresi ve katılım notu hiçbir alanda yer almaz.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('Zoom bilgileri ve katılım notu ziyaretçi biçiminin hiçbir yerinde yok', function (): void {
    $event = Event::factory()->published()->create();
    $view = EventPublicView::fromModel($event);
    $json = (string) json_encode($view, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $dump = print_r($view, true);

    foreach ([EventFactory::ZOOM_URL, 'zoom.us', EventFactory::ZOOM_PASSCODE, EventFactory::ZOOM_MEETING_ID, '5 dakika önce'] as $secret) {
        expect($json)->not->toContain($secret)
            ->and($dump)->not->toContain($secret);
    }

    expect(array_keys($view->toArray()))->not->toContain('zoom_url')
        ->and($json)->not->toContain('zoom_')
        ->and($view->medium)->toBe(EventMedium::Zoom)
        ->and($view->publicUrl)->toBeNull()
        ->and($view->place)->toBe('Zoom');
})->group('TG-APP-14');

test('başvuruya açık Zoom etkinliği: durum, son başvuru, form ayarları', function (): void {
    $event = Event::factory()->published()->create(['note_required' => true, 'offers_continuation' => true]);
    $array = EventPublicView::fromModel($event)->toArray();

    expect($array['status'])->toBe('registration_open')
        ->and($array['status_label'])->toBe('Başvuruya Açık')
        ->and($array['starts_at'])->toBe('2026-12-02T19:00:00Z')
        ->and($array['ends_at'])->toBe('2026-12-02T20:30:00Z')
        ->and($array['registration'])->toBe([
            'required' => true,
            'open' => true,
            'closed_reason' => null,
            'closed_message' => null,
            'closes_at' => '2026-12-02T19:00:00Z',
            'note_required' => true,
            'offers_continuation' => true,
        ])
        ->and($array['path'])->toBe($event->path())
        ->and($array['cover_url'])->toBeNull();
})->group('TG-APP-14', 'TG-APP-16');

test('kontenjan dolunca form kapalı ve "Kontenjan dolmuştur"', function (): void {
    $event = Event::factory()->published()->capacity(1)->create();
    app(CapacityGuard::class)->approve(EventRegistration::factory()->for($event)->create());

    $view = EventPublicView::fromModel(Event::query()->withApprovedCount()->findOrFail($event->id));

    expect($view->status)->toBe(EventStatus::Full)
        ->and($view->registrationOpen)->toBeFalse()
        ->and($view->closure)->toBe(RegistrationClosure::Full)
        ->and($view->toArray()['registration']['closed_message'])->toBe('Kontenjan dolmuştur.');
})->group('TG-APP-16');

test('YouTube etkinliği izleme bağlantısını verir, kayıt istemez; iptal notu yalnızca iptalde', function (): void {
    $youtube = EventPublicView::fromModel(Event::factory()->published()->youtube()->create());
    $cancelled = EventPublicView::fromModel(Event::factory()->published()->cancelled()->create());

    expect($youtube->publicUrl)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and($youtube->registrationRequired)->toBeFalse()
        ->and($youtube->closure)->toBe(RegistrationClosure::NotRequired)
        ->and($youtube->toArray()['registration']['closed_message'])->toBeNull()
        ->and($youtube->registrationClosesAt)->toBeNull()
        ->and($youtube->time->summary($youtube->place))->toBe('Çarşamba · 22:00–23:30 · YouTube')
        ->and($cancelled->status)->toBe(EventStatus::Cancelled)
        ->and($cancelled->cancelled)->toBeTrue()
        ->and($cancelled->cancellationNote)->toBe('Hocamızın rahatsızlığı nedeniyle ders ertelendi.');
})->group('TG-APP-14');

test('seri yalnızca görünürse bağlanır; kapak görseli verilir', function (): void {
    $visible = TalkSeries::query()->create(['title' => 'İrfan Sohbetleri', 'status' => ContentStatus::Published]);
    $hidden = TalkSeries::query()->create(['title' => 'Gizli Seri']);
    $event = Event::factory()->published()->forSeries($visible)->create();
    $cover = CreatesMedia::make(MediaType::Image);
    $event->syncMedia(MediaRole::Cover, $cover);

    $view = EventPublicView::fromModel($event->refresh());

    expect($view->talkSeries)->toBe(['title' => 'İrfan Sohbetleri', 'path' => $visible->path()])
        ->and($view->cover?->is($cover))->toBeTrue()
        ->and($view->toArray()['cover_url'])->toBe($cover->url())
        ->and(EventPublicView::fromModel(Event::factory()->published()->forSeries($hidden)->create())->talkSeries)->toBeNull();
})->group('TG-APP-14');
