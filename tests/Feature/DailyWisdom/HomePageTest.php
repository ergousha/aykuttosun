<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\DailySayingPicker;
use App\Domain\DailyWisdom\WisdomKind;
use App\Domain\Events\EventMedium;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Event;
use App\Models\Saying;
use App\Models\TalkSeries;
use App\Support\DailyWisdom\WisdomCalendar;
use App\Support\PageCache\PageCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Europe/Istanbul'));
});

function homePage(): string
{
    return (string) test()->get('/')->assertOk()->getContent();
}

test('takvimde atanmış âyet, hadis ve söz ana sayfada eski sitenin işaretlemesiyle görünür', function (): void {
    $verse = WisdomFactory::verse('Şüphesiz Allah bütün yaptıklarınızı görür.', 'Zümer Sûresi, 39/9');
    $hadith = WisdomFactory::hadith("“Allah’ın rızası…\nalamayacaktır.”", 'D3664 Ebû Dâvûd, İlim, 12');
    $saying = WisdomFactory::saying('Özlem vuslatın anahtarıdır.');
    WisdomFactory::saying('Başka bir söz.');
    $calendar = app(WisdomCalendar::class);
    $calendar->assign(WisdomKind::Verse, $verse->id, '2026-11-24');
    $calendar->assign(WisdomKind::Hadith, $hadith->id, '2026-11-24');
    $calendar->assign(WisdomKind::Saying, $saying->id, '2026-11-24');

    $html = homePage();

    expect($html)
        ->toContain('<span class="eyebrow">Günün Âyeti</span>')
        ->toContain('<blockquote>Şüphesiz Allah bütün yaptıklarınızı görür.</blockquote>')
        ->toContain('data-test="gunun-ayeti-kaynak">Zümer Sûresi, 39/9</span>')
        ->toContain('<span class="eyebrow">Günün Hadîs-i Şerîfi</span>')
        ->toContain('<p class="intro">Ebû Hüreyre’den rivayet edildiğine göre, Resûlullah (sav) şöyle buyurmuştur:</p>')
        ->toContain("<blockquote class=\"pre-line\">“Allah’ın rızası…\nalamayacaktır.”</blockquote>")
        ->toContain('data-test="gunun-hadisi-kaynak">D3664 Ebû Dâvûd, İlim, 12</span>')
        ->toContain('<blockquote data-test="gunun-sozu-metin">Özlem vuslatın anahtarıdır.</blockquote>')
        ->toContain('data-share-quote="Özlem vuslatın anahtarıdır."')
        ->toContain('<a class="btn sm" href="/sozler">Tüm Sözler</a>')
        ->not->toContain('Başka bir söz.');
})->group('TG-APP-06');

test('atama yoksa günün sözü yayımlanmış sözler havuzundan günün tohumuyla seçilir; ertesi gün farklıdır', function (): void {
    $sayings = collect(['Birinci söz.', 'İkinci söz.', 'Üçüncü söz.', 'Dördüncü söz.'])->map(fn (string $text): Saying => WisdomFactory::saying($text));
    WisdomFactory::saying('Taslak söz.', ['status' => ContentStatus::Draft, 'published_at' => null]);
    $ids = $sayings->pluck('id')->all();

    $today = $sayings->firstWhere('id', DailySayingPicker::pick('2026-11-24', $ids));
    expect(homePage())->toContain('data-test="gunun-sozu-metin">'.$today->text.'<')->not->toContain('Taslak söz.');

    $this->travelTo(Carbon::parse('2026-11-25 00:00:01', 'Europe/Istanbul'));
    $tomorrow = $sayings->firstWhere('id', DailySayingPicker::pick('2026-11-25', $ids));

    expect($tomorrow->id)->not->toBe($today->id)
        ->and(homePage())->toContain('data-test="gunun-sozu-metin">'.$tomorrow->text.'<');
})->group('TG-APP-06');

test('atama olmayan günde önceki en yakın atama sürer; hiç atama yoksa son yayımlanan âyet gösterilir', function (): void {
    $old = WisdomFactory::verse('Eski atanmış âyet.', 'Bakara Suresi, 104');
    WisdomFactory::verse('En son yayımlanan âyet.', 'Bakara Suresi, 111', ['published_at' => Carbon::now()->subHour()]);

    expect(homePage())->toContain('En son yayımlanan âyet.');

    app(WisdomCalendar::class)->assign(WisdomKind::Verse, $old->id, '2026-11-20');

    expect(homePage())->toContain('Eski atanmış âyet.')->not->toContain('En son yayımlanan âyet.');
})->group('TG-APP-06');

