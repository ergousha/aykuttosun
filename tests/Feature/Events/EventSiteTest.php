<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Events\EventSettings;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\ContactChannel;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\TalkSeries;
use App\Support\Events\CapacityGuard;
use App\Support\PageCache\PageCache;
use Database\Factories\EventFactory;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Support\Carbon;
use Tests\Support\Events\EventFixtures;

/*
| Ziyaretçi etkinlik sayfaları (D1; İG §4.7.1, plan §4.12; docs/kararlar.md K-D1-01, K-D1-02): /etkinlikler,
| /etkinlik/{slug}, önizleme, site haritası, tam sayfa önbelleği ve Zoom gizliliği (TG-APP-14).
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    config(['page-cache.enabled' => true]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/** Zoom'a ait gizli değerler: hiçbir ziyaretçi yanıtında geçmemeli. */
const EVENT_SECRETS = [EventFactory::ZOOM_URL, 'zoom.us', EventFactory::ZOOM_PASSCODE, EventFactory::ZOOM_MEETING_ID, '5 dakika önce giriş'];

function eventHtml(string $html): string
{
    return (string) preg_replace('/\s+/', ' ', $html);
}

test('/etkinlikler yaklaşan görünür etkinlikleri başlangıç sırasıyla eski satır biçiminde listeler', function (): void {
    $later = Event::factory()->published()->startingAt(Carbon::parse('2026-12-09 19:00', 'UTC'))->create(['title' => 'Sonraki Ders']);
    $sooner = Event::factory()->published()->youtube()->startingAt(Carbon::parse('2026-11-26 19:00', 'UTC'))->create();
    Event::factory()->create(['title' => 'Taslak Etkinlik']);
    Event::factory()->published()->past()->create(['title' => 'Geçmiş Ders']);
    Event::factory()->published(Carbon::parse('2026-11-30'))->create(['title' => 'Zamanlanmış Duyuru', 'status' => ContentStatus::Scheduled]);

    $html = eventHtml((string) $this->get('/etkinlikler')->assertOk()->getContent());

    expect($html)
        ->toContain('<title>Etkinlikler | Aykut Tosun</title>')
        ->toContain('<h1>Etkinlikler</h1>')
        ->toContain('<p>Seminerler, sohbet meclisleri ve eğitim programları.</p>')
        ->toContain('Yaklaşan etkinlikler</h2>')
        ->toContain('<div class="event-date"> <b>26</b><small>Kas 2026</small> </div>')
        ->toContain('<small>Perşembe · 22:00–23:30 · YouTube</small>')
        ->toContain('href="'.$sooner->path().'"')
        ->toContain('<small>Çarşamba · 22:00–23:30 · Zoom</small>')
        ->toContain('data-test="katilim-talebi-olustur">Katılım Talebi Oluştur</a>')
        ->toContain('href="'.$later->path().'/katilim"')
        ->toContain('"@type":"Event"')
        ->toContain(EventSettings::LEGACY_INFO_TEXT)
        ->not->toContain('Taslak Etkinlik')
        ->not->toContain('Geçmiş Ders')
        ->not->toContain('Zamanlanmış Duyuru')
        ->and(strpos($html, $sooner->path()))->toBeLessThan(strpos($html, $later->path()));
})->group('TG-APP-14');

test('yaklaşan etkinlik yokken ayardaki bilgilendirme metni ve okulun kanalları görünür', function (): void {
    app(Settings::class)->set(EventSettings::EMPTY_MESSAGE, 'Yeni dönem programı yakında duyurulacak.');
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Instagram, 'label' => 'Instagram', 'url' => 'https://www.instagram.com/ornek/']);
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::WhatsApp, 'label' => 'WhatsApp', 'handle' => '+90 555 000 00 09']);

    $html = eventHtml((string) $this->get('/etkinlikler')->assertOk()->getContent());

    expect($html)->toContain('data-test="etkinlik-yok"')
        ->toContain('<p>Yeni dönem programı yakında duyurulacak.</p>')
        ->toContain('href="https://www.instagram.com/ornek/"')
        ->toContain('wa.me/905550000009')
        ->not->toContain('data-test="etkinlik-listesi"');
});

