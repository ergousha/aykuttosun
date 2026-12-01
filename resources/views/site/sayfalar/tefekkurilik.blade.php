{{--
    Tefekkürîlik / Tefekkür Denizi İrfan Okulu (/tefekkurilik): başlık, isteğe bağlı giriş metni, isteğe
    bağlı "Sesli Dinle" ve içerik blokları (BlockRenderer). Veri: App\Support\Pages\PageRenderer
    ($page, $meta, $crumbs, $body).
--}}
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $page->title,
        'subtitle' => $page->subtitle,
        'crumbs' => $crumbs,
    ])
    <section class="section">
        <div class="wrap narrow">
            @include('site.sayfalar.partials.tefekkurilik-tabs', ['tabs' => $tabs, 'page' => $page])
            <x-site.sesli-dinle :record="$page" />
            @if ($body !== '')
                <div class="prose tefekkurilik-metin" data-test="tefekkurilik-metni">{!! $body !!}</div>
            @endif
        </div>
    </section>
@endsection
