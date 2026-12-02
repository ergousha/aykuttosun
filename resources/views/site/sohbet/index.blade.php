{{--
    /sohbetler (eski P.sohbetler): görünür seriler elle verilen sırayla kart olarak; kart metni açıklamanın başı.
    Değişken: $series (Collection<TalkSeries>).
--}}
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\PageMeta;
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Sohbetler: Mesnevî, İrfan, Nutuklar, Kelâm-ı Kadîm | Aykut Tosun', titleIsFull: true, description: 'Aykut Tosun ile Mesnevî-i Şerîf Sohbetleri, İrfan Sohbetleri, Nutukların İrfân Dili ve Kelâm-ı Kadîm dersleri. Video ve podcast olarak izleyin, dinleyin.', jsonLd: [$schema->breadcrumbs([['Sohbetler', '/sohbetler']])]),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Sohbetler',
        'subtitle' => 'Kur’ân-ı Kerîm ve sahih sünnet ekseninde, gönle dokunan irfan meclisleri.',
        'crumbs' => [['Ana Sayfa', '/'], ['Sohbetler', null]],
    ])
    <section class="section">
        <div class="wrap">
            @if ($series->isEmpty())
                <p class="center muted" data-test="sohbet-yok">Yayında sohbet serisi henüz yok.</p>
            @else
                <div class="grid g2 card-grid" data-test="sohbet-listesi">
                    @foreach ($series as $item)
                        <a class="card" href="{{ $item->path() }}" data-test="sohbet-karti">
                            <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::PlayTriangle])</div>
                            <h2>{{ $item->title }}</h2>
                            <p>{{ $item->excerpt() }}</p>
                            <div class="card-btns">
                                <span class="btn btn-gold sm"
                                    data-test="sohbet-karti-dugme">@include('site.partials.icon', ['icon' => SiteIcon::Headphones])Sohbet sayfasına git</span>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
            <div class="mt center">
                <a class="btn" href="/podcastler" data-test="podcast-olarak-dinle">@include('site.partials.icon', ['icon' => SiteIcon::Mic])Podcast
                    olarak dinle</a>
            </div>
        </div>
    </section>
@endsection
