{{--
    Risale / eser okuyucusu (eski P.risale()): başlık bandı, kapak + seri etiketi + okuma süresi + PDF, Sesli Dinle
    (yalnızca ses varsa), içindekiler (TG-APP-12), okuma araçları, gövde (<div class="prose risale">,
    RenderOptions::risale()), "Bu risaleyi PDF olarak indir" (yalnızca PDF varsa) ve seri içinde önceki/sonraki.
    .reader sınıfı site.js'in okuma ilerleme çubuğunu açar.
--}}
@php
    use App\Domain\Media\MediaRole;
    use App\Models\BookSeries;
    use App\View\Components\Site\RecordMedia;
    $cover = $book->firstMedia(MediaRole::Cover);
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@if ($cover !== null && $cover->isImage() && $cover->isReady())
    @push('head')
        @if ($cover->webpSrcset() !== '')
            <link rel="preload" as="image" type="image/webp" imagesrcset="{{ $cover->webpSrcset() }}" imagesizes="96px"
                fetchpriority="high">
        @else
            <link rel="preload" as="image" href="{{ $cover->url() }}" fetchpriority="high">
        @endif
    @endpush
@endif

@section('main')
    @include('site.partials.page-head', [
        'title' => $book->title,
        'subtitle' => $book->subtitle,
        'crumbs' => [['Kitaplar', '/kitaplar'], [$book->seriesLabel(), null]],
    ])
    <article class="reader" data-test="risale-okuyucu">
        <div class="wrap narrow">
            <div class="r-intro">
                <x-media.picture :media="$cover" sizes="96px" :priority="true" :alt="$book->title . ' kapak'" />
                <div>
                    <span class="eyebrow">{{ BookSeries::COLLECTION_NAME }} · {{ $book->seriesShortLabel() }}</span>
                    <p class="muted" data-test="okuma-suresi">Aykut Tosun · {{ $book->readingMinutes() }} dk okuma</p>
                    <x-site.pdf-indir :record="$book" :bare="true" class="r-pdf" />
                </div>
            </div>
            <x-site.sesli-dinle :record="$book" baslik="{{ $book->title }}" />
            @include('site.kulliyat.partials.toc', ['entries' => $book->tableOfContents()])
            @include('site.partials.reader-tools')
            <div class="prose risale" data-test="risale-metni">{!! $book->renderedBody() !!}</div>
            @if (RecordMedia::first($book, MediaRole::Pdf) !== null)
                <div class="r-end">
                    <x-site.pdf-indir :record="$book" :bare="true" class="btn-gold r-pdf"
                        label="Bu risaleyi PDF olarak indir" />
                </div>
            @endif
            @php
                [$previous, $next] = [$neighbours['previous'], $neighbours['next']];
            @endphp
            @if ($previous !== null || $next !== null)
                <div class="pager" data-test="risale-gecis">
                    @if ($previous !== null)
                        <a href="/risale/{{ $previous->slug }}" data-test="onceki-risale"><small>← Önceki
                                risale</small><b>{{ $previous->title }}</b></a>
                    @endif
                    @if ($next !== null)
                        <a class="next" href="/risale/{{ $next->slug }}" data-test="sonraki-risale"><small>Sonraki
                                risale →</small><b>{{ $next->title }}</b></a>
                    @endif
                </div>
            @endif
        </div>
    </article>
@endsection
