<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Support\Search\SiteSearch;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CommitsForFullText;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Kulliyat\KulliyatFixtures;

/*
| Site geneli arama (TG-APP-22, TG-DB-06; docs/kararlar.md K-CE-05): bütün içerik türlerinde, yalnızca görünen
| kayıtlar, Türkçe normalleştirmeyle ("İRFÂN" = "irfan" = "irfân").
*/

uses(CommitsForFullText::class);

const SEARCH_TABLES = ['verses', 'hadiths', 'sayings', 'articles', 'essays', 'poems', 'press_publications', 'books', 'book_series', 'talk_series', 'pages', 'events', 'media', 'mediables'];

beforeEach(function (): void {
    $this->commitForFullTextSearch();
    $this->beforeApplicationDestroyed(static function (): void {
        Schema::withoutForeignKeyConstraints(static function (): void {
            foreach (SEARCH_TABLES as $table) {
                DB::table($table)->truncate();
            }
        });
    });
});

/**
 * @return array<string, list<string>> tür → sonuç başlıkları (sayfadaki sırayla)
 */
function searchResults(string $query): array
{
    $html = (string) test()->get('/arama?q='.rawurlencode($query))->assertOk()->getContent();
    preg_match_all('#<section class="arama-grubu" data-test="arama-grubu" data-tur="([^"]+)">(.*?)</section>#s', $html, $groups, PREG_SET_ORDER);
    $results = [];

    foreach ($groups as [, $type, $body]) {
        preg_match_all('#data-test="arama-sonucu">\s*<span class="num">\d+</span>\s*<span class="t"><b>([^<]+)</b>#', $body, $titles);
        $results[$type] = array_map(static fn (string $title): string => html_entity_decode($title, ENT_QUOTES), $titles[1]);
    }

    return $results;
}

test('arama şapkalı harf ve büyük-küçük harf farkını gözetmez: her içerik türünde aynı sonuçlar', function (): void {
    foreach (ContentType::cases() as $type) {
        ContentFixtures::make($type, 'İrfân '.$type->label(), 'Hakikatin izinde.');
        ContentFixtures::make($type, 'Başka '.$type->label(), 'Tevekkül ve sabır.');
    }

    $expected = searchResults('irfan');

    expect(array_keys($expected))->toBe(['makale', 'deneme', 'siir', 'basinda', 'eser', 'kulliyat-serisi', 'sohbet', 'sayfa', 'soz', 'ayet', 'hadis'])
        ->and($expected['makale'])->toBe(['İrfân Makale'])
        ->and($expected['basinda'])->toBe(['İrfân Basında Yayımlanan'])
        ->and($expected['eser'])->toBe(['İrfân Eser'])
        ->and($expected['sayfa'])->toBe(['İrfân Sayfa'])
        ->and($expected['soz'])->toBe(['Söz'])
        ->and(searchResults('İRFÂN'))->toBe($expected)
        ->and(searchResults('irfân'))->toBe($expected)
        ->and(searchResults('IRFAN'))->toBe([])
        ->and(searchResults('SABIR tevekkül'))->toHaveCount(11);
})->group('TG-APP-22', 'TG-DB-06');

test('arama yalnızca ziyaretçiye görünen kayıtları bulur; sonuçlar adreslerine gider', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Görünen İrfan Makalesi');
    ContentFixtures::make(ContentType::Makale, 'Taslak İrfan Makalesi', attributes: ['status' => ContentStatus::Draft, 'published_at' => null]);
    ContentFixtures::make(ContentType::Makale, 'Zamanlanmış İrfan Makalesi', attributes: ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    ContentFixtures::make(ContentType::Makale, 'Silinen İrfan Makalesi')->delete();
    KulliyatFixtures::book(KulliyatFixtures::series(['title' => 'Gizli Seri', 'status' => ContentStatus::Draft, 'published_at' => null]), ['title' => 'Gizli Serinin İrfan Eseri']);
    $book = ContentFixtures::make(ContentType::Eser, 'İrfan Risalesi');
    $talk = ContentFixtures::make(ContentType::Sohbet, 'İrfan Sohbetleri');

    $html = (string) $this->get('/arama?q=irfan')->assertOk()->getContent();

    expect(searchResults('irfan'))->toBe(['makale' => ['Görünen İrfan Makalesi'], 'eser' => ['İrfan Risalesi'], 'sohbet' => ['İrfan Sohbetleri']])
        ->and($html)->toContain('href="/makale/'.$article->slug.'" data-test="arama-sonucu"')
        ->toContain('href="/risale/'.$book->slug.'" data-test="arama-sonucu"')
        ->toContain('href="/sohbet/'.$talk->slug.'" data-test="arama-sonucu"')
        ->toContain('“irfan” için 3 sonuç.');
})->group('TG-APP-22');

test('tür başına sonuç sınırlıdır ve sorgu sayısı sonuç sayısından bağımsızdır', function (): void {
    foreach (range(1, SiteSearch::PER_TYPE + 2) as $i) {
        ContentFixtures::make(ContentType::Siir, 'İrfan Şiiri '.$i);
    }

    DB::enableQueryLog();
    $html = (string) $this->get('/arama?q=irfan')->assertOk()->getContent();
    $queries = collect(DB::getQueryLog())->pluck('query')->filter(static fn (string $sql): bool => str_contains($sql, 'match (')); // FULLTEXT sorguları
    DB::disableQueryLog();

    expect(searchResults('irfan')['siir'])->toHaveCount(SiteSearch::PER_TYPE)
        ->and($html)->toContain('İlk '.SiteSearch::PER_TYPE.' sonuç gösteriliyor')
        // Etkinlikler site geneli aramada değildir (İG §7: yazılar, risaleler, sözler …); diğer her türe tek sorgu.
        ->and($queries)->toHaveCount(count(ContentType::cases()) - 1);
})->group('TG-APP-22');

test('arama sayfası noindex, sorgulu istek önbelleğe girmez; boş, işaretten ibaret ve dizi sorgu sonuçsuzdur', function (): void {
    ContentFixtures::make(ContentType::Makale, 'İrfan Makalesi');

    $this->get('/arama')->assertOk()
        ->assertSee('data-test="arama-formu"', false)
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertDontSee('data-test="arama-ozeti"', false);

    foreach (['/arama?q=', '/arama?q=%2B%2A%22', '/arama?q[]=irfan'] as $uri) {
        $this->get($uri)->assertOk()->assertDontSee('data-test="arama-sonucu"', false)->assertDontSee('data-test="arama-ozeti"', false);
    }

    $this->get('/arama?q=irfan')->assertOk()->assertSee('İrfan Makalesi')->assertHeaderMissing('X-Page-Cache');
    DB::table('articles')->update(['title' => 'Değişti']);
    $this->get('/arama?q=irfan')->assertDontSee('İrfan Makalesi');
})->group('TG-APP-22', 'TG-APP-24');

test('arama IP başına dakikada 30 istekle sınırlıdır', function (): void {
    foreach (range(1, 30) as $ignored) {
        $this->get('/arama?q=irfan')->assertOk();
    }

    $this->get('/arama?q=irfan')->assertStatus(429);
})->group('TG-SEC-10');
