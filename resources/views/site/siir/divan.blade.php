{{--
    Nutuklar ve Hikmetler Divânı (/siirler/divan): her iki alt başlığı ("Nutuklar" ve "Hikmetler")
    listeleriyle birlikte sunar. Değişkenler: $nutuklar (Collection<Poem>), $hikmetler (Collection<Poem>).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Poetry\PoemCategory;
    use App\Support\Site\PageMeta;

    $allEntries = $nutuklar->concat($hikmetler);
    $titles = $allEntries->take(5)->pluck('title')->implode(', ');
    $items = [];
    foreach ($allEntries as $index => $item) {
        $items[] = [
            '@type' => 'ListItem',
            'position' => $index + 1,
            'url' => $shell->canonicalUrl($item->path()),
            'name' => $item->title,
        ];
    }

    $meta = new PageMeta(
        title: PoemCategory::DIVAN_TITLE,
        description: 'Aykut Tosun’un Nutuklar ve Hikmetler Divânı: tasavvufî nutuklar ve manzum hikmetler.' .
            ($titles === '' ? '' : ' ' . $titles . '…'),
        canonicalPath: PoemCategory::DIVAN_PATH,
        jsonLd: [
            [
                '@type' => 'CollectionPage',
                'name' => PoemCategory::DIVAN_TITLE,
                'url' => $shell->canonicalUrl(PoemCategory::DIVAN_PATH),
                'inLanguage' => 'tr-TR',
                'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
            ],
            $schema->breadcrumbs([
                ['Şiirler', PoemCategory::Siir->listPath()],
                [PoemCategory::DIVAN_TITLE, PoemCategory::DIVAN_PATH],
            ]),
        ],
    );
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => PoemCategory::DIVAN_TITLE,
        'subtitle' => 'Nutuklar ve Hikmetler · Aykut Tosun',
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Şiirler', PoemCategory::Siir->listPath()],
            [PoemCategory::DIVAN_TITLE, null],
        ],
    ])
    <section class="section" data-siir data-sira-kapsayici>
        <div class="wrap narrow">
            @include('site.siir.partials.tabs', [
                'activeMain' => 'divan',
                'activeSub' => 'tumu',
            ])
            @if ($nutuklar->isNotEmpty() || $hikmetler->isNotEmpty())
                @include('site.partials.siralama-secici', [
                    'id' => 'divanSort',
                    'storageKey' => 'td-sira-divan',
                    'manualOrder' => $manualOrder ?? false,
                    'testPrefix' => 'siir',
                ])
            @endif

            <div class="siir-bolum" id="nutuklar" data-test="divan-nutuklar">
                <div class="sec-head siir-bolum-baslik">
                    <h2>Nutuklar</h2>
                    <a href="{{ PoemCategory::Nutuk->listPath() }}" data-test="divan-nutuklar-link">Tümü →</a>
                </div>
                @include('site.siir.partials.list', [
                    'poems' => $nutuklar,
                    'emptyText' => PoemCategory::Nutuk->emptyText(),
                    'listTest' => 'divan-nutuklar-listesi',
                    'emptyTest' => 'divan-nutuklar-bos',
                ])
            </div>

            <div class="siir-bolum" id="hikmetler" data-test="divan-hikmetler">
                <div class="sec-head siir-bolum-baslik">
                    <h2>Hikmetler</h2>
                    <a href="{{ PoemCategory::Hikmet->listPath() }}" data-test="divan-hikmetler-link">Tümü →</a>
                </div>
                @include('site.siir.partials.list', [
                    'poems' => $hikmetler,
                    'emptyText' => PoemCategory::Hikmet->emptyText(),
                    'listTest' => 'divan-hikmetler-listesi',
                    'emptyTest' => 'divan-hikmetler-bos',
                ])
            </div>
        </div>
    </section>
@endsection
