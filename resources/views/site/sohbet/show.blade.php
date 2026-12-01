{{--
    /sohbet/{slug} ve /onizleme/sohbet/{id} (eski P.sohbet, videoBox(), listenBtns()). Oynatma listesi varsa
    tıklayınca yüklenen YouTube yer tutucusu (site.js initVideo: youtube-nocookie, tıklamadan önce üçüncü taraf istek
    yok); yoksa YouTube kanalına yönlendiren bilgi kartı. Yer tutucu düğmenin erişilebilir adı görünen metnidir (eski
    aria-label görünen metinle uyuşmuyordu: axe label-content-name-mismatch). Değişkenler: $series (TalkSeries),
    $preview (bool).
--}}
@inject('schema', 'App\Support\Site\StructuredData')
@inject('shell', 'App\Support\Site\SiteShell')
@php
    use App\Domain\Site\SiteIcon;
    use App\Models\TalkSeries;
    use App\Support\Site\PageMeta;

    $paragraphs = $series->paragraphs();
    $playlistUrl = $series->playlistUrl();
    $channelUrl = $playlistUrl === null ? $series->channelUrl() : null;
    $sameAs = array_values(array_filter([$playlistUrl, $series->spotify_url]));
    $node = [
        '@type' => 'CreativeWorkSeries',
        'name' => $series->title,
        'description' => $series->excerpt(TalkSeries::SCHEMA_EXCERPT_LENGTH),
        'url' => $shell->canonicalUrl($series->path()),
        'inLanguage' => 'tr-TR',
        'author' => $schema->author(),
    ];

    if ($sameAs !== []) {
        $node['sameAs'] = $sameAs;
    }
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: $series->title, description: $series->excerpt(TalkSeries::META_EXCERPT_LENGTH), canonicalPath: $series->path(), noindex: $preview, jsonLd: [$node, $schema->breadcrumbs([['Sohbetler', '/sohbetler'], [$series->title, $series->path()]])]),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => $series->title,
        'subtitle' => $series->summary,
        'crumbs' => [['Sohbetler', '/sohbetler'], [$series->title, null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            @if ($series->hasPlaylist())
                <div class="video" data-pl="{{ $series->playlistId() }}" data-test="sohbet-oynatici">
                    <button class="video-ph" type="button" data-test="sohbet-oynatici-baslat">
                        <div>
                            <div class="play">@include('site.partials.icon', ['icon' => SiteIcon::PlayTriangle])</div>
                            <b>{{ $series->title }}</b><br><small>Oynatma listesini izlemek için dokunun</small>
                        </div>
                    </button>
                </div>
            @else
                <div class="card center" data-test="sohbet-bilgi-karti">
                    <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::YouTube])</div>
                    <p>Bu serinin en güncel bölümleri Aykut Tosun YouTube kanalında ve podcast platformlarında
                        yayınlanmaktadır.</p>
                </div>
            @endif
            <div class="listen" data-test="sohbet-dinle">
                @if ($playlistUrl !== null)
                    <a class="btn" target="_blank" rel="noopener" href="{{ $playlistUrl }}"
                        data-test="sohbet-youtube">@include('site.partials.icon', ['icon' => SiteIcon::YouTube])YouTube</a>
                @elseif ($channelUrl !== null)
                    <a class="btn" target="_blank" rel="noopener" href="{{ $channelUrl }}"
                        data-test="sohbet-youtube-kanali">@include('site.partials.icon', ['icon' => SiteIcon::YouTube])YouTube Kanalı</a>
                @endif
                @if ($series->spotify_url !== null)
                    <a class="btn" target="_blank" rel="noopener" href="{{ $series->spotify_url }}"
                        data-test="sohbet-spotify">@include('site.partials.icon', ['icon' => SiteIcon::Mic])Spotify</a>
                @endif
                @if ($series->apple_podcasts_url !== null)
                    <a class="btn" target="_blank" rel="noopener" href="{{ $series->apple_podcasts_url }}"
                        data-test="sohbet-apple-podcasts">@include('site.partials.icon', ['icon' => SiteIcon::Mic])Apple Podcasts</a>
                @endif
                <button class="btn" type="button" data-share data-share-title="{{ $series->title }}"
                    data-test="sohbet-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])Paylaş</button>
            </div>
            @if ($paragraphs !== [])
                <div class="prose mt">
                    @foreach ($paragraphs as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
