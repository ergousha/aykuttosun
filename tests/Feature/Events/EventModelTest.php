<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventStatus;
use App\Domain\Events\RegistrationClosure;
use App\Domain\Publishing\ContentStatus;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\TalkSeries;
use App\Support\Content\ContentModels;
use App\Support\Events\CapacityGuard;
use App\Support\PageCache\PageCache;
use Database\Factories\EventFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
| Etkinlik modeli (İG §4.7.1; docs/kararlar.md K-D0-01): mecra kuralları, şifreli Zoom bilgileri (TG-CFG-09),
| gizli alanlar (TG-APP-14), zaman kuralları, yaklaşan/geçmiş, içerik türü.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('"etkinlik" içerik türüne ve morph takma adına bağlıdır; sürüm ve denetim kaydı tutulur', function (): void {
    $event = Event::factory()->published()->create();

    expect(ContentType::Etkinlik->modelClass())->toBe(Event::class)
        ->and($event->getMorphClass())->toBe('etkinlik')
        ->and(ContentType::tryFromModel($event))->toBe(ContentType::Etkinlik)
        ->and(app(ContentModels::class)->find(ContentType::Etkinlik, $event->id)?->is($event))->toBeTrue()
        ->and($event->latestRevision()?->revisionable_type)->toBe('etkinlik')
        ->and(AuditLog::query()->where('auditable_type', 'etkinlik')->where('auditable_id', $event->id)->exists())->toBeTrue()
        ->and($event->slug)->toBe('kelam-i-kadim-dersi-2026-12-02')
        ->and($event->path())->toBe('/etkinlik/kelam-i-kadim-dersi-2026-12-02');
});

test('haftalık aynı adlı etkinliklerin kısa adları İstanbul tarihiyle ayrışır; kayıtlı adres değişmez', function (): void {
    $first = Event::factory()->startingAt(Carbon::parse('2026-12-02 21:30', 'UTC'))->create();
    $second = Event::factory()->startingAt(Carbon::parse('2026-12-09 19:00', 'UTC'))->create();

    $first->update(['starts_at' => Carbon::parse('2026-12-03 19:00', 'UTC'), 'ends_at' => Carbon::parse('2026-12-03 20:00', 'UTC')]);

    expect($first->slug)->toBe('kelam-i-kadim-dersi-2026-12-03')
        ->and($second->slug)->toBe('kelam-i-kadim-dersi-2026-12-09')
        ->and($first->refresh()->slug)->toBe('kelam-i-kadim-dersi-2026-12-03');
})->group('TG-APP-08');

test('Zoom bilgileri veritabanında şifreli, modelde çözülmüş; toArray/toJson hiç içermez', function (): void {
    $event = Event::factory()->published()->create();
    $raw = DB::table('events')->where('id', $event->id)->first();

    expect($raw->zoom_url)->not->toContain('zoom.us')
        ->and($raw->zoom_passcode)->not->toBe(EventFactory::ZOOM_PASSCODE)
        ->and($raw->zoom_meeting_id)->not->toContain('812')
        ->and($event->refresh()->zoom_url)->toBe(EventFactory::ZOOM_URL)
        ->and($event->zoomAccess()?->passcode)->toBe(EventFactory::ZOOM_PASSCODE)
        ->and($event->zoomAccess()?->meetingId)->toBe(EventFactory::ZOOM_MEETING_ID)
        ->and($event->toArray())->not->toHaveKeys(Event::PRIVATE_ATTRIBUTES)
        ->and($event->toJson())->not->toContain('zoom.us')->not->toContain(EventFactory::ZOOM_PASSCODE)->not->toContain('5 dakika önce');
})->group('TG-CFG-09', 'TG-APP-14');

test('mecra kuralları kayıtta uygulanır', function (): void {
    $youtube = Event::factory()->youtube()->create(['registration_required' => true]);
    $zoom = Event::factory()->create(['registration_required' => false, 'public_url' => 'https://www.youtube.com/watch?v=x']);
    $switched = Event::factory()->create();
    $switched->update(['medium' => EventMedium::Other, 'location' => '  Instagram Canlı  ', 'public_url' => 'https://www.instagram.com/aykuttosun/live']);

    expect($youtube->registration_required)->toBeFalse()
        ->and($youtube->zoom_url)->toBeNull()
        ->and($youtube->zoomAccess())->toBeNull()
        ->and($youtube->public_url)->toBe('https://www.youtube.com/watch?v=dQw4w9WgXcQ')
        ->and($zoom->registration_required)->toBeTrue()
        ->and($zoom->public_url)->toBeNull()
        ->and($switched->refresh()->zoom_url)->toBeNull()
        ->and($switched->zoom_passcode)->toBeNull()
        ->and($switched->location)->toBe('Instagram Canlı')
        ->and($switched->placeName())->toBe('Instagram Canlı')
        ->and($youtube->placeName())->toBe('YouTube');
})->group('TG-APP-14');

