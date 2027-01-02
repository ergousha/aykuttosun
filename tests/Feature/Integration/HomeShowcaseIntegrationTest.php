<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\ShowcaseReference;
use App\Domain\Publishing\ContentStatus;
use App\Filament\Pages\HomeShowcaseSettings;
use App\Models\HomeFeaturedItem;
use App\Models\Poem;
use App\Models\TalkSeries;
use App\Models\User;
use App\Support\DailyWisdom\ShowcaseItems;
use App\Support\PageCache\PageCache;
use Database\Seeders\Modules\PageSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Kulliyat\KulliyatFixtures;

/*
| Dalga C entegrasyonu (docs/kararlar.md K-CE-03): ana sayfanın başka modüllere dayanan bölümleri gerçek
| modellerle — İrfan Meclisleri (C6), İrfan Risaleleri (C5), Okuma Köşesi öne çıkarmaları ve yedeği (C2/C3/C5/C6/C7).
*/

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-11-24 10:00:00', 'Europe/Istanbul'));
});

/**
 * @return array{html: string, queries: int}
 */
function homeWithQueryCount(): array
{
    app(PageCache::class)->invalidate();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $html = (string) test()->get('/')->assertOk()->getContent();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return ['html' => $html, 'queries' => $queries];
}

/**
 * @return list<string> "Tür: Başlık" (Okuma Köşesi kartları sırasıyla)
 */
function readingCornerCards(string $html): array
{
    preg_match_all('/data-test="okuma-kosesi-karti">\s*<span class="eyebrow">([^<]+)<\/span>\s*<h3>([^<]+)<\/h3>/', $html, $cards, PREG_SET_ORDER);

    return array_map(static fn (array $card): string => html_entity_decode($card[1].': '.$card[2], ENT_QUOTES), $cards);
}

function featureOnHome(Model ...$records): void
{
    HomeFeaturedItem::query()->delete();

    foreach (array_values($records) as $i => $record) {
        HomeFeaturedItem::query()->create(['content_type' => $record->getMorphClass(), 'content_id' => $record->getKey(), 'sort_order' => $i + 1]);
    }
}

