<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Models\ContactChannel;
use App\Models\Revision;
use App\Models\TalkSeries;
use App\Support\Content\ContentModels;
use App\Support\PageCache\PageCache;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\CommitsForFullText;

uses(CommitsForFullText::class);

function talkSeries(array $attributes = []): TalkSeries
{
    return TalkSeries::query()->create([
        'title' => 'İrfan Sohbetleri',
        'summary' => 'Hakikati arayan gönüllerin buluştuğu bir irfan meclisi.',
        'description' => ['Birinci paragraf.', 'İkinci paragraf.'],
        ...$attributes,
    ]);
}

test('model "sohbet" içerik türüne ve morph takma adına bağlıdır', function (): void {
    $series = talkSeries(['status' => ContentStatus::Published]);

    expect(ContentType::Sohbet->modelClass())->toBe(TalkSeries::class)
        ->and($series->getMorphClass())->toBe('sohbet')
        ->and(ContentType::tryFromModel($series))->toBe(ContentType::Sohbet)
        ->and(app(ContentModels::class)->find(ContentType::Sohbet, $series->id)?->is($series))->toBeTrue()
        ->and($series->latestRevision()?->revisionable_type)->toBe('sohbet');
});

test('oynatma listesi adres olarak girilse de kimlik olarak saklanır; bağlantılar kırpılır, boşlar null olur', function (): void {
    $series = talkSeries([
        'youtube_playlist_id' => ' https://www.youtube.com/watch?v=abc&list=PLXLDvSYk5cfGz5ZVzVIjAnvSEhQhPGzKf ',
        'spotify_url' => '  https://open.spotify.com/show/47IPNKCewj6ttKTNT5WujF ',
        'apple_podcasts_url' => '',
        'youtube_channel_url' => '   ',
        'summary' => '  Kısa.  ',
        'description' => "Bir.\n\nİki.",
    ]);

    expect($series->refresh()->youtube_playlist_id)->toBe('PLXLDvSYk5cfGz5ZVzVIjAnvSEhQhPGzKf')
        ->and($series->spotify_url)->toBe('https://open.spotify.com/show/47IPNKCewj6ttKTNT5WujF')
        ->and($series->apple_podcasts_url)->toBeNull()
        ->and($series->youtube_channel_url)->toBeNull()
        ->and($series->summary)->toBe('Kısa.')
        ->and($series->description)->toBe(['Bir.', 'İki.'])
        ->and($series->hasPlaylist())->toBeTrue()
        ->and($series->playlistUrl())->toBe('https://www.youtube.com/playlist?list=PLXLDvSYk5cfGz5ZVzVIjAnvSEhQhPGzKf')
        ->and($series->hasPodcast())->toBeTrue()
        ->and($series->path())->toBe('/sohbet/irfan-sohbetleri');
});

test('geçersiz liste veya YouTube dışı / https olmayan bağlantı kaydedilmez', function (array $attributes, string $field): void {
    expect(fn (): TalkSeries => talkSeries($attributes))->toThrow(function (ValidationException $exception) use ($field): void {
        expect($exception->errors())->toHaveKey($field);
    });

    expect(TalkSeries::query()->count())->toBe(0);
})->with([
    [['youtube_playlist_id' => 'https://vimeo.com/playlist?list=PLXLDvSYk5cfGz5ZVzVIjAnvSEhQhPGzKf'], 'youtube_playlist_id'],
    [['youtube_playlist_id' => 'liste-degil'], 'youtube_playlist_id'],
    [['spotify_url' => 'http://open.spotify.com/show/x'], 'spotify_url'],
    [['apple_podcasts_url' => 'https://ornek.com/podcast'], 'apple_podcasts_url'],
    [['youtube_channel_url' => 'javascript:alert(1)'], 'youtube_channel_url'],
]);

test('yeni seri sona eklenir; ordered() elle verilen sırayı izler', function (): void {
    $first = talkSeries(['title' => 'Bir']);
    $second = talkSeries(['title' => 'İki']);
    $third = talkSeries(['title' => 'Üç', 'sort_order' => 1]);
    $second->delete();
    $fourth = talkSeries(['title' => 'Dört']);

    expect([$first->sort_order, $second->sort_order, $fourth->sort_order])->toBe([1, 2, 3])
        ->and(TalkSeries::query()->ordered()->pluck('title')->all())->toBe(['Bir', 'Üç', 'Dört']);
});

test('ziyaretçiye yalnızca yayındaki ve vakti gelmiş seriler görünür', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    $published = talkSeries(['title' => 'Yayında', 'status' => ContentStatus::Published]);
    talkSeries(['title' => 'Taslak']);
    talkSeries(['title' => 'Arşiv', 'status' => ContentStatus::Archived]);
    $scheduled = talkSeries(['title' => 'Yarın', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::parse('2026-11-25 06:00:00')]);
    talkSeries(['title' => 'Silinen', 'status' => ContentStatus::Published])->delete();

    expect(TalkSeries::query()->visible()->pluck('id')->all())->toBe([$published->id]);

    Carbon::setTestNow('2026-11-25 06:00:00');

    expect(TalkSeries::query()->visible()->ordered()->pluck('id')->all())->toBe([$published->id, $scheduled->id]);
})->group('TG-APP-02');

