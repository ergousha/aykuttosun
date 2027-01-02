{{--
    Basında Yayımlananlar detay sayfası (/basinda/{slug}, #127): yayın künyesi, kapak/kupür görseli,
    isteğe bağlı metin ve içindekiler, PDF indir, Orijinal Yayına Git bağlantısı ve önceki/sonraki geçişi.
    Değişkenler: $meta, $publication (PressPublication), $cover (Media|null), $externalUrl (string|null),
    $hasBody (bool), $bodyHtml (string), $toc (list<TocEntry>), $neighbours (Neighbours), $preview (bool).
--}}
@php
    use App\Domain\Press\PressMedium;
    use App\Domain\Site\SiteIcon;

    $headline = implode(
        ' · ',
        array_filter([$publication->medium->label(), $publication->publication_name, $publication->publishedOnLabel()]),
    );
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => $publication->title,
        'subtitle' => $headline,
        'crumbs' => [
            ['Yazılar', '/yazilar'],
            [PressMedium::ALL_TITLE, PressMedium::ALL_PATH],
            [$publication->medium->pluralLabel(), $publication->medium->listPath()],
        ],
    ])
    <article @class(['reader' => $hasBody, 'section' => !$hasBody]) data-test="basinda-detay">
        <div class="wrap narrow">
            @if ($hasBody)
                @include('site.partials.reader-tools', ['shareTitle' => $publication->title])
            @endif

            <dl class="basinda-meta-kart" data-test="basinda-kunye">
                <div class="basinda-meta-oge">
                    <dt>Yayın Türü</dt>
                    <dd>{{ $publication->medium->label() }}</dd>
                </div>
                <div class="basinda-meta-oge">
                    <dt>Yayın Adı</dt>
                    <dd>{{ $publication->publication_name }}</dd>
                </div>
                @if ($publication->published_on)
                    <div class="basinda-meta-oge">
                        <dt>Yayın Tarihi</dt>
                        <dd>
                            <time datetime="{{ $publication->published_on->format('Y-m-d') }}">
                                {{ $publication->publishedOnLabel() }}
                            </time>
                        </dd>
                    </div>
                @endif
                @if ($publication->issue_info)
                    <div class="basinda-meta-oge">
                        <dt>Sayı / Sayfa No.</dt>
                        <dd>{{ $publication->issue_info }}</dd>
                    </div>
                @endif
                <div class="basinda-meta-oge">
                    <dt>Çalışmanın Türü</dt>
                    <dd>{{ $publication->work_type->label() }}</dd>
                </div>
            </dl>

            @if ($cover)
                <figure class="basinda-gorsel" data-test="basinda-gorsel">
                    <a class="basinda-gorsel-baglanti" href="{{ $cover->url() }}" target="_blank" rel="noopener noreferrer"
                        aria-label="{{ $publication->title }} görselini tam boyutta aç">
                        <x-media.picture :media="$cover" :alt="$publication->title . ' — ' . $publication->publication_name" sizes="(max-width: 760px) 100vw, 720px"
                            :priority="true" />
                    </a>
                    <figcaption class="basinda-gorsel-altyazi">
                        {{ $publication->publication_name }}@if ($publication->issue_info)
                            · {{ $publication->issue_info }}
                        @endif
                        · Tam boyut için görsele dokunun
                    </figcaption>
                </figure>
            @endif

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

            @if ($hasBody)
                <div class="prose" data-test="basinda-metin">
                    {!! $bodyHtml !!}
                </div>
            @elseif ($publication->excerpt)
                <div class="prose basinda-aciklama" data-test="basinda-aciklama">
                    <p>{{ $publication->excerpt }}</p>
                </div>
            @endif

            @if ($publication->hasMediaFor(\App\Domain\Media\MediaRole::Pdf) || $externalUrl !== null)
                <div class="basinda-eylemler" data-test="basinda-eylemler">
                    <x-site.pdf-indir :record="$publication" :bare="true" />
                    @if ($externalUrl !== null)
                        <a class="btn btn-gold sm" href="{{ $externalUrl }}" target="_blank" rel="noopener noreferrer"
                            data-test="basinda-orijinal-baglanti">
                            @include('site.partials.icon', ['icon' => SiteIcon::External])Orijinal Yayına Git
                        </a>
                    @endif
                </div>
            @endif

            @if ($neighbours->previous || $neighbours->next)
                <div class="pager" data-test="basinda-gecis">
                    @if ($neighbours->previous)
                        <a href="{{ $neighbours->previous->path() }}" data-test="basinda-onceki">
                            <small>← Önceki</small>
                            <b>{{ $neighbours->previous->title }}</b>
                        </a>
                    @endif
                    @if ($neighbours->next)
                        <a class="next" href="{{ $neighbours->next->path() }}" data-test="basinda-sonraki">
                            <small>Sonraki →</small>
                            <b>{{ $neighbours->next->title }}</b>
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </article>
@endsection
