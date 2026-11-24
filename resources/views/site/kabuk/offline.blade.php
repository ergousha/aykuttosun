{{-- Çevrimdışı yedek sayfası: service worker, bağlantı yokken önbellekte olmayan sayfalar için bunu gösterir. --}}
@php
    use App\Support\Site\PageMeta;
@endphp
@extends('site.layouts.app', ['meta' => new PageMeta(title: 'Çevrimdışı', noindex: true)])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'İnternet bağlantısı yok',
        'subtitle' => 'Bu sayfa henüz cihazınıza kaydedilmedi.',
    ])
    <section class="section">
        <div class="wrap narrow center">
            <p>Daha önce açtığınız yazı, şiir ve sözler bağlantı olmadan da okunabilir. Bağlantınız geri geldiğinde sayfayı
                yenileyin.</p>
            <div class="listen listen-center">
                <a class="btn btn-gold" href="/" data-test="offline-home">Ana Sayfaya Dön</a>
                <button class="btn" type="button" data-reload data-test="offline-reload">Yeniden dene</button>
            </div>
        </div>
    </section>
@endsection
