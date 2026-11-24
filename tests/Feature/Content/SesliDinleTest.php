<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\ListenCount;
use App\Providers\SecurityServiceProvider;
use App\Support\Content\ContentModels;
use App\Support\Content\ListenCounter;
use App\Support\PageCache\PageCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    app(ContentModels::class)->use(ContentType::Makale, TestArticle::class);
});

function listenableArticle(array $attributes = [], ?MediaStatus $audio = MediaStatus::Ready): TestArticle
{
    $article = TestArticle::query()->create([
        'title' => 'Sabır Üzerine',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        ...$attributes,
    ]);

    if ($audio instanceof MediaStatus) {
        $article->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, $audio, ['duration' => 754]));
    }

    return $article;
}

function listenTotal(TestArticle $article): int
{
    return (int) ListenCount::query()->where('content_type', 'makale')->where('content_id', $article->id)->sum('count');
}

test('dinleme isteği gün toplamını artırır; yanıt gövdesiz 204, no-store ve önbelleğe girmez', function (): void {
    $article = listenableArticle();

    foreach ([1, 2] as $expected) {
        $response = $this->get('/i/dinle/makale/'.$article->id)
            ->assertNoContent()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertCookieMissing(config('session.cookie'));

        expect($response->headers->get(PageCache::HEADER))->not->toBe('HIT');

        expect(listenTotal($article))->toBe($expected);
    }

    $row = ListenCount::query()->sole();

    expect($row->content_type)->toBe(ContentType::Makale)
        ->and($row->day->toDateString())->toBe(Carbon::now('Europe/Istanbul')->toDateString())
        ->and(array_keys($row->getAttributes()))->toBe(['id', 'content_type', 'content_id', 'day', 'count']);
})->group('TG-APP-25', 'TG-APP-21');

test('gün İstanbul saatine göre ayrılır; artırma tek satırda toplanır', function (): void {
    $article = listenableArticle();
    $counter = app(ListenCounter::class);

    $counter->increment(ContentType::Makale, $article->id, Carbon::parse('2026-11-24 20:59:00', 'UTC'));
    $counter->increment(ContentType::Makale, $article->id, Carbon::parse('2026-11-24 21:01:00', 'UTC'));
    $counter->increment(ContentType::Makale, $article->id, Carbon::parse('2026-11-25 10:00:00', 'UTC'));

    expect(ListenCount::query()->orderBy('day')->get()->map(fn (ListenCount $row): array => [$row->day->toDateString(), $row->count])->all())
        ->toBe([['2026-11-24', 1], ['2026-11-25', 2]]);
})->group('TG-APP-25');

