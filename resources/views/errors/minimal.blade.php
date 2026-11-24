{{--
    Hata sayfalarının ortak düzeni (TG-SEC-18): sitenin görünümüyle, Türkçe; yığın izi, dosya yolu veya sürüm
    bilgisi göstermez. Laravel'in "errors::minimal" görünümünün yerine geçer; böylece ayrıca tanımlanmamış kodlar
    (401, 402 …) da aynı görünümü alır. 5xx sayfaları veritabanına dokunmaz (bakım, veritabanı hatası).
--}}
@php
    use App\Support\Site\PageMeta;
    $errorTitle = trim($__env->yieldContent('title')) ?: 'Bir sorun oluştu';
    $errorCode = trim($__env->yieldContent('code'));
    // Genel 4xx/5xx görünümleri kod bölümü tanımlamaz: gerçek durum kodu istisnadan alınır.
    if ($errorCode === '' && isset($exception) && method_exists($exception, 'getStatusCode')) {
        $errorCode = (string) $exception->getStatusCode();
    }
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: $errorTitle, noindex: true),
    'minimal' => str_starts_with($errorCode, '5'),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => $errorTitle,
        'subtitle' => trim($__env->yieldContent('message')),
    ])
    <section class="section">
        <div class="wrap center">
            @if ($errorCode !== '')
                <p class="error-code" data-test="error-code">{{ $errorCode }}</p>
            @endif
            <a class="btn btn-gold" href="/" data-test="error-home">Ana Sayfaya Dön</a>
        </div>
    </section>
@endsection