test('içerik yoksa günlük hikmet bölümleri hiç çizilmez; kabuk bölümleri yine görünür', function (): void {
    $html = homePage();

    expect($html)
        ->not->toContain('Günün Âyeti')
        ->not->toContain('Günün Sözü')
        ->not->toContain('data-test="okuma-kosesi"')
        ->not->toContain('data-test="sohbet-kartlari"')
        ->not->toContain('data-test="yaklasan-etkinlikler"')
        ->not->toContain('data-test="risale-kartlari"')
        ->toContain('data-test="vitrin-ozdeyis"')
        ->toContain('Aykut Tosun cebinizde')
        ->not->toContain('data-test="kardes-site"')
        ->not->toContain('Kardeş Site');
})->group('TG-APP-06');

test('günün sözünün sesi varsa kartında "Sesli Dinle" oynatıcısı vardır', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $saying = WisdomFactory::saying('Sesli söz.');
    $saying->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 12]));

    expect(homePage())->toContain('data-test="sesli-dinle"')->toContain('gunun-sozu-dinle')->toContain('/i/dinle/soz/'.$saying->id);
})->group('TG-APP-21');

test('önbellekli ana sayfa dünün hikmetini göstermez: İstanbul gece yarısında önbellekten düşer', function (): void {
    $sayings = collect(['Birinci söz.', 'İkinci söz.', 'Üçüncü söz.'])->map(fn (string $text): Saying => WisdomFactory::saying($text));
    $ids = $sayings->pluck('id')->all();
    $today = $sayings->firstWhere('id', DailySayingPicker::pick('2026-11-24', $ids));
    $tomorrow = $sayings->firstWhere('id', DailySayingPicker::pick('2026-11-25', $ids));

    $this->get('/')->assertHeader(PageCache::HEADER, 'MISS')->assertSee($today->text);
    $this->get('/')->assertHeader(PageCache::HEADER, 'HIT');

    expect(app(PageCache::class)->scheduledTimes())->toContain(Carbon::parse('2026-11-25 00:00:00', 'Europe/Istanbul')->getTimestamp());

    $this->travelTo(Carbon::parse('2026-11-24 23:59:59', 'Europe/Istanbul'));
    $this->get('/')->assertHeader(PageCache::HEADER, 'HIT')->assertSee($today->text);

    $this->travelTo(Carbon::parse('2026-11-25 00:00:00', 'Europe/Istanbul'));
    $this->get('/')->assertHeader(PageCache::HEADER, 'MISS')->assertSee($tomorrow->text)->assertDontSee($today->text);
})->group('TG-APP-06', 'TG-APP-24');

test('ileri bir güne planlanan âyet günü gelince önbellekli ana sayfada görünür', function (): void {
    $current = WisdomFactory::verse('Bugünün âyeti.', 'Bakara Suresi, 110');
    $planned = WisdomFactory::verse('Üç gün sonraki âyet.', 'Bakara Suresi, 111');
    app(WisdomCalendar::class)->assign(WisdomKind::Verse, $current->id, '2026-11-24');

    $this->get('/')->assertSee('Bugünün âyeti.');
    $this->get('/')->assertHeader(PageCache::HEADER, 'HIT');

    app(WisdomCalendar::class)->assign(WisdomKind::Verse, $planned->id, '2026-11-27');
    expect(app(PageCache::class)->scheduledTimes())->toContain(Carbon::parse('2026-11-27 00:00:00', 'Europe/Istanbul')->getTimestamp());

    $this->get('/')->assertHeader(PageCache::HEADER, 'MISS')->assertSee('Bugünün âyeti.');

    $this->travelTo(Carbon::parse('2026-11-27 00:00:05', 'Europe/Istanbul'));
    $this->get('/')->assertSee('Üç gün sonraki âyet.')->assertDontSee('Bugünün âyeti.');
})->group('TG-APP-06', 'TG-APP-24');

test('zamanlanmış söz atandığı gün yayına girdiği saatte ana sayfaya gelir', function (): void {
    $pool = WisdomFactory::saying('Havuzdaki söz.');
    $scheduled = WisdomFactory::saying('Saat 09:00 sözü.', ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::parse('2026-11-25 09:00', 'Europe/Istanbul')->utc()]);
    app(WisdomCalendar::class)->assign(WisdomKind::Saying, $scheduled->id, '2026-11-25');

    $this->travelTo(Carbon::parse('2026-11-25 08:00', 'Europe/Istanbul'));
    $this->get('/')->assertSee($pool->text)->assertDontSee('Saat 09:00 sözü.');

    $this->travelTo(Carbon::parse('2026-11-25 09:00:01', 'Europe/Istanbul'));
    $this->get('/')->assertSee('Saat 09:00 sözü.');
})->group('TG-APP-06', 'TG-APP-02');

