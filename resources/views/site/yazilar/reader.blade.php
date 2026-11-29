{{--
    Makale/deneme okuma sayfası (eski assets/app.js reader()): başlık bandı (tür · yazar · tarih · okuma süresi), okuma
    araçları, "Sesli Dinle" (ses varsa, TG-APP-21), içindekiler (en az iki bölüm başlığı, TG-APP-12), metin (ilk
    paragrafta dropcap), "PDF olarak indir" (PDF varsa) ve önceki/sonraki geçişi. .reader sınıfı okuma ilerleme
    çubuğunu açar (site.js). Değişkenler: $meta, $type, $writing, $bodyHtml (BlockRenderer çıktısı; güvenli),
    $toc (list<TocEntry>), $neighbours (Neighbours), $preview.
--}}
@php
    $headline = implode(
        ' · ',
        array_filter([$type->label(), 'Aykut Tosun', $writing->signedDate(), $writing->reading_time . ' dk okuma']),
    );
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => $writing->title,
        'subtitle' => $headline,
        'crumbs' => [[$type->pluralLabel(), $writing::listPath()]],
    ])
    <article class="reader" data-test="yazi-okuma">
        <div class="wrap narrow">
            @include('site.partials.reader-tools', ['shareTitle' => $writing->title])
            <x-site.sesli-dinle :record="$writing" />
            @if ($toc !== [])
                <nav class="r-toc" aria-label="İçindekiler" data-test="icindekiler">
                    <b>İçindekiler</b>
                    <ol>
                        @foreach ($toc as $entry)
                            <li><button type="button" data-goto="{{ $entry->id }}"
                                    data-test="icindekiler-baglanti">{{ $entry->text }}</button></li>
                        @endforeach
                    </ol>
                </nav>
            @endif
            <div class="prose" data-test="yazi-metin">
                @if ($writing->subtitle)
                    <p class="subtitle" data-test="yazi-alt-baslik">{{ $writing->subtitle }}</p>
                @endif
                {!! $bodyHtml !!}
            </div>
            <x-site.pdf-indir :record="$writing" />
            @if ($neighbours->previous || $neighbours->next)
                <div class="pager" data-test="yazi-gecis">
                    @if ($neighbours->previous)
                        <a href="{{ $neighbours->previous->path() }}" data-test="yazi-onceki">
                            <small>← Önceki</small>
                            <b>{{ $neighbours->previous->title }}</b>
                        </a>
                    @endif
                    @if ($neighbours->next)
                        <a class="next" href="{{ $neighbours->next->path() }}" data-test="yazi-sonraki">
                            <small>Sonraki →</small>
                            <b>{{ $neighbours->next->title }}</b>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </article>
@endsection
