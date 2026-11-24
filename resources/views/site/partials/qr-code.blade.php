{{--
    "QR ile aç": site adresinin (veya $url'nin) QR kodu, satır içi SVG. Kullanım:
    @include('site.partials.qr-code') veya @include('site.partials.qr-code', ['url' => 'https://…'])
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@php
    $qrUrl = $url ?? $shell->baseUrl() . '/';
@endphp
<div class="qr mt" id="qr" data-test="qr-code">{!! app(\App\Support\Site\QrCode::class)->svg($qrUrl) !!}</div>
<p class="center muted qr-caption">{{ $qrUrl }}</p>
