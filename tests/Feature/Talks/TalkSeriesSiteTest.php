<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Models\TalkSeries;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

const MESNEVI_PLAYLIST = 'PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht';

function publishedSeries(array $attributes = []): TalkSeries
{
    return TalkSeries::query()->create([
        'title' => 'Mesnevî-i Şerîf Sohbetleri',
        'slug' => 'mesnevi',
        'summary' => 'Mesnevî’nin hikmet dolu beyitleriyle insanın kendi hakikatine yolculuğu.',
        'description' => ['Mesnevî-i Şerîf Sohbetleri, bir irfan yolculuğudur.', 'Her sohbet, gönüllerde yeni bir pencere açar.'],
        'status' => ContentStatus::Published,
        ...$attributes,
    ]);
}

function siteResponse(string $uri): Response
{
    return app(Kernel::class)->handle(Request::create('http://localhost'.$uri));
}

/**
 * Görünümler Prettier ile biçimlenir (öznitelikler satırlara bölünür); karşılaştırma boşlukları tekleştirerek yapılır.
 */
function flatHtml(string $html): string
{
    return (string) preg_replace('/\s+/', ' ', $html);
}

function queryCount(callable $callback): int
{
    $count = 0;
    DB::listen(function () use (&$count): void {
        $count++;
    });
    $callback();

    return $count;
}

test('/sohbetler görünür serileri eski sitenin kartlarıyla, elle verilen sırayla listeler', function (): void {
    publishedSeries(['title' => 'İrfan Sohbetleri', 'slug' => 'irfan', 'sort_order' => 2]);
    publishedSeries(['sort_order' => 1]);
    publishedSeries(['title' => 'Taslak Seri', 'slug' => 'taslak', 'status' => ContentStatus::Draft]);

    $html = flatHtml((string) $this->get('/sohbetler')->assertOk()->getContent());

    expect($html)
        ->toContain('<title>Sohbetler: Mesnevî, İrfan, Nutuklar, Kelâm-ı Kadîm | Aykut Tosun</title>')
        ->toContain('<h1>Sohbetler</h1>')
        ->toContain('<p>Kur’ân-ı Kerîm ve sahih sünnet ekseninde, gönle dokunan irfan meclisleri.</p>')
        ->toContain('<div class="grid g2 card-grid" data-test="sohbet-listesi">')
        ->toContain('<a class="card" href="/sohbet/mesnevi" data-test="sohbet-karti">')
        ->toContain('<p>Mesnevî-i Şerîf Sohbetleri, bir irfan yolculuğudur. Her sohbet, gönüllerde yeni bir pencere açar.</p>')
        ->toContain('<div class="card-btns"> <span class="btn btn-gold sm" data-test="sohbet-karti-dugme"><svg')
        ->toContain('Sohbet sayfasına git</span> </div>')
        ->not->toContain('class="more"')
        ->toContain('<a class="btn" href="/podcastler" data-test="podcast-olarak-dinle">')
        ->toContain('"@type":"BreadcrumbList"')
        ->not->toContain('Taslak Seri')
        ->and(strpos($html, '/sohbet/mesnevi'))->toBeLessThan(strpos($html, '/sohbet/irfan'));
});

test('liste verisi yokken bilgilendirme metni görünür', function (): void {
    expect((string) $this->get('/sohbetler')->assertOk()->getContent())->toContain('data-test="sohbet-yok"')
        ->and((string) $this->get('/podcastler')->assertOk()->getContent())->toContain('data-test="podcast-yok"');
});

