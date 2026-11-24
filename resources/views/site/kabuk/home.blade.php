{{--
    Geçici ana sayfa (Dalga B3): karşılama alanı, uygulama daveti ve kardeş site kutusu eski siteyle aynıdır.
    Günün âyeti/hadisi/sözü, sohbetler, okuma köşesi ve risaleler Dalga C1'de eklenir.
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\PageMeta;
    use App\Support\Site\SiteShell;
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Aykut Tosun | Tasavvuf, İrfan ve Mesnevî Sohbetleri', description: 'Aykut Tosun’un Mesnevî-i Şerîf ve İrfan sohbetleri, İrfan Risaleleri, makaleler, denemeler, şiirler ve hikmetli sözler. Kur’ân-ı Kerîm ve sahih sünnet ekseninde tasavvuf ve irfan.', titleIsFull: true, jsonLd: [$schema->website(), $schema->author()]),
])

@section('main')
    <section class="hero">
        <div class="hero-in fade">
            @include('site.partials.moon')
            <h1>{{ $shell->siteName() }}</h1>
            <p class="lead" data-test="hero-motto">“{{ $shell->setting(SiteShell::MOTTO) }}”<br><small class="lead-sign">—
                    {{ $shell->setting(SiteShell::MOTTO_SIGNATURE) }}</small></p>
            <div class="ctas">
                <a class="btn btn-gold" href="/sohbetler" data-test="hero-talks">
                    @include('site.partials.icon', ['icon' => SiteIcon::PlayTriangle])Sohbetleri İzle
                </a>
                <a class="btn" href="/aykut-tosun" data-test="hero-bio">Aykut Tosun</a>
            </div>
        </div>
        @include('site.partials.waves')
    </section>

    <section class="section alt hide-standalone">
        <div class="wrap">
            <div class="card app-card">
                <img src="{{ $shell->setting(SiteShell::APP_ICON) }}" width="72" height="72" alt="">
                <div class="app-card-text">
                    <h3>Aykut Tosun cebinizde</h3>
                    <p>Siteyi telefonunuzun ana ekranına ekleyin; bir uygulama gibi tam ekran açılsın.</p>
                </div>
                <a class="btn btn-gold" href="/uygulama" data-test="home-install">
                    @include('site.partials.icon', ['icon' => SiteIcon::Download])Ana Ekrana Ekle
                </a>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="wrap">
            <a class="td-link" href="https://www.tefekkurdenizi.com/" target="_blank" rel="noopener"
                data-test="partner-link">
                <img src="{{ $shell->setting(SiteShell::PARTNER_LOGO) }}" alt="Tefekkür Denizi İrfân Okulu" width="600"
                    height="157" loading="lazy">
                <div class="td-text">
                    <span class="eyebrow">Kardeş Site</span>
                    <h3>Tefekkür Denizi İrfân Okulu</h3>
                    <p>Aykut Tosun’un kurucusu olduğu, Kur’ân-ı Kerîm ve sahih sünnet ekseninde tasavvuf, irfan ve ahlak
                        eğitimleri sunan ilim ve tefekkür merkezi.</p>
                    <span class="btn btn-gold">@include('site.partials.icon', ['icon' => SiteIcon::External])tefekkurdenizi.com’u ziyaret et</span>
                </div>
            </a>
        </div>
    </section>
@endsection
