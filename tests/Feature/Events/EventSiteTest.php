<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSettings;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\ContactChannel;
use App\Models\Event;
use App\Models\Member;
use App\Models\TalkSeries;
use App\Support\Events\EventPages;
use App\Support\PageCache\PageCache;
use Database\Factories\EventFactory;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Support\Carbon;
use Tests\Support\Events\EventFixtures;

/*
| Açık etkinlik sayfaları (#65; TG-APP-14, TG-APP-24): /etkinlikler (Açık Etkinlikler sekmesi),
| /etkinlik/{slug}, önizleme, site haritası, tam sayfa önbelleği ve Zoom gizliliği.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    config(['page-cache.enabled' => true]);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

/** Zoom'a ait gizli değerler: hiçbir ziyaretçi veya üye yanıtında geçmemeli. */
const EVENT_SECRETS = [EventFactory::ZOOM_URL, 'zoom.us', EventFactory::ZOOM_PASSCODE, EventFactory::ZOOM_MEETING_ID, '5 dakika önce giriş'];

function eventHtml(string $html): string
{
    return (string) preg_replace('/\s+/', ' ', $html);
}

test('/etkinlikler yaklaşan görünür açık etkinlikleri başlangıç sırasıyla listeler; Tevhidhâne etkinliklerini göstermez', function (): void {
    $later = Event::factory()->published()->inPerson()->startingAt(Carbon::parse('2026-12-09 19:00', 'UTC'))->create([
        'title' => 'Açık Salon Sohbeti',
        'registration_required' => false,
    ]);
    $sooner = Event::factory()->published()->youtube()->startingAt(Carbon::parse('2026-11-26 19:00', 'UTC'))->create();
    Event::factory()->published()->create(['title' => 'Özel Zoom Dersi']);
    Event::factory()->youtube()->create(['title' => 'Taslak Etkinlik']);
    Event::factory()->published()->youtube()->past()->create(['title' => 'Geçmiş Yayın']);
    Event::factory()->published(Carbon::parse('2026-11-30'))->youtube()->create(['title' => 'Zamanlanmış Duyuru', 'status' => ContentStatus::Scheduled]);

    $html = eventHtml((string) $this->get('/etkinlikler')->assertOk()->getContent());

    expect($html)
        ->toContain('<title>Etkinlikler | Aykut Tosun</title>')
        ->toContain('<h1>Etkinlikler</h1>')
        ->toContain('<p>Seminerler, sohbet meclisleri ve eğitim programları.</p>')
        ->toContain('Açık Etkinlikler')
        ->toContain('Tevhidhâne')
        ->toContain('Yaklaşan açık etkinlikler</h2>')
        ->toContain('<div class="event-date"> <b>26</b><small>Kas 2026</small> </div>')
        ->toContain('<small>Perşembe · 22:00–23:30 · YouTube</small>')
        ->toContain('href="'.$sooner->path().'"')
        ->toContain('href="'.$later->path().'"')
        ->toContain('"@type":"Event"')
        ->not->toContain('data-test="etkinlik-bilgi-karti"')
        ->not->toContain(EventSettings::LEGACY_INFO_TEXT)
        ->not->toContain('Özel Zoom Dersi')
        ->not->toContain('Taslak Etkinlik')
        ->not->toContain('Geçmiş Yayın')
        ->not->toContain('Zamanlanmış Duyuru')
        ->and(strpos($html, $sooner->path()))->toBeLessThan(strpos($html, $later->path()));
})->group('TG-APP-14');

test('yaklaşan açık etkinlik yokken ayardaki boş liste metni görünür; bilgilendirme kartı Tevhidhâne sayfasındadır', function (): void {
    app(Settings::class)->set(EventSettings::EMPTY_MESSAGE, 'Yeni dönem programı yakında duyurulacak.');
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Instagram, 'label' => 'Instagram', 'url' => 'https://www.instagram.com/ornek/']);
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::WhatsApp, 'label' => 'WhatsApp', 'handle' => '+90 555 000 00 09']);

    $openHtml = eventHtml((string) $this->get('/etkinlikler')->assertOk()->getContent());

    expect($openHtml)->toContain('data-test="etkinlik-yok"')
        ->toContain('<p>Yeni dönem programı yakında duyurulacak.</p>')
        ->not->toContain('data-test="etkinlik-bilgi-karti"')
        ->not->toContain('data-test="etkinlik-listesi"');

    $tevhidhaneHtml = eventHtml((string) $this->get('/etkinlikler/tevhidhane')->assertOk()->getContent());

    expect($tevhidhaneHtml)->toContain('data-test="etkinlik-bilgi-karti"')
        ->toContain(EventSettings::LEGACY_INFO_TEXT)
        ->toContain('href="https://www.instagram.com/ornek/"')
        ->toContain('wa.me/905550000009');
});