test('oynatma listesi olan seride tıklayınca yüklenen yer tutucu vardır; sayfada YouTube çerçevesi yoktur', function (): void {
    publishedSeries([
        'youtube_playlist_id' => MESNEVI_PLAYLIST,
        'spotify_url' => 'https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL',
        'apple_podcasts_url' => 'https://podcasts.apple.com/us/podcast/mesnev%C3%AE-i-%C5%9Ferif-sohbetleri/id6818779770',
    ]);

    $html = flatHtml((string) $this->get('/sohbet/mesnevi')->assertOk()->getContent());

    expect($html)
        ->toContain('<title>Mesnevî-i Şerîf Sohbetleri | Aykut Tosun</title>')
        ->toContain('<a href="/sohbetler" data-test="breadcrumb-link">Sohbetler</a>')
        ->toContain('<p>Mesnevî’nin hikmet dolu beyitleriyle insanın kendi hakikatine yolculuğu.</p>')
        ->toContain('<div class="video" data-pl="'.MESNEVI_PLAYLIST.'" data-test="sohbet-oynatici">')
        ->toContain('<button class="video-ph" type="button" data-test="sohbet-oynatici-baslat">')
        ->toContain('<b>Mesnevî-i Şerîf Sohbetleri</b><br><small>Oynatma listesini izlemek için dokunun</small>')
        ->toContain('href="https://www.youtube.com/playlist?list='.MESNEVI_PLAYLIST.'" data-test="sohbet-youtube">')
        ->toContain('href="https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL" data-test="sohbet-spotify">')
        ->toContain('href="https://podcasts.apple.com/us/podcast/mesnev%C3%AE-i-%C5%9Ferif-sohbetleri/id6818779770" data-test="sohbet-apple-podcasts">')
        ->toContain('<div class="prose mt">')
        ->toContain('<p>Her sohbet, gönüllerde yeni bir pencere açar.</p>')
        ->toContain('"@type":"CreativeWorkSeries"')
        ->toContain('"sameAs":["https://www.youtube.com/playlist?list='.MESNEVI_PLAYLIST.'","https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL"]')
        ->not->toContain('<iframe')
        ->not->toContain('youtube-nocookie')
        ->not->toContain('data-test="sohbet-bilgi-karti"');
});

test('oynatma listesi olmayan seride YouTube kanalına yönlendiren bilgi kartı görünür', function (): void {
    publishedSeries(['slug' => 'bilgi', 'youtube_channel_url' => 'https://www.youtube.com/@aykuttosunofficial']);

    $html = flatHtml((string) $this->get('/sohbet/bilgi')->assertOk()->getContent());

    expect($html)
        ->toContain('<div class="card center" data-test="sohbet-bilgi-karti">')
        ->toContain('<div class="card-ico centered">')
        ->toContain('Bu serinin en güncel bölümleri Aykut Tosun YouTube kanalında ve podcast platformlarında yayınlanmaktadır.')
        ->toContain('href="https://www.youtube.com/@aykuttosunofficial" data-test="sohbet-youtube-kanali">')
        ->toContain('YouTube Kanalı</a>')
        ->not->toContain('data-pl=')
        ->not->toContain('data-test="sohbet-spotify"')
        ->not->toContain('"sameAs"');
});

test('görünmeyen seri 404 döner; önizleme taslağı da imzalı adresle gösterir', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    $draft = publishedSeries(['slug' => 'taslak', 'status' => ContentStatus::Draft]);
    publishedSeries(['slug' => 'arsiv', 'status' => ContentStatus::Archived]);
    publishedSeries(['slug' => 'yarin', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::parse('2026-11-25 06:00:00')]);
    publishedSeries(['slug' => 'silinen'])->delete();

    foreach (['/sohbet/taslak', '/sohbet/arsiv', '/sohbet/yarin', '/sohbet/silinen', '/sohbet/olmayan', '/sohbet/b%C3%BCy%C3%BCk'] as $path) {
        $this->get($path)->assertNotFound();
    }

    $url = app(PreviewUrl::class)->generate('sohbet', $draft->id);

    $this->get($url)->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertSee('<link rel="canonical" href="'.rtrim((string) config('app.url'), '/').'/sohbet/taslak">', false)
        ->assertSee('Mesnevî-i Şerîf Sohbetleri');

    $this->get('/onizleme/sohbet/'.$draft->id)->assertForbidden();
    $this->get(str_replace('/onizleme/sohbet/'.$draft->id, '/onizleme/sohbet/'.($draft->id + 1), $url))->assertForbidden();
    $this->get(app(PreviewUrl::class)->generate('sohbet', $draft->id + 99))->assertNotFound();

    Carbon::setTestNow('2026-11-25 06:00:00');
    $this->get('/sohbet/yarin')->assertOk();
})->group('TG-APP-02', 'TG-APP-03');

