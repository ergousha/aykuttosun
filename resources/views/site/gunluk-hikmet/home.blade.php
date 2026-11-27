{{--
    Ana sayfa (C1, İG §4.1): eski sitenin index.html'i ile aynı işaretleme ve sıra. Değişkenler (HomeController):
    $wisdom (HomeWisdom), $showcase (HomeShowcase), $reading/$talks (list<ShowcaseCard>), $books (list<Book>,
    KulliyatCatalog::featuredBooks), $person (PageRenderer::person(): eski sitenin tam Person düğümü).
    Başka modüllerin verisine dayanan bölümler kart yoksa hiç çizilmez.
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\LinkUrl;
    use App\Support\Site\PageMeta;
    use App\Support\Site\SiteShell;
    $partner = $showcase->partner();
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Aykut Tosun | Tasavvuf, İrfan ve Mesnevî Sohbetleri', description: 'Aykut Tosun’un Mesnevî-i Şerîf ve İrfan sohbetleri, İrfan Risaleleri, makaleler, denemeler, şiirler ve hikmetli sözler. Kur’ân-ı Kerîm ve sahih sünnet ekseninde tasavvuf ve irfan.', titleIsFull: true, jsonLd: [$schema->website(), $person]),
])

@section('main')
    <section class="hero">
        <div class="hero-in fade">
            @include('site.partials.moon')
            <h1>{{ $shell->siteName() }}</h1>
            <p class="lead" data-test="vitrin-ozdeyis">“{{ $showcase->motto() }}”<br><small class="lead-sign">—
                    {{ $showcase->mottoSignature() }}</small></p>
            <div class="ctas">
                @foreach ($showcase->ctas() as $cta)
                    @continue(!LinkUrl::isSafe($cta['url']))
                    <a @class(['btn', 'btn-gold' => $cta['gold']]) href="{{ $cta['url'] }}"
                        @if (!LinkUrl::isInternal($cta['url'])) target="_blank" rel="noopener" @endif data-test="vitrin-dugmesi">
                        @if ($cta['icon'])
                            @include('site.partials.icon', ['icon' => $cta['icon']])
                        @endif{{ $cta['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
        @include('site.partials.waves')
    </section>

    @if ($wisdom->verse || $wisdom->hadith)
        <section class="section">
            <div class="wrap">
                <div class="grid g2">
                    @if ($wisdom->verse)
                        @include('site.gunluk-hikmet.partials.ayet', ['verse' => $wisdom->verse])
                    @endif
                    @if ($wisdom->hadith)
                        @include('site.gunluk-hikmet.partials.hadis', ['hadith' => $wisdom->hadith])
                    @endif
                </div>
            </div>
        </section>
    @endif

    {{-- İrfan Meclisleri: görünür sohbet serileri (C6 TalkSeries, ShowcaseContent: başlık, kısa tanıtım, /sohbet/{slug}). --}}
    @if ($talks !== [])
        <section class="section alt" data-test="sohbet-kartlari">
            <div class="wrap">
                <div class="sec-head">
                    <div><span class="eyebrow">Sohbetler</span>
                        <h2>İrfan Meclisleri</h2>
                    </div><a href="/sohbetler">Tümü →</a>
                </div>
                <div class="grid g4">
                    @foreach ($talks as $talk)
                        <a class="card" href="{{ $talk->url }}">
                            <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::PlayTriangle])</div>
                            <h3>{{ $talk->title }}</h3>
                            <p>{{ $talk->excerpt }}</p><span class="more">Dinle
                                @include('site.partials.icon', ['icon' => SiteIcon::Arrow])</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Yaklaşan Etkinlikler: bitmemiş görünür etkinlikler (D1, EventCatalog::upcoming — yalnızca EventPublicView). --}}
    @if ($events !== [])
        <section class="section" data-test="yaklasan-etkinlikler">
            <div class="wrap">
                <div class="sec-head">
                    <div><span class="eyebrow">Etkinlikler</span>
                        <h2>Yaklaşan Etkinlikler</h2>
                    </div><a href="/etkinlikler" data-test="yaklasan-etkinlikler-tumu">Tümü →</a>
                </div>
                <div data-test="yaklasan-etkinlikler-listesi">
                    @foreach ($events as $event)
                        @include('site.etkinlik.partials.kart', ['event' => $event])
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($wisdom->saying)
        <section class="section">
            <div class="wrap">
                @include('site.gunluk-hikmet.partials.gunun-sozu', ['saying' => $wisdom->saying])
            </div>
        </section>
    @endif

    {{-- Okuma Köşesi: panelde "Ana Sayfa Vitrini"nden öne çıkarılan kayıtlar (home_featured_items: ContentType +
         kimlik). Öne çıkarma yoksa eski sitedeki gibi en yeni makale, deneme ve şiir; hiçbiri yoksa bölüm çizilmez. --}}
    @if ($reading !== [])
        <section class="section alt" data-test="okuma-kosesi">
            <div class="wrap">
                <div class="sec-head">
                    <div><span class="eyebrow">Yazılar</span>
                        <h2>Okuma Köşesi</h2>
                    </div><a href="/yazilar">Tümü →</a>
                </div>
                <div class="grid g3">
                    @foreach ($reading as $card)
                        <a class="card" href="{{ $card->url }}" data-test="okuma-kosesi-karti">
                            <span class="eyebrow">{{ $card->type->label() }}</span>
                            <h3>{{ $card->title }}</h3>
                            <p>{{ $card->excerpt }}</p><span class="more">Oku
                                @include('site.partials.icon', ['icon' => SiteIcon::Arrow])</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- İrfan Risaleleri: rafların sırasıyla ilk dört görünür eser (C5, /kitaplar ile aynı kart ızgarası). --}}
    @if ($books !== [])
        <section class="section" data-test="risale-kartlari">
            <div class="wrap">
                <div class="sec-head">
                    <div><span class="eyebrow">Tefekkür Denizi İrfan Külliyatı</span>
                        <h2>İrfan Risaleleri</h2>
                    </div><a href="/kitaplar">Tümü →</a>
                </div>
                @include('site.kulliyat.partials.books', ['books' => $books])
            </div>
        </section>
    @endif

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

    @if ($partner['visible'])
        <section class="section">
            <div class="wrap">
                <a class="td-link" href="{{ $partner['url'] }}"
                    @if (!LinkUrl::isInternal($partner['url'])) target="_blank" rel="noopener" @endif data-test="kardes-site">
                    <img src="{{ $shell->setting(SiteShell::PARTNER_LOGO) }}" alt="{{ $partner['title'] }}" width="600"
                        height="157" loading="lazy">
                    <div class="td-text">
                        @if ($partner['eyebrow'] !== '')
                            <span class="eyebrow">{{ $partner['eyebrow'] }}</span>
                        @endif
                        <h3>{{ $partner['title'] }}</h3>
                        @if ($partner['text'] !== '')
                            <p>{{ $partner['text'] }}</p>
                        @endif
                        @if ($partner['button'] !== '')
                            <span class="btn btn-gold">@include('site.partials.icon', ['icon' => SiteIcon::External]){{ $partner['button'] }}</span>
                        @endif
                    </div>
                </a>
            </div>
        </section>
    @endif
@endsection
