{{--
    Şiirler listesi (eski assets/app.js P.siirler + rows(); baş etiketleri tools/build.js "siirler"). Satırlar panel
    sırasıyla numaralanır; sesi olan şiirde "Sesli Dinle" göstergesi (K-C0-02).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\PageMeta;

    $titles = $poems->take(5)->pluck('title')->implode(', ');
    $items = [];
    foreach ($poems as $index => $item) {
        $items[] = [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'url' => $shell->canonicalUrl($item->path()),
            'name' => $item->title,
        ];
    }
    $meta = new PageMeta(
        title: 'Şiirler',
        description: 'Aykut Tosun’un aşk, hâl ve hakikat üzerine tasavvufî şiirleri.' .
            ($titles === '' ? '' : ' ' . $titles . '…'),
        jsonLd: [
            [
                '@type' => 'CollectionPage',
                'name' => 'Şiirler',
                'url' => $shell->canonicalUrl('/siirler'),
                'inLanguage' => 'tr-TR',
                'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
            ],
            $schema->breadcrumbs([['Şiirler', '/siirler']]),
        ],
    );
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Şiirler',
        'subtitle' => 'Aykut Tosun',
        'crumbs' => [['Ana Sayfa', '/'], ['Şiirler', null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            @if ($poems->isEmpty())
                <p class="muted" data-test="siir-listesi-bos">Henüz yayımlanmış şiir yok.</p>
            @else
                <div class="list" data-test="siir-listesi">
                    @foreach ($poems as $poem)
                        <a class="row" href="{{ $poem->path() }}" data-test="siir-satiri"><span
                                class="num">{{ $loop->iteration }}</span><span
                                class="t"><b>{{ $poem->title }}</b><span>
                                    @if ($poem->written_at)
                                        <time
                                            datetime="{{ $poem->written_at->format('Y-m-d') }}">{{ $poem->writtenAtLabel() }}</time>
                                        ·
                                    @endif{{ $poem->excerpt() }}
                                </span>
                                <x-site.sesli-dinle-simge :record="$poem" class="siir-simge" />
                            </span>@include('site.partials.icon', ['icon' => SiteIcon::Chevron])</a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