test('ana sayfa sorgu sayısı içerik sayısından bağımsızdır', function (): void {
    foreach (range(1, 30) as $i) {
        WisdomFactory::saying('Söz numarası '.$i.'.');
    }

    WisdomFactory::verse();
    WisdomFactory::hadith();
    app(PageCache::class)->invalidate();

    DB::enableQueryLog();
    $this->get('/')->assertOk();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Sabit sorgu sayısı: kabuk + günlük hikmet + vitrin + sohbetler + yaklaşan etkinlikler + risaleler.
    expect($queries)->toBeLessThanOrEqual(25);
});

test('ana sayfada yaklaşan ilk 3 görünür etkinlik gösterilir; geçmiş, taslak ve Zoom bilgileri çıkmaz', function (): void {
    Event::factory()->published()->youtube()->startingAt(Carbon::now()->subDay())->create(['title' => 'Geçmiş Etkinlik']);
    Event::factory()->youtube()->startingAt(Carbon::now()->addDays(2))->create([
        'title' => 'Taslak Etkinlik',
        'status' => ContentStatus::Draft,
        'published_at' => null,
    ]);
    Event::factory()->published()->startingAt(Carbon::now()->addHours(12))->create([
        'title' => 'Gizli Tevhidhâne Dersi',
        'medium' => EventMedium::Zoom,
        'zoom_url' => 'https://zoom.us/j/999888777',
        'zoom_meeting_id' => '999 888 777',
        'zoom_passcode' => 'GIZLI-SIFRE',
    ]);

    $first = Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(1))->create([
        'title' => 'Birinci Açık Yayın',
    ]);
    Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(2))->create(['title' => 'İkinci Açık Yayın']);
    Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(3))->create(['title' => 'Üçüncü Açık Yayın']);
    Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(4))->create(['title' => 'Dördüncü Açık Yayın']);

    $html = homePage();

    expect($html)
        ->toContain('data-test="yaklasan-etkinlikler"')
        ->toContain('data-test="yaklasan-etkinlikler-tumu">Tümü →</a>')
        ->toContain('Birinci Açık Yayın')
        ->toContain('href="'.$first->path().'"')
        ->toContain('İkinci Açık Yayın')
        ->toContain('Üçüncü Açık Yayın')
        ->not->toContain('Dördüncü Açık Yayın')
        ->not->toContain('Gizli Tevhidhâne Dersi')
        ->not->toContain('Geçmiş Etkinlik')
        ->not->toContain('Taslak Etkinlik')
        ->not->toContain('zoom.us/j/999888777')
        ->not->toContain('GIZLI-SIFRE')
        ->and(substr_count($html, 'data-test="etkinlik-karti"'))->toBe(3);
})->group('TG-APP-14', 'TG-TST-10');

