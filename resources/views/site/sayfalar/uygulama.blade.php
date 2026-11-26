{{--
    Uygulama kurulum rehberi (eski uygulama/index.html, assets/app.js P.uygulama). Adımlar panelde düzenlenir
    (StepMarkup: **kalın**, [[tuş]], [[{simge}tuş]]). Davranışlar site.js kancalarıdır (K-B3-01): data-install-native,
    data-install-button, data-os-tab/data-os-pane, data-share-site, data-standalone-note; QR kodu sunucuda çizilir.
    Veri: App\Support\Pages\PageRenderer ($page, $meta, $crumbs).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@php
    use App\Domain\Pages\StepMarkup;
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\SiteShell;
    $guide = $page->appGuide();
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $page->title,
        'subtitle' => $page->subtitle,
        'crumbs' => $crumbs,
    ])
    <section class="section">
        <div class="wrap">
            <div class="app-hero">
                <div>
                    @if ($guide->standaloneNote !== '')
                        <p class="note" data-standalone-note hidden><span class="ok">✓ Harika!</span>
                            {{ $guide->standaloneNote }}</p>
                    @endif
                    <div class="card install-native" data-install-native hidden>
                        <h2>{{ $guide->installTitle }}</h2>
                        <p>{{ $guide->installText }}</p>
                        <button type="button" class="btn btn-gold mt" data-install-button
                            data-test="uygulama-yukle">@include('site.partials.icon', ['icon' => SiteIcon::Download]){{ $guide->installButton }}</button>
                    </div>
                    <div class="tabs" role="tablist">
                        @foreach ($guide->platforms as $platform)
                            <button type="button" role="tab" data-os-tab="{{ $platform->key }}"
                                data-test="uygulama-sekmesi">{{ $platform->tab }}</button>
                        @endforeach
                    </div>
                    @foreach ($guide->platforms as $platform)
                        <div class="card" role="tabpanel" data-os-pane="{{ $platform->key }}"
                            data-test="uygulama-adimlari-{{ $platform->testSuffix() }}">
                            <h2>{{ $platform->heading }}</h2>
                            <ol class="steps">
                                @foreach ($platform->steps as $step)
                                    <li>{!! StepMarkup::render($step) !!}</li>
                                @endforeach
                            </ol>
                            @if ($platform->key === 'desktop')
                                @include('site.partials.qr-code')
                            @endif
                        </div>
                    @endforeach
                    @if ($guide->whyTitle !== '' || $guide->whyText !== '')
                        <div class="note mt"><b>{{ $guide->whyTitle }}</b> {{ $guide->whyText }}</div>
                    @endif
                    <div class="listen">
                        <button type="button" class="btn" data-share-site
                            data-test="uygulama-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share]){{ $guide->shareLabel }}</button>
                    </div>
                </div>
                <div>
                    <div class="phone">
                        <div class="phone-screen">
                            @for ($i = 0; $i < 6; $i++)
                                <i></i>
                            @endfor
                            <em class="me"><img src="{{ $shell->setting(SiteShell::APP_ICON) }}" alt="">A.
                                Tosun</em>
                            @for ($i = 0; $i < 5; $i++)
                                <i></i>
                            @endfor
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
