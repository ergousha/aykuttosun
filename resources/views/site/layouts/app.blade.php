{{--
    Ziyaretçi sitesinin ana düzeni (eski tools/template.html). Kullanım:

        @extends('site.layouts.app', ['meta' => new \App\Support\Site\PageMeta(title: 'Makaleler')])
        @section('main') … @endsection

    Değişkenler: $meta (PageMeta|null), $minimal (bool: veritabanına dokunmayan kabuk; 500/503 hata sayfaları).
    Ek <head> etiketleri: @push('head'); sayfa sonu betikleri: @push('scripts') (her <script> nonce="{{ csp_nonce() }}" taşır).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@php
    if ($minimal ?? false) {
        $shell->withoutDatabase();
    }
    $meta ??= new \App\Support\Site\PageMeta();
    \Illuminate\Support\Facades\Vite::useCspNonce(csp_nonce());
@endphp
<!doctype html>
<html lang="tr">

<head>
    @include('site.layouts.partials.head')
</head>

<body>
    <a class="skip" href="#main" data-test="skip-link">İçeriğe geç</a>

    @include('site.layouts.partials.header')
    @include('site.layouts.partials.drawer')

    <main id="main" tabindex="-1">
        <div class="fade">
            @yield('main')
        </div>
    </main>

    @include('site.layouts.partials.footer')
    @include('site.layouts.partials.tabbar')
    @include('site.layouts.partials.install-toast')

    @stack('scripts')
</body>

</html>