test('Zoom bağlantısı, kimliği, şifresi ve katılım notu hiçbir site yanıtında yoktur', function (): void {
    EventFixtures::consent();
    $zoomEvent = Event::factory()->published()->create();
    $draft = Event::factory()->create(['title' => 'Taslak Zoom']);
    $preview = app(PreviewUrl::class)->generate(ContentType::Etkinlik->value, $draft->id);
    $member = Member::factory()->create();

    $responses = [
        $this->get('/etkinlikler')->assertOk(),
        $this->get('/etkinlikler/tevhidhane')->assertOk(),
        $this->get('/sitemap.xml')->assertOk(),
        $this->get($preview)->assertOk(),
        $this->actingAs($member, 'member')->get('/etkinlikler/tevhidhane')->assertOk(),
        $this->actingAs($member, 'member')->get($zoomEvent->path())->assertOk(),
    ];

    foreach ($responses as $response) {
        foreach (EVENT_SECRETS as $secret) {
            expect((string) $response->getContent())->not->toContain($secret);
        }
    }
})->group('TG-APP-14');

test('açık etkinlik sayfası: tarih, saat, mecra, seri, açıklama, JSON-LD Event; görünmeyen veya Tevhidhâne etkinliği 404', function (): void {
    $series = TalkSeries::query()->create(['title' => 'İrfan Sohbetleri', 'slug' => 'irfan', 'summary' => 'Kısa.', 'status' => ContentStatus::Published]);
    $event = Event::factory()->published()->youtube()->forSeries($series)->create();

    $html = eventHtml((string) $this->get($event->path())->assertOk()->assertHeader('X-Page-Cache', 'MISS')->getContent());

    expect($event->slug)->toBe('irfan-sohbetleri-2026-12-02')
        ->and($html)
        ->toContain('<title>İrfan Sohbetleri – Etkinlik | Aykut Tosun</title>')
        ->toContain('<a href="/etkinlikler" data-test="breadcrumb-link">Etkinlikler</a>')
        ->toContain('2 Aralık 2026 Çarşamba')
        ->toContain('22:00–23:30')
        ->toContain('<a href="/sohbet/irfan">İrfan Sohbetleri</a>')
        ->toContain('"@type":"Event"')
        ->toContain('"eventAttendanceMode":"https://schema.org/OnlineEventAttendanceMode"')
        ->toContain('"startDate":"2026-12-02T22:00:00+03:00","eventStatus"')
        ->toContain('"endDate":"2026-12-02T23:30:00+03:00"')
        ->not->toContain('name="_token"');

    $this->get('/etkinlik/olmayan-etkinlik')->assertNotFound();
    $this->get('/etkinlik/'.Event::factory()->published()->create()->slug)->assertNotFound();
});

test('iptal edilen açık etkinlikte iptal notu görünür; YouTube etkinliğinde sabit Katıl ve varsa izleme bağlantısı vardır', function (): void {
    $cancelled = Event::factory()->published()->youtube()->cancelled()->create(['title' => 'İptal Yayın']);
    $youtube = Event::factory()->published()->youtube()->create();
    $youtubeWithoutUrl = Event::factory()->published()->youtube(null)->create(['title' => 'Bağlantısız YouTube Yayını']);

    expect(eventHtml((string) $this->get($cancelled->path())->getContent()))
        ->toContain('Bu etkinlik iptal edilmiştir.')
        ->toContain('Hocamızın rahatsızlığı')
        ->toContain('"eventStatus":"https://schema.org/EventCancelled"')
        ->not->toContain('data-test="etkinlik-katil"')
        ->and(eventHtml((string) $this->get($youtube->path())->getContent()))
        ->toContain('data-test="etkinlik-katil"')
        ->toContain('href="'.EventPages::YOUTUBE_STREAMS_URL.'"')
        ->toContain('href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"')
        ->and(eventHtml((string) $this->get($youtubeWithoutUrl->path())->getContent()))
        ->toContain('class="btn btn-gold" href="'.EventPages::YOUTUBE_STREAMS_URL.'" target="_blank" rel="noopener" data-test="etkinlik-katil"')
        ->toContain('Katıl</a>')
        ->not->toContain('data-test="etkinlik-izle"');

    $list = eventHtml((string) $this->get('/etkinlikler')->getContent());

    expect($list)->toContain('İptal Edildi')->toContain('YouTube’da izle');
});