test('TG-APP-13: Podcastler sayfası Spotify veya Apple bağlantısı olan görünür serileri kendiliğinden listeler', function (): void {
    $spotify = publishedSeries(['title' => 'Spotify Serisi', 'slug' => 's', 'spotify_url' => 'https://open.spotify.com/show/a']);
    publishedSeries(['title' => 'Apple Serisi', 'slug' => 'a', 'apple_podcasts_url' => 'https://podcasts.apple.com/tr/podcast/a/id1']);
    publishedSeries(['title' => 'Yalnız YouTube', 'slug' => 'y', 'youtube_playlist_id' => MESNEVI_PLAYLIST]);
    publishedSeries(['title' => 'Taslak Podcast', 'slug' => 't', 'status' => ContentStatus::Draft, 'spotify_url' => 'https://open.spotify.com/show/t']);

    $html = flatHtml((string) $this->get('/podcastler')->assertOk()->getContent());

    expect($html)
        ->toContain('<title>Podcastler | Aykut Tosun</title>')
        ->toContain('<p>Sohbetleri yolda, evde, dilediğiniz yerde dinleyin.</p>')
        ->toContain('<div class="grid g3 card-grid" data-test="podcast-listesi">')
        ->toContain('<h2>Spotify Serisi</h2>')
        ->toContain('<a class="btn btn-gold sm" target="_blank" rel="noopener" href="https://open.spotify.com/show/a" data-test="podcast-spotify">Spotify</a>')
        ->toContain('<h2>Apple Serisi</h2>')
        ->toContain('<a class="btn sm" target="_blank" rel="noopener" href="https://podcasts.apple.com/tr/podcast/a/id1" data-test="podcast-apple-podcasts">Apple Podcasts</a>')
        ->not->toContain('Yalnız YouTube')
        ->not->toContain('Taslak Podcast')
        ->and(substr_count($html, 'data-test="podcast-karti"'))->toBe(2);

    // Bağlantılar kaldırılınca seri listeden kendiliğinden çıkar (önbellek de yenilenir, TG-APP-24).
    $spotify->update(['spotify_url' => null]);

    expect((string) $this->get('/podcastler')->getContent())->not->toContain('Spotify Serisi');
})->group('TG-APP-13', 'TG-APP-24');

test('sayfalar tam sayfa önbelleğinden sunulur ve yayın değişince anında yenilenir', function (): void {
    $series = publishedSeries();

    $this->get('/sohbetler')->assertOk()->assertSee('<h2>Mesnevî-i Şerîf Sohbetleri</h2>', false);
    $cached = queryCount(fn () => $this->get('/sohbetler')->assertOk()->assertSee('<h2>Mesnevî-i Şerîf Sohbetleri</h2>', false));

    $series->update(['title' => 'Yeni Ad']);

    expect($cached)->toBe(0);
    $this->get('/sohbetler')->assertOk()->assertSee('<h2>Yeni Ad</h2>', false)->assertDontSee('<h2>Mesnevî-i Şerîf Sohbetleri</h2>', false);

    $series->unpublish();
    $this->get('/sohbet/mesnevi')->assertNotFound();
    $this->get('/sohbetler')->assertDontSee('Yeni Ad');
})->group('TG-APP-24', 'TG-APP-02');

test('eski adresler korunur; sonda eğik çizgili adresler 301 ile eğik çizgisize gider', function (string $from, string $to): void {
    publishedSeries();

    $response = siteResponse($from);

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe($to)
        ->and(siteResponse($to)->getStatusCode())->toBe(200);
})->with([
    ['/sohbetler/', '/sohbetler'],
    ['/sohbet/mesnevi/', '/sohbet/mesnevi'],
    ['/podcastler/', '/podcastler'],
])->group('TG-APP-20');