test('TG-APP-13: withPodcast() Spotify veya Apple bağlantısı olan serileri seçer', function (): void {
    $spotify = talkSeries(['title' => 'Spotify', 'spotify_url' => 'https://open.spotify.com/show/a']);
    $apple = talkSeries(['title' => 'Apple', 'apple_podcasts_url' => 'https://podcasts.apple.com/tr/podcast/a/id1']);
    $both = talkSeries(['title' => 'İkisi', 'spotify_url' => 'https://open.spotify.com/show/b', 'apple_podcasts_url' => 'https://podcasts.apple.com/tr/podcast/b/id2']);
    talkSeries(['title' => 'Yalnızca YouTube', 'youtube_playlist_id' => 'PLdf2b279aOWQ', 'youtube_channel_url' => 'https://www.youtube.com/@x']);

    expect(TalkSeries::query()->withPodcast()->ordered()->pluck('id')->all())->toBe([$spotify->id, $apple->id, $both->id]);

    $both->update(['spotify_url' => null, 'apple_podcasts_url' => '']);

    expect(TalkSeries::query()->withPodcast()->ordered()->pluck('id')->all())->toBe([$spotify->id, $apple->id]);
})->group('TG-APP-13');

test('TG-DB-06: arama başlık, kısa tanıtım ve açıklamada Türkçe normalleştirmeyle çalışır', function (string $query): void {
    $this->commitForFullTextSearch('talk_series');
    $match = talkSeries(['title' => 'Nutukların İrfân Dili', 'summary' => 'Gönle dokunan hakikatler.', 'description' => ['Kadîm sözlerin ardındaki HİKMET.']]);
    talkSeries(['title' => 'Kelâm-ı Kadîm Dersi', 'summary' => 'Dersler.', 'description' => ['Başka metin.']]);

    expect($match->search_text)->toBe('nutukların irfan dili gönle dokunan hakikatler kadim sözlerin ardındaki hikmet')
        ->and(TalkSeries::query()->search($query)->pluck('id')->all())->toBe([$match->id]);
})->with(['irfan', 'İRFÂN', 'gönle', 'hikmet', 'sözlerin kadim'])->group('TG-DB-06');

test('TG-APP-04: her kayıt tam anlık görüntü yazar; eski sürüme dönmek bağlantıları da geri getirir', function (): void {
    $series = talkSeries(['status' => ContentStatus::Published, 'spotify_url' => 'https://open.spotify.com/show/a']);
    $first = $series->latestRevision();

    $series->update(['title' => 'Yeni başlık', 'spotify_url' => null, 'description' => ['Değişti.']]);

    expect($first?->snapshot)->toMatchArray(['title' => 'İrfan Sohbetleri', 'spotify_url' => 'https://open.spotify.com/show/a'])
        ->and($series->revisionChanges($first))->toEqualCanonicalizing(['title', 'description', 'spotify_url']);

    $series->restoreRevision($first);

    expect($series->refresh()->title)->toBe('İrfan Sohbetleri')
        ->and($series->spotify_url)->toBe('https://open.spotify.com/show/a')
        ->and($series->description)->toBe(['Birinci paragraf.', 'İkinci paragraf.'])
        ->and($series->status)->toBe(ContentStatus::Published)
        ->and($series->latestRevision()?->event)->toBe(Revision::EVENT_RESTORED)
        ->and($series->revisions()->count())->toBe(3);
})->group('TG-APP-04');

test('TG-APP-24: kaydetme, çöp kutusuna atma ve geri yükleme tam sayfa önbelleğini geçersiz kılar', function (): void {
    $cache = app(PageCache::class);
    $version = $cache->version();
    $series = talkSeries(['status' => ContentStatus::Published]);

    expect($cache->version())->toBeGreaterThan($version);

    foreach ([fn () => $series->update(['spotify_url' => 'https://open.spotify.com/show/x']), $series->delete(...), $series->restore(...)] as $change) {
        $before = $cache->version();
        $change();
        expect($cache->version())->toBeGreaterThan($before);
    }
})->group('TG-APP-24');

test('listesi olmayan serinin kanal bağlantısı: serinin kanalı, yoksa sitenin YouTube iletişim kanalı', function (): void {
    $series = talkSeries();

    expect($series->channelUrl())->toBeNull();

    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::YouTube, 'label' => 'YouTube', 'url' => 'https://www.youtube.com/@okul']);
    ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::YouTube, 'label' => 'YouTube', 'url' => 'https://www.youtube.com/@aykuttosunofficial']);
    ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::Instagram, 'label' => 'Instagram', 'url' => 'https://www.instagram.com/x/']);

    expect($series->channelUrl())->toBe('https://www.youtube.com/@aykuttosunofficial');

    $series->update(['youtube_channel_url' => 'https://www.youtube.com/@seri']);

    expect($series->channelUrl())->toBe('https://www.youtube.com/@seri');
});

test('kart metni açıklamanın başıdır; açıklama yoksa kısa tanıtım', function (): void {
    $long = talkSeries(['description' => [str_repeat('gönül yolculuğu ', 20), 'İkinci.']]);
    $short = talkSeries(['description' => []]);

    expect(mb_strlen($long->excerpt()))->toBeLessThanOrEqual(TalkSeries::CARD_EXCERPT_LENGTH + 1)
        ->and($long->excerpt())->toEndWith('…')
        ->and($short->excerpt())->toBe('Hakikati arayan gönüllerin buluştuğu bir irfan meclisi.');
});