test('geçersiz bağlantı, eksik yer ve zaman hataları Türkçe alan hatası olarak döner', function (array $attributes, string $field): void {
    try {
        Event::factory()->create($attributes);
        $this->fail('Doğrulama hatası bekleniyordu.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey($field);
    }
})->with([
    'youtube dışı izleme bağlantısı' => [['medium' => EventMedium::YouTube, 'public_url' => 'https://example.test/canli'], 'public_url'],
    'http izleme bağlantısı' => [['medium' => EventMedium::Other, 'public_url' => 'http://example.test/canli'], 'public_url'],
    'zoom dışı katılım bağlantısı' => [['zoom_url' => 'https://meet.example.test/x'], 'zoom_url'],
    'yersiz yüz yüze' => [['medium' => EventMedium::InPerson, 'location' => ' '], 'location'],
    'bitiş başlangıçtan önce' => [['ends_at' => Carbon::parse('2026-12-01 10:00', 'UTC')], 'ends_at'],
    'başlıksız' => [['title' => '  '], 'title'],
    'başlangıçsız' => [['starts_at' => null], 'starts_at'],
]);

test('kontenjan 0 sınırsız sayılır; iptal kaldırılınca iptal notu da silinir', function (): void {
    $event = Event::factory()->cancelled()->create(['capacity' => 0]);

    expect($event->capacity)->toBeNull()
        ->and($event->cancellation_note)->not->toBeNull();

    $event->update(['cancelled_at' => null]);

    expect($event->refresh()->cancellation_note)->toBeNull()
        ->and($event->isCancelled())->toBeFalse();
});

test('yaklaşan ve geçmiş etkinlikler sorgu anında ayrılır; bitişsiz etkinlik varsayılan süreyle', function (): void {
    $upcoming = Event::factory()->published()->create();
    $past = Event::factory()->published()->past()->create();
    $openEnded = Event::factory()->published()->create(['starts_at' => Carbon::parse('2026-11-25 08:30', 'UTC'), 'ends_at' => null]);
    $draft = Event::factory()->create();

    $visibleUpcoming = Event::query()->visible()->upcoming()->ordered()->pluck('id')->all();

    expect($visibleUpcoming)->toBe([$openEnded->id, $upcoming->id])
        ->and(Event::query()->past()->pluck('id')->all())->toBe([$past->id])
        ->and(Event::query()->upcoming()->pluck('id')->all())->toContain($draft->id);

    Carbon::setTestNow(Carbon::parse('2026-11-25 10:30:00', 'UTC'));

    expect(Event::query()->visible()->upcoming()->pluck('id')->all())->toBe([$upcoming->id])
        ->and(Event::query()->past()->pluck('id')->all())->toEqualCanonicalizing([$past->id, $openEnded->id]);
});

test('durum ve form kapanma nedeni onaylı sayısına ve zamana göre hesaplanır; listede N+1 yok', function (): void {
    $event = Event::factory()->published()->capacity(1)->create();

    expect($event->eventStatus())->toBe(EventStatus::RegistrationOpen)
        ->and($event->availability()->closure())->toBeNull();

    $registration = EventRegistration::factory()->for($event)->create();
    app(CapacityGuard::class)->approve($registration);

    $loaded = Event::query()->withApprovedCount()->findOrFail($event->id);

    expect($loaded->approved_registrations_count)->toBe(1)
        ->and($loaded->eventStatus())->toBe(EventStatus::Full)
        ->and($loaded->availability()->closure())->toBe(RegistrationClosure::Full)
        ->and($event->refresh()->approvedCount())->toBe(1)
        ->and(new Event(['title' => 'Kaydedilmemiş'])->approvedCount())->toBe(0)
        ->and($event->eventStatus(Carbon::parse('2026-12-03', 'UTC')))->toBe(EventStatus::Completed);
})->group('TG-APP-16');

test('ileri tarihli başvuru penceresi ve başlangıç anlarında tam sayfa önbelleği kendiliğinden yenilenir', function (): void {
    Event::factory()->published()->create([
        'registration_opens_at' => Carbon::parse('2026-11-26 09:00', 'UTC'),
        'starts_at' => Carbon::parse('2026-11-27 19:00', 'UTC'),
        'ends_at' => Carbon::parse('2026-11-27 20:30', 'UTC'),
    ]);
    $cache = app(PageCache::class);
    $before = $cache->version();

    Carbon::setTestNow(Carbon::parse('2026-11-26 09:00:01', 'UTC'));
    $afterOpening = $cache->version();

    Carbon::setTestNow(Carbon::parse('2026-11-27 19:00:01', 'UTC'));
    $afterStart = $cache->version();

    expect($afterOpening)->toBeGreaterThan($before)
        ->and($afterStart)->toBeGreaterThan($afterOpening);
})->group('TG-APP-24');

test('seri ilişkisi ve vitrin kartı', function (): void {
    $series = TalkSeries::query()->create(['title' => 'İrfan Sohbetleri', 'status' => ContentStatus::Published]);
    $event = Event::factory()->forSeries($series)->published()->create(['summary' => null, 'description' => null]);

    expect($event->talkSeries?->is($series))->toBeTrue()
        ->and($event->showcaseTitle())->toBe('İrfan Sohbetleri')
        ->and($event->showcaseExcerpt(100))->toBe('2 Aralık 2026 Çarşamba · Zoom')
        ->and($event->showcaseUrl())->toBe($event->path())
        ->and($series->refresh()->id)->toBe($event->talk_series_id);

    $event->update(['summary' => 'Kısa tanıtım.']);

    expect($event->showcaseExcerpt(100))->toBe('Kısa tanıtım.');
});

test('kopyalanan etkinlik kaynağına bağlıdır; kalıcı silinen kaynak bağı boşaltır', function (): void {
    $source = Event::factory()->create();
    $copy = Event::factory()->create(['copied_from_id' => $source->id]);

    expect($copy->copiedFrom?->is($source))->toBeTrue();

    $source->forceDelete();

    expect($copy->refresh()->copied_from_id)->toBeNull();
});

test('arama metni başlık, özet, açıklama ve yeri kapsar', function (): void {
    $event = Event::factory()->inPerson('Konya, Mevlânâ Kültür Merkezi')->create(['summary' => 'İrfân meclisi']);

    expect($event->search_text)->toContain('irfan meclisi')->toContain('mevlana kültür merkezi');
})->group('TG-DB-06');
