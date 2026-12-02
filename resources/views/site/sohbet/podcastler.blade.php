{{--
    /podcastler (eski P.podcastler, TG-APP-13): Spotify veya Apple Podcasts bağlantısı olan görünür seriler; ayrı
    veri girilmez (TalkSeries::visible()->withPodcast()). Değişken: $series (Collection<TalkSeries>).
--}}
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\PageMeta;
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Podcastler', description: 'Aykut Tosun sohbetlerini Spotify ve Apple Podcasts üzerinden dinleyin: İrfan Sohbetleri, Mesnevî-i Şerîf Sohbetleri, Kelâm-ı Kadîm Dersi.', jsonLd: [$schema->breadcrumbs([['Podcastler', '/podcastler']])]),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Podcastler',
        'subtitle' => 'Sohbetleri yolda, evde, dilediğiniz yerde dinleyin.',
        'crumbs' => [['Ana Sayfa', '/'], ['Podcastler', null]],
    ])
    <section class="section">
        <div class="wrap">
            @if ($series->isEmpty())
                <p class="center muted" data-test="podcast-yok">Podcast olarak yayımlanan sohbet serisi henüz yok.</p>
            @else
                <div class="grid g3 card-grid" data-test="podcast-listesi">
                    @foreach ($series as $item)
                        <div class="card" data-test="podcast-karti">
                            <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Mic])</div>
                            <h2>{{ $item->title }}</h2>
                            <p>Aykut Tosun</p>
                            <div class="listen card-btns">
                                @if ($item->spotify_url !== null)
                                    <a class="btn btn-gold sm" target="_blank" rel="noopener"
                                        href="{{ $item->spotify_url }}" data-test="podcast-spotify">Spotify</a>
                                @endif
                                @if ($item->apple_podcasts_url !== null)
                                    <a class="btn sm" target="_blank" rel="noopener" href="{{ $item->apple_podcasts_url }}"
                                        data-test="podcast-apple-podcasts">Apple Podcasts</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