test('bilinmeyen veya dinlenemeyen tür, olmayan, görünmeyen ya da sesi olmayan kayıt 404', function (string $case): void {
    $url = match ($case) {
        'tür' => '/i/dinle/bilinmeyen/1',
        'dinlenemeyen tür' => '/i/dinle/ayet/1',
        'model yok' => '/i/dinle/deneme/1',
        'kimlik' => '/i/dinle/makale/abc',
        'olmayan' => '/i/dinle/makale/999999',
        'taslak' => '/i/dinle/makale/'.listenableArticle(['status' => ContentStatus::Draft])->id,
        'zamanlanmış' => '/i/dinle/makale/'.listenableArticle(['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()])->id,
        'çöp kutusu' => '/i/dinle/makale/'.tap(listenableArticle())->delete()->id,
        'sessiz' => '/i/dinle/makale/'.listenableArticle(audio: null)->id,
        'işleniyor' => '/i/dinle/makale/'.listenableArticle(audio: MediaStatus::Pending)->id,
    };

    $this->get($url)->assertNotFound();

    expect(ListenCount::query()->count())->toBe(0);
})->with(['tür', 'dinlenemeyen tür', 'model yok', 'kimlik', 'olmayan', 'taslak', 'zamanlanmış', 'çöp kutusu', 'sessiz', 'işleniyor'])
    ->group('TG-APP-25');

test('dinleme sayacı IP başına dakikada sınırlıdır', function (): void {
    $article = listenableArticle();
    $limit = SecurityServiceProvider::RATE_LIMITS['dinle'];

    foreach (range(1, $limit) as $i) {
        $this->get('/i/dinle/makale/'.$article->id)->assertNoContent();
    }

    $this->get('/i/dinle/makale/'.$article->id)->assertStatus(429);

    expect(listenTotal($article))->toBe($limit);
})->group('TG-APP-25', 'TG-SEC-10');

test('Sesli Dinle: ses yoksa hiçbir işaretleme üretilmez', function (?string $case): void {
    $record = match ($case) {
        'sessiz' => listenableArticle(audio: null),
        'işleniyor' => listenableArticle(audio: MediaStatus::Pending),
        'medyasız model' => new ContentStatusHolder,
        default => null,
    };

    foreach (['<x-site.sesli-dinle :record="$r" />', '<x-site.sesli-dinle-simge :record="$r" />', '<x-site.pdf-indir :record="$r" />'] as $template) {
        expect(trim((string) $this->blade($template, ['r' => $record])))->toBe('');
    }
})->with(['sessiz', 'işleniyor', 'medyasız model', null])->group('TG-APP-21');

test('Sesli Dinle: oynatıcı yerel audio, süre, sayaç adresi ve Türkçe erişilebilir denetimlerle çizilir', function (): void {
    $article = listenableArticle();
    $audio = $article->firstMedia(MediaRole::Audio);

    $html = (string) $this->blade('<x-site.sesli-dinle :record="$r" class="mt" />', ['r' => $article]);

    expect($html)
        ->toContain('class="card sesli-dinle mt"')
        ->toContain('data-dinle-url="/i/dinle/makale/'.$article->id.'"')
        ->toContain('<audio preload="none" src="/media/'.$audio?->path.'" data-sesli-dinle-ses></audio>')
        ->toContain('aria-label="Sesli Dinle: Sabır Üzerine"')
        ->toContain('aria-label="Oynat: Sabır Üzerine"')
        ->toContain('data-label-duraklat="Duraklat: Sabır Üzerine"')
        ->toContain('max="754"')
        ->toContain('aria-valuetext="0:00 / 12:34"')
        ->toContain('>12:34<')
        ->toContain('aria-label="15 saniye geri"')
        ->toContain('aria-label="15 saniye ileri"')
        ->not->toContain('style=')
        ->not->toMatch('/\son[a-z]+=/');

    foreach (['sesli-dinle', 'sesli-dinle-oynat', 'sesli-dinle-geri', 'sesli-dinle-ileri', 'sesli-dinle-cubuk'] as $name) {
        expect($html)->toContain('data-test="'.$name.'"');
    }
})->group('TG-APP-21');

test('Sesli Dinle: süre bilinmiyorsa yer tutucu; sayaç yalnızca dinlenebilir türlerde', function (): void {
    $article = TestArticle::query()->create(['title' => 'Başlıksız süre']);
    $article->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    $models = new ContentModels;
    $models->use(ContentType::Ayet, TestArticle::class);
    app()->instance(ContentModels::class, $models);

    $html = (string) $this->blade('<x-site.sesli-dinle :record="$r" baslik="Kayıt" />', ['r' => $article]);

    expect($html)->toContain('--:--')
        ->toContain('aria-label="Sesli Dinle: Kayıt"')
        ->not->toContain('data-dinle-url');
})->group('TG-APP-21');

test('kart göstergesi ve "PDF olarak indir" yalnızca ilgili medya varken çizilir', function (): void {
    $article = listenableArticle();
    $pdf = CreatesMedia::make(MediaType::Pdf);
    $article->syncMedia(MediaRole::Pdf, $pdf);

    $badge = (string) $this->blade('<x-site.sesli-dinle-simge :record="$r" />', ['r' => $article]);
    $download = (string) $this->blade('<x-site.pdf-indir :record="$r" />', ['r' => $article]);
    $bare = (string) $this->blade('<x-site.pdf-indir :record="$r" :bare="true" class="btn-gold" label="Bu risaleyi PDF olarak indir" />', ['r' => $article]);

    expect($badge)->toContain('class="sesli-dinle-simge"')->toContain('data-test="sesli-dinle-simge"')->toContain('Sesli Dinle')
        ->and($download)->toContain('<p class="download-row">')
        ->toContain('class="btn sm"')
        ->toContain('href="/media/'.$pdf->path.'"')
        ->toContain('download')
        ->toContain('data-test="pdf-indir"')
        ->toContain('PDF olarak indir')
        ->and($bare)->not->toContain('download-row')
        ->toContain('class="btn sm btn-gold"')
        ->toContain('Bu risaleyi PDF olarak indir');
})->group('TG-APP-21', 'TG-APP-09');

/**
 * HasMedia kullanmayan model: bileşenler hiçbir şey çizmemeli.
 */
final class ContentStatusHolder extends Model {}