test('Zoom bağlantısı, kimliği, şifresi ve katılım notu hiçbir ziyaretçi yanıtında yoktur', function (): void {
    EventFixtures::consent();
    $event = Event::factory()->published()->create();
    $draft = Event::factory()->create(['title' => 'Taslak Zoom']);
    $preview = app(PreviewUrl::class)->generate(ContentType::Etkinlik->value, $draft->id);

    $responses = [
        $this->get('/etkinlikler')->assertOk(),
        $this->get($event->path())->assertOk(),
        $this->get($event->path().'/katilim')->assertOk(),
        $this->get('/sitemap.xml')->assertOk(),
        $this->get($preview)->assertOk(),
    ];

    $this->post($event->path().'/katilim', EventFixtures::form())->assertRedirect($event->path().'/katilim/alindi');
    $responses[] = $this->get($event->path().'/katilim/alindi')->assertOk();

    foreach ($responses as $response) {
        foreach (EVENT_SECRETS as $secret) {
            expect((string) $response->getContent())->not->toContain($secret);
        }
    }

    expect((string) $this->get($event->path())->getContent())->toContain('Zoom bağlantısı sitede yayımlanmaz');
})->group('TG-APP-14');

test('etkinlik sayfası: tarih, saat, mecra, seri, açıklama, JSON-LD Event; görünmeyen etkinlik 404', function (): void {
    $series = TalkSeries::query()->create(['title' => 'Kelâm-ı Kadîm Dersi', 'slug' => 'kelam-i-kadim', 'summary' => 'Kısa.', 'status' => ContentStatus::Published]);
    $event = Event::factory()->published()->forSeries($series)->create(['note_required' => true]);

    $html = eventHtml((string) $this->get($event->path())->assertOk()->assertHeader('X-Page-Cache', 'MISS')->getContent());

    expect($event->slug)->toBe('kelam-i-kadim-dersi-2026-12-02')
        ->and($html)
        ->toContain('<title>Kelâm-ı Kadîm Dersi – Etkinlik | Aykut Tosun</title>')
        ->toContain('<a href="/etkinlikler" data-test="breadcrumb-link">Etkinlikler</a>')
        ->toContain('2 Aralık 2026 Çarşamba')
        ->toContain('22:00–23:30')
        ->toContain('<a href="/sohbet/kelam-i-kadim">Kelâm-ı Kadîm Dersi</a>')
        ->toContain('Başvuruya Açık')
        ->toContain('Ders her hafta Zoom üzerinden yapılır.')
        ->toContain('"@type":"Event"')
        ->toContain('"eventAttendanceMode":"https://schema.org/OnlineEventAttendanceMode"')
        ->toContain('"location":{"@type":"VirtualLocation","url":"'.url('/etkinlik/kelam-i-kadim-dersi-2026-12-02').'"}')
        ->toContain('"startDate":"2026-12-02T22:00:00+03:00","eventStatus"')
        ->toContain('"endDate":"2026-12-02T23:30:00+03:00"')
        ->not->toContain('name="_token"');

    $this->get('/etkinlik/olmayan-etkinlik')->assertNotFound();
    $this->get(Event::factory()->create()->path())->assertNotFound();
});

test('form kapalıysa nedeni gösterilir: kontenjan dolu, son başvuru geçti, iptal; YouTube izleme bağlantısı', function (): void {
    $full = Event::factory()->published()->capacity(2)->create(['title' => 'Dolu Ders']);
    EventRegistration::factory()->for($full)->phone(1)->approved()->create();
    EventRegistration::factory()->for($full)->phone(2)->approved()->create();
    $closed = Event::factory()->published()->registrationClosed()->create(['title' => 'Kapanan Ders']);
    $cancelled = Event::factory()->published()->cancelled()->create(['title' => 'İptal Ders']);
    $youtube = Event::factory()->published()->youtube()->create();

    expect(eventHtml((string) $this->get($full->path())->getContent()))->toContain('Kontenjan dolmuştur.')->toContain('Kontenjan Doldu')->not->toContain('data-test="katilim-talebi-olustur"')
        ->and(eventHtml((string) $this->get($closed->path())->getContent()))->toContain('Son başvuru tarihi geçmiştir.')
        ->and(eventHtml((string) $this->get($cancelled->path())->getContent()))->toContain('Bu etkinlik iptal edilmiştir.')->toContain('Hocamızın rahatsızlığı')->toContain('"eventStatus":"https://schema.org/EventCancelled"')
        ->and(eventHtml((string) $this->get($youtube->path())->getContent()))->toContain('href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"')->not->toContain('Katılım Talebi Oluştur');

    $list = eventHtml((string) $this->get('/etkinlikler')->getContent());

    expect($list)->toContain('Kontenjan dolmuştur.')->toContain('Son başvuru tarihi geçmiştir.')->toContain('İptal Edildi')->toContain('YouTube’da izle');
});

