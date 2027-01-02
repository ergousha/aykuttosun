<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use Database\Seeders\Modules\PageSeeder;
use Illuminate\Support\Carbon;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Kulliyat\KulliyatFixtures;

/*
| /sitemap.xml ve /robots.txt (docs/kararlar.md K-CE-08).
*/

beforeEach(function (): void {
    config(['app.url' => 'https://aykuttosun.org']);
});

/**
 * @return list<string> site haritasındaki adresler, sırasıyla
 */
function sitemapLocations(): array
{
    $response = test()->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
    $xml = simplexml_load_string((string) $response->getContent());

    expect($xml)->not->toBeFalse();

    return array_map(static fn (SimpleXMLElement $url): string => (string) $url->loc, iterator_to_array($xml->url, false));
}

test('site haritası eski sıralamayla sabit sayfaları ve her modülün görünen kayıtlarını eğik çizgisiz adreslerle listeler', function (): void {
    $this->seed(PageSeeder::class);
    $talk = ContentFixtures::make(ContentType::Sohbet, 'Mesnevî Sohbetleri');
    $book = ContentFixtures::make(ContentType::Eser, 'İhsan');
    $secondSeries = ContentFixtures::make(ContentType::KulliyatSerisi, 'İlmî ve Tasavvufî Eserler');
    $article = ContentFixtures::make(ContentType::Makale, 'Şükür');
    $essay = ContentFixtures::make(ContentType::Deneme, 'Naz ve Niyaz');
    $press = ContentFixtures::make(ContentType::Basinda, 'Gönül Dergisi Yazısı');
    $poem = ContentFixtures::make(ContentType::Siir, 'Edeb Yâ Hû');
    $page = ContentFixtures::make(ContentType::Sayfa, 'Sıkça Sorulan Sorular');
    $event = ContentFixtures::make(ContentType::Etkinlik, 'İrfan Sohbetleri');
    foreach ([ContentType::Ayet, ContentType::Hadis, ContentType::Soz] as $type) {
        ContentFixtures::make($type, 'Sayfası olmayan '.$type->label());
    }
    ContentFixtures::make(ContentType::Makale, 'Taslak', attributes: ['status' => ContentStatus::Draft, 'published_at' => null]);
    ContentFixtures::make(ContentType::Makale, 'Zamanlanmış', attributes: ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    ContentFixtures::make(ContentType::Siir, 'Silinen')->delete();
    KulliyatFixtures::book(KulliyatFixtures::series(['title' => 'Gizli', 'status' => ContentStatus::Draft, 'published_at' => null]), ['title' => 'Gizli Eser']);

    $base = 'https://aykuttosun.org';

    expect(sitemapLocations())->toBe([
        $base.'/',
        $base.'/aykut-tosun',
        $base.'/tefekkurilik',
        $base.'/tefekkurilik/tefekkuriligin-sembolu',
        $base.'/tefekkurilik/tefekkur-denizi-irfan-okulu',
        $base.'/sohbetler',
        $base.'/sohbet/'.$talk->slug,
        $base.'/podcastler',
        $base.'/etkinlikler',
        $base.'/etkinlik/'.$event->slug,
        $base.'/kitaplar',
        $base.'/kitaplar/'.$secondSeries->slug,
        $base.'/risale/'.$book->slug,
        $base.'/yazilar',
        $base.'/makaleler',
        $base.'/makale/'.$article->slug,
        $base.'/denemeler',
        $base.'/deneme/'.$essay->slug,
        $base.'/basinda',
        $base.'/basinda/dergiler',
        $base.'/basinda/gazeteler',
        $base.'/basinda/'.$press->slug,
        $base.'/siirler',
        $base.'/siirler/divan',
        $base.'/siirler/nutuklar',
        $base.'/siirler/hikmetler',
        $base.'/siir/'.$poem->slug,
        $base.'/sozler',
        $base.'/iletisim',
        $base.'/uygulama',
        $base.'/sayfa/'.$page->slug,
    ]);
})->group('TG-APP-24');

test('site haritası içerik kaydedilince ve zamanlanmış yayın vakti gelince yenilenir', function (): void {
    $scheduled = ContentFixtures::make(ContentType::Makale, 'Yarın', attributes: ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]);

    expect(sitemapLocations())->not->toContain('https://aykuttosun.org/makale/'.$scheduled->slug);

    $poem = ContentFixtures::make(ContentType::Siir, 'Yeni Şiir');
    expect(sitemapLocations())->toContain('https://aykuttosun.org/siir/'.$poem->slug);

    $poem->delete();
    expect(sitemapLocations())->not->toContain('https://aykuttosun.org/siir/'.$poem->slug);

    $this->travel(2)->hours();
    expect(sitemapLocations())->toContain('https://aykuttosun.org/makale/'.$scheduled->slug);
})->group('TG-APP-24', 'TG-APP-02');

test('robots.txt her şeye izin verir ve site haritasını gösterir', function (): void {
    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeText("User-agent: *\nDisallow:\n\nSitemap: https://aykuttosun.org/sitemap.xml", false);
});
