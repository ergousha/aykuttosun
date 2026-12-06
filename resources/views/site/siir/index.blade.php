{{--
    Şiirler (/siirler), Nutuklar (/siirler/nutuklar) ve Hikmetler (/siirler/hikmetler) listeleri.
    Satırlar panel sırasıyla numaralanır; sesi olan kayıtta "Sesli Dinle" göstergesi (K-C0-02).
    Değişkenler: $category (PoemCategory), $poems (Collection<Poem>).
--}}
@inject('shell', 'App\Support\Site\SiteShell')
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Poetry\PoemCategory;
    use App\Support\Site\PageMeta;

    $category ??= PoemCategory::Siir;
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

    $isDivan = $category->isDivan();
    $pageTitle = $isDivan ? $category->pluralLabel() . ' – ' . PoemCategory::DIVAN_TITLE : $category->pluralLabel();
    $subtitle = $isDivan ? PoemCategory::DIVAN_TITLE . ' · Aykut Tosun' : 'Aykut Tosun';
    $schemaCrumbs = $isDivan
        ? [
            ['Şiirler', PoemCategory::Siir->listPath()],
            [PoemCategory::DIVAN_TITLE, PoemCategory::DIVAN_PATH],
            [$category->pluralLabel(), $category->listPath()],
        ]
        : [['Şiirler', PoemCategory::Siir->listPath()]];
    $pageCrumbs = $isDivan
        ? [
            ['Ana Sayfa', '/'],
            ['Şiirler', PoemCategory::Siir->listPath()],
            [PoemCategory::DIVAN_TITLE, PoemCategory::DIVAN_PATH],
            [$category->pluralLabel(), null],
        ]
        : [['Ana Sayfa', '/'], ['Şiirler', null]];

    $meta = new PageMeta(
        title: $pageTitle,
        description: $category->descriptionPrefix() . ($titles === '' ? '' : ' ' . $titles . '…'),
        canonicalPath: $category->listPath(),
        jsonLd: [
            [
                '@type' => 'CollectionPage',
                'name' => $category->pluralLabel(),
                'url' => $shell->canonicalUrl($category->listPath()),
                'inLanguage' => 'tr-TR',
                'mainEntity' => ['@type' => 'ItemList', 'itemListElement' => $items],
            ],
            $schema->breadcrumbs($schemaCrumbs),
        ],
    );

    $activeSub = match ($category) {
        PoemCategory::Nutuk => 'nutuklar',
        PoemCategory::Hikmet => 'hikmetler',
        default => null,
    };
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $category->pluralLabel(),
        'subtitle' => $subtitle,
        'crumbs' => $pageCrumbs,
    ])
    <section class="section" data-siir data-sira-kapsayici>
        <div class="wrap narrow">
            @include('site.siir.partials.tabs', [
                'activeMain' => $isDivan ? 'divan' : 'siirler',
                'activeSub' => $activeSub,
            ])
            @if ($poems->isNotEmpty())
                @include('site.partials.siralama-secici', [
                    'id' => 'siirSort',
                    'storageKey' => 'td-sira-' . $category->value,
                    'manualOrder' => $manualOrder ?? false,
                    'testPrefix' => 'siir',
                ])
            @endif
            @include('site.siir.partials.list', [
                'poems' => $poems,
                'emptyText' => $category->emptyText(),
            ])
        </div>
    </section>
@endsection