test('günün sözü âyet ve hadis bölümünden sonra, sohbetler bölümünden önce yer alır; sohbet ve yazı kartları altın düğme taşır', function (): void {
    $verse = WisdomFactory::verse('Günün âyeti metni.', 'Bakara Sûresi, 255');
    $hadith = WisdomFactory::hadith('Günün hadisi metni.', 'Buhârî, İlim, 1');
    $saying = WisdomFactory::saying('Günün sözü metni.');
    $calendar = app(WisdomCalendar::class);
    $calendar->assign(WisdomKind::Verse, $verse->id, '2026-11-24');
    $calendar->assign(WisdomKind::Hadith, $hadith->id, '2026-11-24');
    $calendar->assign(WisdomKind::Saying, $saying->id, '2026-11-24');

    TalkSeries::query()->create([
        'title' => 'Mesnevî-i Şerîf Sohbetleri',
        'summary' => 'Mesnevî beyitleriyle irfan yolculuğu.',
        'description' => ['Açıklama.'],
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);
    Event::factory()->published()->youtube()->startingAt(Carbon::now()->addDays(2))->create(['title' => 'Haftalık Sohbet']);
    ContentFixtures::make(ContentType::Makale, 'Tevbe ve Rahmet', 'İlâhî rahmet üzerine.');

    $html = homePage();

    $hadithPos = strpos($html, 'data-test="gunun-hadisi"');
    $sayingPos = strpos($html, 'data-test="gunun-sozu"');
    $talksPos = strpos($html, 'data-test="sohbet-kartlari"');
    $eventsPos = strpos($html, 'data-test="yaklasan-etkinlikler"');
    $readingPos = strpos($html, 'data-test="okuma-kosesi"');

    expect($hadithPos)->toBeInt()
        ->and($sayingPos)->toBeInt()
        ->and($talksPos)->toBeInt()
        ->and($eventsPos)->toBeInt()
        ->and($readingPos)->toBeInt()
        ->and($hadithPos)->toBeLessThan($sayingPos)
        ->and($sayingPos)->toBeLessThan($talksPos)
        ->and($talksPos)->toBeLessThan($eventsPos)
        ->and($eventsPos)->toBeLessThan($readingPos);

    preg_match('/data-test="sohbet-kartlari".*?<\/section>/s', $html, $talks);
    preg_match('/data-test="okuma-kosesi".*?<\/section>/s', $html, $reading);

    expect($talks[0])
        ->toContain('class="grid g4 home-cards"')
        ->toContain('<div class="card-btns">')
        ->toContain('class="btn btn-gold sm"')
        ->toContain('data-test="sohbet-dinle-dugmesi"')
        ->toContain('Dinle</span>')
        ->not->toContain('class="more"')
        ->and($reading[0])
        ->toContain('class="grid g3 home-cards"')
        ->toContain('<div class="card-btns">')
        ->toContain('class="btn btn-gold sm"')
        ->toContain('data-test="okuma-kosesi-oku"')
        ->toContain('Oku</span>')
        ->not->toContain('class="more"');
})->group('TG-APP-06', 'TG-TST-10');

test('günün âyeti ve hadisi kartlarında yalnızca paylaşım ikonu bulunur; âyet Arapça metniyle paylaşılır', function (): void {
    $arabic = 'قُلْ هَلْ يَسْتَوِي الَّذِينَ يَعْلَمُونَ وَالَّذِينَ لَا يَعْلَمُونَ';
    $verse = WisdomFactory::verse(
        'Hiç bilenlerle bilmeyenler bir olur mu?',
        'Zümer Sûresi, 39/9',
        ['arabic_text' => $arabic],
    );
    $hadith = WisdomFactory::hadith(
        '“Ameller niyetlere göredir.”',
        'Buhârî, Bed’ü’l-vahy, 1',
        ['intro' => 'Resûlullah (sav) şöyle buyurmuştur:'],
    );
    $calendar = app(WisdomCalendar::class);
    $calendar->assign(WisdomKind::Verse, $verse->id, '2026-11-24');
    $calendar->assign(WisdomKind::Hadith, $hadith->id, '2026-11-24');

    $html = homePage();

    preg_match('/data-test="gunun-ayeti".*?data-test="gunun-hadisi"/s', $html, $verseSection);
    preg_match('/data-test="gunun-hadisi".*?<\/section>/s', $html, $hadithSection);

    expect($verseSection[0] ?? '')
        ->toContain('data-share')
        ->toContain('data-share-title="Günün Âyeti"')
        ->toContain('data-share-text="'.e($arabic."\n\nHiç bilenlerle bilmeyenler bir olur mu?\n— Zümer Sûresi, 39/9").'"')
        ->toContain('aria-label="Günün âyetini paylaş"')
        ->toContain('data-test="gunun-ayeti-paylas"')
        ->not->toContain('data-copy-text')
        ->and($hadithSection[0] ?? '')
        ->toContain('data-share')
        ->toContain('data-share-title="Günün Hadîs-i Şerîfi"')
        ->toContain('data-share-text="'.e("Resûlullah (sav) şöyle buyurmuştur:\n“Ameller niyetlere göredir.”\n— Buhârî, Bed’ü’l-vahy, 1").'"')
        ->toContain('aria-label="Günün hadisini paylaş"')
        ->toContain('data-test="gunun-hadisi-paylas"')
        ->not->toContain('data-copy-text');
})->group('TG-APP-06');

test('Arapça metni olmayan âyet ve kaynağı olmayan hadis de paylaşım ikonuyla temiz metin üretir', function (): void {
    $verse = WisdomFactory::verse('Namazı dosdoğru kılın.', 'Bakara Sûresi, 110', ['arabic_text' => null]);
    $hadith = WisdomFactory::hadith('“Kolaylaştırınız, zorlaştırmayınız.”', '', ['intro' => null]);
    $calendar = app(WisdomCalendar::class);
    $calendar->assign(WisdomKind::Verse, $verse->id, '2026-11-24');
    $calendar->assign(WisdomKind::Hadith, $hadith->id, '2026-11-24');

    $html = homePage();

    expect($html)
        ->toContain('data-share-text="'.e("Namazı dosdoğru kılın.\n— Bakara Sûresi, 110").'"')
        ->toContain('data-share-text="'.e('“Kolaylaştırınız, zorlaştırmayınız.”').'"')
        ->toContain('data-test="gunun-ayeti-paylas"')
        ->toContain('data-test="gunun-hadisi-paylas"');
})->group('TG-APP-06');
