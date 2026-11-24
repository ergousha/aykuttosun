{{--
    Şiir okuma sayfası ve önizlemesi (eski assets/app.js reader(…, poem=true); baş etiketleri ve JSON-LD
    tools/build.js "siir"). Şiir ortalı özel tipografiyle (.prose.poem): her kıta bir <p>, mısralar satır sonuyla;
    imza son kıta. "Sesli Dinle" yalnızca ses varsa, "PDF olarak indir" yalnızca PDF varsa (K-C0-02).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Support\Site\PageMeta;

    $written = $poem->writtenAtLabel();
    $meta = new PageMeta(
        title: $poem->title . ' – Şiir',
        description: $poem->metaDescription(),
        canonicalPath: $poem->path(),
        ogType: 'article',
        noindex: $preview,
        jsonLd: [
            [
                '@type' => 'CreativeWork',
                'genre' => 'Şiir',
                'name' => $poem->title,
                'author' => $schema->author(),
                'inLanguage' => 'tr-TR',
                'url' => $shell->canonicalUrl($poem->path()),
                'text' => $poem->structuredText(),
            ],
            $schema->breadcrumbs([['Şiirler', '/siirler'], [$poem->title, $poem->path()]]),
        ],
    );
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $poem->title,
        'subtitle' => 'Şiir · Aykut Tosun' . ($written === null ? '' : ' · ' . $written),
        'crumbs' => [['Şiirler', '/siirler']],
    ])
    <article class="reader" data-test="siir-okuma">
        <div class="wrap narrow">
            @include('site.partials.reader-tools', [
                'shareTitle' => $poem->title . ' – Şiir | Aykut Tosun',
            ])
            <x-site.sesli-dinle :record="$poem" />
            <div class="prose poem" data-test="siir-metni">{!! $poem->renderedPoem() !!}</div>
            <x-site.pdf-indir :record="$poem" />
            <div class="pager">
                @if ($previous)
                    <a href="{{ $previous->path() }}" data-test="siir-onceki"><small>←
                            Önceki</small><b>{{ $previous->title }}</b></a>
                @endif
                @if ($next)
                    <a class="next" href="{{ $next->path() }}" data-test="siir-sonraki"><small>Sonraki
                            →</small><b>{{ $next->title }}</b></a>
                @endif
            </div>
        </div>
    </article>
@endsection
