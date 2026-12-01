@php
    $siteName = $shell->siteName();
    $title = $meta->fullTitle($siteName);
    $description = $meta->descriptionOr($shell->setting(\App\Support\Site\SiteShell::DESCRIPTION));
    $canonical = $shell->canonicalUrl($meta->canonicalPath);
    $image = $shell->absoluteUrl($meta->image ?? $shell->setting(\App\Support\Site\SiteShell::OG_IMAGE));
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="td-theme-default" content="{{ $shell->defaultTheme()->value }}">
{{-- Tema ve yazı boyutu boyamadan önce uygulanır (FOUC yok); eski "/#/…" bağlantıları gerçek adrese gider. --}}
<script nonce="{{ csp_nonce() }}">
    (function(d) {
        var h = location.hash;
        if (/^#\/[\w\-\/%.]+$/.test(h)) {
            var p = h.replace(/^#\/+/, '').replace(/\/+$/, '');
            if (p && p.indexOf('//') < 0) {
                location.replace('/' + p);
            }
        }
        var t = null,
            m = document.querySelector('meta[name="td-theme-default"]'),
            def = m ? m.content : 'system',
            q = location.search.match(/[?&]tema=(light|dark)(?:&|$)/);
        try {
            t = localStorage.getItem('td-theme');
            var rs = localStorage.getItem('td-rs');
            if (rs && /^[0-9.]+$/.test(rs)) {
                d.style.setProperty('--rs', rs);
            }
        } catch (e) {}
        if (q) {
            t = q[1];
        }
        if (t !== 'light' && t !== 'dark') {
            t = def === 'light' || def === 'dark' ? def : null;
        }
        if (t) {
            d.dataset.theme = t;
        }
        var ua = navigator.userAgent;
        d.dataset.os =
            /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1) ?
            'ios' :
            /Android/i.test(ua) ?
            'android' :
            'desktop';
        if (
            (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
            navigator.standalone === true
        ) {
            d.dataset.standalone = '1';
        }
    })(document.documentElement);
</script>
<title>{{ $title }}</title>
<meta name="description" content="{{ $description }}">
<link rel="canonical" href="{{ $canonical }}">
<meta name="robots" content="{{ $meta->robots() }}">
<meta name="author" content="Aykut Tosun">
<meta name="theme-color" content="{{ \App\Support\Site\SiteShell::THEME_COLOR }}">
<meta name="format-detection" content="telephone=no">
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:locale" content="tr_TR">
<meta property="og:type" content="{{ $meta->ogType }}">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:image" content="{{ $image }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $title }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $image }}">
@if ($meta->jsonLd !== [])
    <script type="application/ld+json" nonce="{{ csp_nonce() }}">{!! \App\Support\Site\StructuredData::encode($meta->jsonLd) !!}</script>
@endif

<link rel="manifest" href="{{ route('site.manifest', absolute: false) }}">
<link rel="icon" type="image/png" sizes="32x32" href="/icons/favicon-32.png">
<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="{{ $siteName }}">

@vite(['resources/css/site.css', 'resources/css/site-extra.css', 'resources/js/site.js'])
@stack('head')
@php
    // Gövde ve başlık yazı tiplerinin latin alt kümesi CSS ve LCP görselinden sonra önceden yüklenir; geliştirme sunucusunda yok.
    $fontPreloads = \Illuminate\Support\Facades\Vite::isRunningHot()
        ? []
        : array_filter(
            array_map(
                [\App\Support\Site\BuildManifest::default(), 'url'],
                [
                    'resources/fonts/source-sans-3-normal-latin.woff2',
                    'resources/fonts/cormorant-garamond-normal-latin.woff2',
                ],
            ),
        );
@endphp
@foreach ($fontPreloads as $fontUrl)
    <link rel="preload" href="{{ $fontUrl }}" as="font" type="font/woff2" crossorigin>
@endforeach