test('etkinlik sayfası önbellekten sunulur; onay kontenjanı doldurunca liste ve sayfa hemen güncellenir', function (): void {
    $event = Event::factory()->published()->capacity(1)->create();
    $registration = EventRegistration::factory()->for($event)->create();

    $this->get($event->path())->assertHeader('X-Page-Cache', 'MISS')->assertHeaderMissing('Set-Cookie');
    $this->get($event->path())->assertHeader('X-Page-Cache', 'HIT');
    $this->get('/etkinlikler')->assertHeader('X-Page-Cache', 'MISS');

    app(CapacityGuard::class)->approve($registration);

    $this->get($event->path())->assertHeader('X-Page-Cache', 'MISS')->assertSee('Kontenjan dolmuştur.');
    $this->get('/etkinlikler')->assertHeader('X-Page-Cache', 'MISS')->assertSee('Kontenjan dolmuştur.');
})->group('TG-APP-24');

test('biten etkinlik listeden ve site haritasından kendiliğinden düşer (önbellekli sayfada da)', function (): void {
    $event = Event::factory()->published()->startingAt(Carbon::parse('2026-11-25 12:00', 'UTC'), 60)->create(['title' => 'Bugünkü Ders']);

    $this->get('/etkinlikler')->assertSee('Bugünkü Ders');
    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('/etkinlikler</loc>')->toContain($event->path());

    Carbon::setTestNow(Carbon::parse('2026-11-25 13:01', 'UTC'));

    $this->get('/etkinlikler')->assertDontSee('Bugünkü Ders')->assertSee('data-test="etkinlik-yok"', false);
    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('/etkinlikler</loc>')->not->toContain($event->path());
    $this->get($event->path())->assertOk()->assertSee('Tamamlandı');
})->group('TG-APP-24');

test('site haritası /etkinlikler adresini eski sırasında (podcastlerden sonra) ve yaklaşan etkinlikleri içerir', function (): void {
    $event = Event::factory()->published()->create();
    Event::factory()->create(['title' => 'Taslak']);

    $xml = (string) $this->get('/sitemap.xml')->assertOk()->getContent();

    expect(strpos($xml, '/podcastler</loc>'))->toBeLessThan(strpos($xml, '/etkinlikler</loc>'))
        ->and(strpos($xml, '/etkinlikler</loc>'))->toBeLessThan(strpos($xml, '/kitaplar</loc>'))
        ->and($xml)->toContain($event->path().'</loc>')
        ->and(substr_count($xml, '/etkinlik/'))->toBe(1);
});

test('önizleme taslak etkinliği imzalı adresle gösterir; imzasız 403', function (): void {
    $draft = Event::factory()->create(['title' => 'Taslak Ders']);

    $this->get(app(PreviewUrl::class)->generate(ContentType::Etkinlik->value, $draft->id))
        ->assertOk()->assertSee('Taslak Ders')->assertSee('noindex,follow', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/onizleme/etkinlik/'.$draft->id)->assertForbidden();
})->group('TG-APP-03');

test('menüdeki /etkinlikler öğesi adlandırılmış rotaya çevrilir', function (): void {
    expect(SiteShellSeeder::ROUTE_ITEMS['/etkinlikler'])->toBe('site.etkinlikler')
        ->and(route('site.etkinlikler', absolute: false))->toBe('/etkinlikler');
});

test('sayfa önbelleği sürümü etkinlik kaydedilince artar', function (): void {
    $version = app(PageCache::class)->version();
    Event::factory()->published()->create();

    expect(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-APP-24');

test('etkinlik detay sayfasında başka eylem bağlantısı olmasa bile Paylaş düğmesi görünür', function (): void {
    $event = Event::factory()->published()->create([
        'title' => 'Yüz Yüze Buluşma',
        'registration_required' => false,
        'public_url' => null,
    ]);

    $this->get($event->path())
        ->assertOk()
        ->assertSee('data-test="etkinlik-eylemler"', false)
        ->assertSee('data-test="etkinlik-paylas"', false)
        ->assertSee('data-share-title="Yüz Yüze Buluşma"', false)
        ->assertSee('Paylaş');
})->group('TG-APP-24', 'TG-TST-10');