test('açık etkinlik sayfası önbellekten sunulur ve oturum çerezi bırakmaz', function (): void {
    $event = Event::factory()->published()->youtube()->create();

    $this->get($event->path())->assertHeader('X-Page-Cache', 'MISS')->assertHeaderMissing('Set-Cookie');
    $this->get($event->path())->assertHeader('X-Page-Cache', 'HIT');
    $this->get('/etkinlikler')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/etkinlikler')->assertHeader('X-Page-Cache', 'HIT');
})->group('TG-APP-24');

test('biten açık etkinlik listeden ve site haritasından kendiliğinden düşer (önbellekli sayfada da)', function (): void {
    $event = Event::factory()->published()->youtube()->startingAt(Carbon::parse('2026-11-25 12:00', 'UTC'), 60)->create(['title' => 'Bugünkü Yayın']);

    $this->get('/etkinlikler')->assertSee('Bugünkü Yayın');
    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('/etkinlikler</loc>')->toContain($event->path());

    Carbon::setTestNow(Carbon::parse('2026-11-25 13:01', 'UTC'));

    $this->get('/etkinlikler')->assertDontSee('Bugünkü Yayın')->assertSee('data-test="etkinlik-yok"', false);
    expect((string) $this->get('/sitemap.xml')->getContent())->toContain('/etkinlikler</loc>')->not->toContain($event->path());
    $this->get($event->path())->assertOk()->assertSee('Tamamlandı');
})->group('TG-APP-24');

test('site haritası /etkinlikler adresini eski sırasında ve yalnızca yaklaşan açık etkinlikleri içerir', function (): void {
    $open = Event::factory()->published()->youtube()->create();
    $tevhidhane = Event::factory()->published()->create(['title' => 'Tevhidhâne Gizli']);
    Event::factory()->youtube()->create(['title' => 'Taslak']);

    $xml = (string) $this->get('/sitemap.xml')->assertOk()->getContent();

    expect(strpos($xml, '/podcastler</loc>'))->toBeLessThan(strpos($xml, '/etkinlikler</loc>'))
        ->and(strpos($xml, '/etkinlikler</loc>'))->toBeLessThan(strpos($xml, '/kitaplar</loc>'))
        ->and($xml)->toContain($open->path().'</loc>')
        ->not->toContain($tevhidhane->slug)
        ->and(substr_count($xml, '/etkinlik/'))->toBe(1);
});

test('önizleme taslak etkinliği imzalı adresle gösterir; imzasız 403', function (): void {
    $draft = Event::factory()->create(['title' => 'Taslak Ders']);

    $this->get(app(PreviewUrl::class)->generate(ContentType::Etkinlik->value, $draft->id))
        ->assertOk()->assertSee('Taslak Ders')->assertSee('noindex,follow', false)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get('/onizleme/etkinlik/'.$draft->id)->assertForbidden();
})->group('TG-APP-03');

test('menüdeki /etkinlikler ve /etkinlikler/tevhidhane öğeleri adlandırılmış rotalara çevrilir', function (): void {
    expect(SiteShellSeeder::ROUTE_ITEMS['/etkinlikler'])->toBe('site.etkinlikler')
        ->and(SiteShellSeeder::ROUTE_ITEMS['/etkinlikler/tevhidhane'])->toBe('site.etkinlikler.tevhidhane')
        ->and(route('site.etkinlikler', absolute: false))->toBe('/etkinlikler')
        ->and(route('site.etkinlikler.tevhidhane', absolute: false))->toBe('/etkinlikler/tevhidhane');
});

test('sayfa önbelleği sürümü etkinlik kaydedilince artar', function (): void {
    $version = app(PageCache::class)->version();
    Event::factory()->published()->create();

    expect(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-APP-24');

test('açık etkinlik detay sayfasında başka eylem bağlantısı olmasa bile Paylaş düğmesi görünür', function (): void {
    $event = Event::factory()->published()->inPerson()->create([
        'title' => 'Yüz Yüze Buluşma',
        'medium' => EventMedium::InPerson,
        'registration_required' => false,
        'public_url' => null,
    ]);

    $this->get($event->path())
        ->assertOk()
        ->assertSee('data-test="etkinlik-eylemler"', false)
        ->assertSee('data-test="etkinlik-paylas"', false)
        ->assertSee('data-share-title="Yüz Yüze Buluşma"', false)
        ->assertSee('Paylaş')
        ->assertDontSee('data-test="etkinlik-katil"', false);
})->group('TG-APP-24', 'TG-TST-10');
