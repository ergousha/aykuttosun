{{--
    Genel sabit sayfa (/sayfa/{slug}): başlık, isteğe bağlı giriş metni, isteğe bağlı "Sesli Dinle" ve içerik
    blokları (BlockRenderer; eski makale gövdesiyle aynı işaretleme). Veri: App\Support\Pages\PageRenderer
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
            <x-site.sesli-dinle :record="$page" />
            @if ($body !== '')
                <div class="prose mt" data-test="sayfa-metni">{!! $body !!}</div>
            @endif
        </div>
    </section>
@endsection
