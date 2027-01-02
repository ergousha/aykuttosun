{{--
    /yazilar (eski assets/app.js P.yazilar): makale, deneme, şiir ve basında yayımlananlar kartları, sayılarıyla.
    Değişkenler: $meta, $articleCount, $essayCount, $poemCount (görünür şiirler, C3), $pressCount (#127).
--}}
@php
    use App\Domain\Content\ContentType;
    use App\Domain\Site\SiteIcon;
    use App\Support\Writings\WritingMeta;
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Yazılar',
        'subtitle' => 'Makaleler ve denemeler: kalbe, ahlâka ve tefekküre dair.',
        'crumbs' => [['Ana Sayfa', '/'], ['Yazılar', null]],
    ])
    <section class="section">
        <div class="wrap">
            <div class="grid g4 card-grid" data-test="yazilar-kartlari">
                <a class="card" href="/makaleler" data-test="yazilar-makaleler">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Pen])</div>
                    <h2>Makaleler</h2>
                    <p>{{ $articleCount }} makale · {{ WritingMeta::topics(ContentType::Makale) }}</p>
                    <div class="card-btns">
                        <span class="btn btn-gold sm" data-test="yazilar-kart-oku">@include('site.partials.icon', ['icon' => SiteIcon::Book])Oku</span>
                    </div>
                </a>
                <a class="card" href="/denemeler" data-test="yazilar-denemeler">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Feather])</div>
                    <h2>Denemeler</h2>
                    <p>{{ $essayCount }} deneme · {{ WritingMeta::topics(ContentType::Deneme) }}</p>
                    <div class="card-btns">
                        <span class="btn btn-gold sm" data-test="yazilar-kart-oku">@include('site.partials.icon', ['icon' => SiteIcon::Book])Oku</span>
                    </div>
                </a>
                <a class="card" href="{{ route('site.siirler', absolute: false) }}" data-test="yazilar-siirler">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Quote])</div>
                    <h2>Şiirler</h2>
                    <p>{{ $poemCount }} şiir · {{ WritingMeta::topics(ContentType::Siir) }}</p>
                    <div class="card-btns">
                        <span class="btn btn-gold sm" data-test="yazilar-kart-oku">@include('site.partials.icon', ['icon' => SiteIcon::Book])Oku</span>
                    </div>
                </a>
                <a class="card" href="{{ route('site.basinda', absolute: false) }}" data-test="yazilar-basinda">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Newspaper])</div>
                    <h2>Basında Yayımlananlar</h2>
                    <p>{{ $pressCount }} çalışma · {{ WritingMeta::topics(ContentType::Basinda) }}</p>
                    <div class="card-btns">
                        <span class="btn btn-gold sm" data-test="yazilar-kart-oku">@include('site.partials.icon', ['icon' => SiteIcon::Book])İncele</span>
                    </div>
                </a>
            </div>
        </div>
    </section>
@endsection