test('sorgu sayısı seri sayısından bağımsızdır (N+1 yok)', function (string $path): void {
    publishedSeries(['spotify_url' => 'https://open.spotify.com/show/a']);
    config(['page-cache.enabled' => false]);

    // İlk istek ayarları önbelleğe alır; ölçüm ondan sonra. Kabuk menüler ve sayfa altı için 3 sorgu yapar.
    $this->get('/cevrimdisi')->assertOk();
    $few = queryCount(fn () => $this->get($path)->assertOk());

    foreach (range(1, 6) as $i) {
        publishedSeries(['title' => "Seri {$i}", 'slug' => "seri-{$i}", 'spotify_url' => 'https://open.spotify.com/show/'.$i]);
    }

    $many = queryCount(fn () => $this->get($path)->assertOk()->assertSee('Seri 6'));

    expect($many)->toBe($few)->toBe(4);
})->with(['/sohbetler', '/podcastler']);

test('seri sayfası sabit ve az sorguyla çizilir', function (): void {
    publishedSeries(['youtube_playlist_id' => MESNEVI_PLAYLIST]);
    publishedSeries(['slug' => 'kanal']);
    config(['page-cache.enabled' => false]);
    $this->get('/cevrimdisi')->assertOk();

    // Seri + kabuk (3); listesi olmayan seride ek olarak sitenin YouTube kanalı.
    expect(queryCount(fn () => $this->get('/sohbet/mesnevi')->assertOk()))->toBe(4)
        ->and(queryCount(fn () => $this->get('/sohbet/kanal')->assertOk()))->toBe(5);
});

test('katı CSP: satır içi betikler nonce taşır; style özniteliği ve satır içi işleyici yoktur; bağlantılar data-test taşır', function (string $path): void {
    publishedSeries(['youtube_playlist_id' => MESNEVI_PLAYLIST, 'spotify_url' => 'https://open.spotify.com/show/a', 'apple_podcasts_url' => 'https://podcasts.apple.com/tr/podcast/a/id1']);
    publishedSeries(['slug' => 'kanal', 'youtube_channel_url' => 'https://www.youtube.com/@x']);

    $html = (string) $this->get($path)->assertOk()->getContent();

    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);
    foreach ($scripts[0] as $tag) {
        if (! str_contains($tag, ' src=')) {
            expect($tag)->toContain('nonce="');
        }
    }

    preg_match_all('/<(a|button|input|select|textarea)\b[^>]*>/i', $html, $elements);

    expect($html)->not->toMatch('/\son[a-z]+\s*=/i')
        ->not->toMatch('/<[^>]+\sstyle\s*=/i')
        ->not->toContain('<style')
        ->and(array_values(array_filter($elements[0], static fn (string $tag): bool => ! str_contains($tag, 'data-test='))))->toBe([]);
})->with(['/sohbetler', '/sohbet/mesnevi', '/sohbet/kanal', '/podcastler'])->group('TG-SEC-08', 'TG-TST-04');

test('kullanıcı metni kaçışlanır', function (): void {
    publishedSeries(['title' => '<script>alert(1)</script>', 'summary' => '"><img src=x onerror=alert(2)>', 'description' => ['<b>kalın</b>']]);

    $html = $this->get('/sohbet/mesnevi')->getContent().$this->get('/sohbetler')->getContent();

    expect($html)->not->toContain('<script>alert(1)')
        ->not->toContain('<img src=x')
        ->not->toContain('<b>kalın</b>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
})->group('TG-SEC-08');

test('sohbet detay sayfasında oynatma listesi veya podcast bağlantısı olmasa bile Paylaş düğmesi görünür', function (): void {
    publishedSeries([
        'title' => 'Bağlantısız Seri',
        'slug' => 'baglantisiz-seri',
        'youtube_playlist_id' => null,
        'youtube_channel_url' => null,
        'spotify_url' => null,
        'apple_podcasts_url' => null,
    ]);

    $this->get('/sohbet/baglantisiz-seri')
        ->assertOk()
        ->assertSee('data-test="sohbet-dinle"', false)
        ->assertSee('data-test="sohbet-paylas"', false)
        ->assertSee('data-share-title="Bağlantısız Seri"', false)
        ->assertSee('Paylaş');
})->group('TG-TST-10');