test('İrfan Meclisleri görünür sohbet serilerini, İrfan Risaleleri rafların ilk dört görünür eserini gösterir', function (): void {
    foreach (['Mesnevî-i Şerîf Sohbetleri', 'İrfan Sohbetleri', 'Nutukların İrfân Dili', 'Kelâm-ı Kadîm Dersi', 'Beşinci Seri'] as $i => $title) {
        TalkSeries::query()->create(['title' => $title, 'summary' => 'Kısa tanıtım '.($i + 1).'.', 'description' => ['Uzun açıklama.'], 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    }
    TalkSeries::query()->create(['title' => 'Taslak Seri', 'summary' => 'Görünmez.', 'status' => ContentStatus::Draft]);

    $series = KulliyatFixtures::series();
    foreach (['İnsan', 'Hakiki Tevhid', 'İhsan', 'Tevekkül', 'Beşinci Risale'] as $title) {
        KulliyatFixtures::book($series, ['title' => $title, 'subtitle' => $title.' alt başlığı']);
    }
    KulliyatFixtures::book($series, ['title' => 'Taslak Risale', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::book(KulliyatFixtures::series(['title' => 'Gizli Seri', 'status' => ContentStatus::Draft, 'published_at' => null]), ['title' => 'Gizli Serinin Eseri']);

    $html = homeWithQueryCount()['html'];

    preg_match('/data-test="sohbet-kartlari".*?<\/section>/s', $html, $talks);
    preg_match('/data-test="risale-kartlari".*?<\/section>/s', $html, $books);

    expect($talks[0])->toContain('<a class="card" href="/sohbet/mesnevi-i-serif-sohbetleri">')
        ->toContain('<h3>Kelâm-ı Kadîm Dersi</h3>')
        ->toContain('<p>Kısa tanıtım 1.</p>')
        ->toContain('class="btn btn-gold sm"')
        ->toContain('data-test="sohbet-dinle-dugmesi"')
        ->not->toContain('Beşinci Seri')
        ->not->toContain('Taslak Seri')
        ->and(substr_count($talks[0], 'class="card"'))->toBe(4)
        ->and(substr_count($talks[0], 'data-test="sohbet-dinle-dugmesi"'))->toBe(4)
        ->and($books[0])->toContain('href="/risale/insan"')
        ->toContain('<small>Tevekkül alt başlığı</small>')
        ->not->toContain('Beşinci Risale')
        ->not->toContain('Taslak Risale')
        ->not->toContain('Gizli Serinin Eseri')
        ->and(substr_count($books[0], 'data-test="eser-karti"'))->toBe(4);
})->group('TG-APP-06', 'TG-APP-13');

test('Okuma Köşesi panel sırasıyla her türden gerçek kaydı gösterir; silinen ve yayında olmayan başvuru atlanır', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Tevbe ve Rahmet', 'İlâhî rahmet üzerine bir makale.');
    $essay = ContentFixtures::make(ContentType::Deneme, 'Kendinden Eksilmek', 'İnsan fark etmeden hayatı başkalarının gözünde yaşar.');
    $poem = ContentFixtures::make(ContentType::Siir, 'Sadâkat Andı', 'Bu yol güle benzemez, dikenle sınar seni');
    $book = ContentFixtures::make(ContentType::Eser, 'İhsan', 'Allah’ı Görüyormuşçasına Yaşamak');
    $talk = ContentFixtures::make(ContentType::Sohbet, 'İrfan Sohbetleri', 'Hakikati arayan gönüllerin meclisi.');
    $page = ContentFixtures::make(ContentType::Sayfa, 'Sıkça Sorulan Sorular', 'Merak edilenler.');
    $draft = ContentFixtures::make(ContentType::Makale, 'Taslak Makale', 'Görünmez.', ['status' => ContentStatus::Draft, 'published_at' => null]);
    $deleted = ContentFixtures::make(ContentType::Deneme, 'Silinen Deneme', 'Görünmez.');
    $deleted->delete();

    featureOnHome($page, $draft, $poem, $article, $deleted, $book, $talk, $essay);
    $html = homeWithQueryCount()['html'];

    expect(readingCornerCards($html))->toBe([
        'Sayfa: Sıkça Sorulan Sorular',
        'Şiir: Sadâkat Andı',
        'Makale: Tevbe ve Rahmet',
        'Eser: İhsan',
        'Sohbet serisi: İrfan Sohbetleri',
        'Deneme: Kendinden Eksilmek',
    ])
        ->and($html)->toContain('href="/sayfa/'.$page->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('href="/siir/'.$poem->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('href="/makale/'.$article->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('href="/risale/'.$book->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('href="/sohbet/'.$talk->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('href="/deneme/'.$essay->slug.'" data-test="okuma-kosesi-karti"')
        ->toContain('<p>İlâhî rahmet üzerine bir makale.</p>')
        ->toContain('data-test="okuma-kosesi-oku"')
        ->not->toContain('Taslak Makale')
        ->not->toContain('Silinen Deneme');
})->group('TG-APP-06');

test('öne çıkarma yoksa Okuma Köşesi en yeni makale, deneme ve şiiri eski sitenin kart metniyle gösterir', function (): void {
    ContentFixtures::make(ContentType::Makale, 'Eski Makale', 'Eski.', ['published_at' => Carbon::now()->subDays(5)]);
    ContentFixtures::make(ContentType::Makale, 'Yeni Makale', 'Yeni.');
    ContentFixtures::make(ContentType::Deneme, 'Bir Deneme', 'Deneme metni.');
    Poem::query()->create([
        'title' => 'Sadâkat Andı',
        'body' => "Bu yol güle benzemez, dikenle sınar seni,\nHer adımda kırar nefsin gizli saltanatını, kalpteki ben’i...\nGecesi uzun olur, yıldızı az, sabrı çok;",
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subHour(),
    ]);

    $html = homeWithQueryCount()['html'];

    expect(readingCornerCards($html))->toBe(['Makale: Yeni Makale', 'Deneme: Bir Deneme', 'Şiir: Sadâkat Andı'])
        ->and($html)->toContain('<p>Bu yol güle benzemez, dikenle sınar seni, Her adımda kırar nefsin gizli saltanatını, kalpteki ben’i... Gecesi uzun olur, yıldızı…</p>');
})->group('TG-APP-06');

test('ana sayfanın sorgu sayısı öne çıkarılan, sohbet ve risale kayıtlarının sayısından bağımsızdır (tür başına tek sorgu)', function (): void {
    $records = static fn (ContentType $type, int $count): array => array_map(
        static fn (int $i): Model => ContentFixtures::make($type, $type->label().' '.$i.' '.uniqid()),
        range(1, $count),
    );
    $series = KulliyatFixtures::series();

    $single = [...$records(ContentType::Makale, 1), ...$records(ContentType::Deneme, 1), ...$records(ContentType::Siir, 1)];
    KulliyatFixtures::book($series, ['title' => 'Bir']);
    $records(ContentType::Sohbet, 1);
    featureOnHome(...$single);
    homeWithQueryCount(); // ayar önbelleği ısınsın; iki ölçüm aynı koşulda
    $few = homeWithQueryCount();

    $more = [...$records(ContentType::Makale, 1), ...$records(ContentType::Deneme, 1), ...$records(ContentType::Siir, 1)];
    foreach (['İki', 'Üç', 'Dört'] as $title) {
        KulliyatFixtures::book($series, ['title' => $title]);
    }
    $records(ContentType::Sohbet, 3);
    featureOnHome(...$single, ...$more);
    $many = homeWithQueryCount();

    expect(count(readingCornerCards($many['html'])))->toBe(6)
        ->and(substr_count($many['html'], 'data-test="eser-karti"'))->toBe(4)
        ->and($many['queries'])->toBe($few['queries'])
        ->and($many['queries'])->toBeLessThan(30);
})->group('TG-APP-06');

test('panel vitrini her içerik türünün gerçek kayıtlarını önerir ve kaydedilen seçim ana sayfada görünür', function (): void {
    $items = app(ShowcaseItems::class);
    $records = [];

    foreach (ShowcaseItems::FEATURABLE as $type) {
        $records[$type->value] = ContentFixtures::make($type, 'İrfân Yolu '.$type->label());
    }
    ContentFixtures::make(ContentType::Makale, 'Makale Taslağı', 'Taslak.', ['status' => ContentStatus::Draft, 'published_at' => null]);
    ContentFixtures::make(ContentType::Makale, 'Çöpteki Makale')->delete();

    expect($items->availableTypes())->toBe([
        'makale' => 'Makale', 'deneme' => 'Deneme', 'siir' => 'Şiir', 'basinda' => 'Basında Yayımlanan', 'eser' => 'Eser',
        'kulliyat-serisi' => 'Külliyat serisi', 'sohbet' => 'Sohbet serisi', 'sayfa' => 'Sayfa',
    ]);

    foreach ($records as $type => $record) {
        expect($items->searchOptions(ContentType::from($type), ''))->toHaveKey($type.':'.$record->getKey());
    }

    expect(array_values($items->searchOptions(ContentType::Makale, '')))->toContain('Makale Taslağı')->not->toContain('Çöpteki Makale')
        ->and($items->label(new ShowcaseReference(ContentType::Eser, $records['eser']->getKey())))->toBe('Eser: İrfân Yolu Eser');

    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(HomeShowcaseSettings::class)
        ->set('data.featured', [
            ['type' => 'siir', 'item' => 'siir:'.$records['siir']->getKey()],
            ['type' => 'eser', 'item' => 'eser:'.$records['eser']->getKey()],
            ['type' => 'sayfa', 'item' => 'sayfa:'.$records['sayfa']->getKey()],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    auth()->logout();

    expect(readingCornerCards(homeWithQueryCount()['html']))->toBe(['Şiir: İrfân Yolu Şiir', 'Eser: İrfân Yolu Eser', 'Sayfa: İrfân Yolu Sayfa']);
})->group('TG-APP-06');

test('ana sayfanın JSON-LD kişi düğümü biyografi sayfasından gelir (eski sitedeki tam Person)', function (): void {
    $this->seed(PageSeeder::class);

    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', homeWithQueryCount()['html'], $json);
    $graph = json_decode($json[1], true, flags: JSON_THROW_ON_ERROR)['@graph'];

    expect($graph[1])->toMatchArray(['@type' => 'Person', 'name' => 'Aykut Tosun', 'jobTitle' => 'Eğitimci, Neyzen, Müzisyen, Araştırmacı, Mutasavvıf'])
        ->and($graph[1]['affiliation']['name'])->toBe('Tefekkür Denizi İrfan Okulu');
})->group('TG-APP-06');
