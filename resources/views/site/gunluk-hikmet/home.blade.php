{{--
    Ana sayfa (C1, İG §4.1): eski sitenin index.html'i ile aynı işaretleme ve sıra. Değişkenler (HomeController):
    $wisdom (HomeWisdom), $showcase (HomeShowcase), $reading/$talks/$books (list<ShowcaseCard>).
    Başka modüllerin verisine dayanan bölümler kart yoksa hiç çizilmez.
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Media\MediaRole;
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\LinkUrl;
    use App\Support\Site\PageMeta;
    use App\Support\Site\SiteShell;
    $partner = $showcase->partner();
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Aykut Tosun | Tasavvuf, İrfan ve Mesnevî Sohbetleri', description: 'Aykut Tosun’un Mesnevî-i Şerîf ve İrfan sohbetleri, İrfan Risaleleri, makaleler, denemeler, şiirler ve hikmetli sözler. Kur’ân-ı Kerîm ve sahih sünnet ekseninde tasavvuf ve irfan.', titleIsFull: true, jsonLd: [$schema->website(), $schema->author()]),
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

    {{-- ENTEGRASYON: Sohbet serileri C6'nın App\Models\TalkSeries modelinden (ContentType::Sohbet) gelir; model
         yoksa bölüm çizilmez. Kart: başlık + kısa açıklama + /sohbet/{slug} (ShowcaseCard; model farklı alan
         adları kullanıyorsa App\Models\Contracts\ShowcaseContent'i uygulasın). --}}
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

    @if ($wisdom->saying)
        <section class="section">
            <div class="wrap">
                @include('site.gunluk-hikmet.partials.gunun-sozu', ['saying' => $wisdom->saying])
            </div>
        </section>
    @endif

    {{-- ENTEGRASYON: Okuma Köşesi panelde "Ana Sayfa Vitrini"nden öne çıkarılan kayıtlardır (home_featured_items:
         ContentType + kimlik). Öne çıkarma yoksa eski sitedeki gibi en yeni makale, deneme ve şiir (C2 Article/Essay,
         C3 Poem); hiçbiri yoksa bölüm çizilmez. --}}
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

    {{-- ENTEGRASYON: İrfan Risaleleri C5'in App\Models\Book modelinden (ContentType::Eser): kapak (MediaRole::Cover),
         başlık, alt başlık (subtitle), /risale/{slug} ve PDF (MediaRole::Pdf). Model yoksa bölüm çizilmez. --}}
    @if ($books !== [])
        <section class="section" data-test="risale-kartlari">
            <div class="wrap">
                <div class="sec-head">
                    <div><span class="eyebrow">Tefekkür Denizi İrfan Külliyatı</span>
                        <h2>İrfan Risaleleri</h2>
                    </div><a href="/kitaplar">Tümü →</a>
                </div>
                <div class="grid books">
                    @foreach ($books as $book)
                        @php
                            $cover = $book->cover();
                            $pdf = method_exists($book->record, 'firstMedia')
                                ? $book->record->firstMedia(MediaRole::Pdf)
                                : null;
                            $subtitle = $book->attribute('subtitle');
                        @endphp
                        <div class="book">
                            <a class="cover" href="{{ $book->url }}">
                                @if ($cover)
                                    <x-media.picture :media="$cover" sizes="(min-width: 768px) 233px, 45vw"
                                        :alt="'İrfan Risaleleri ' . $loop->iteration . ': ' . $book->title" />
                                @endif
                            </a>
                            <a class="book-t" href="{{ $book->url }}"><b>{{ $book->title }}</b></a>
                            <small>{{ $subtitle !== '' ? $subtitle : 'İrfan Risaleleri – ' . $loop->iteration }}</small>
                            <div class="book-btns">
                                <a class="btn btn-gold sm" href="{{ $book->url }}">@include('site.partials.icon', ['icon' => SiteIcon::Book])Oku</a>
                                @if ($pdf?->url())
                                    <a class="btn sm" href="{{ $pdf->url() }}"
                                        download>@include('site.partials.icon', ['icon' => SiteIcon::Download])PDF</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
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
