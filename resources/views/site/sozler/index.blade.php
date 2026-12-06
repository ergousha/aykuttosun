{{--
    Sözler (C4, İG §4.4/§7): eski sozler/index.html ile aynı işaretleme. Arama ve "Rastgele" istemci tarafındadır
    (resources/js/moduller/sozler.js, TG-APP-22): yazarken ağ isteği yoktur, önbellekten açılan sayfada
    (çevrimdışı) da çalışır. Kopyala/Paylaş düğmeleri site.js kancalarıyla imzalıdır (K-B3-01).
    $sayings: Collection<Saying> (görünen sözler, sort_order sırasıyla; ses dosyaları önceden yüklü).
--}}
@inject('schema', 'App\Support\Site\StructuredData')
@php
    use App\Domain\Site\SiteIcon;
    use App\Domain\Text\ExcerptGenerator;
    use App\Support\Site\PageMeta;
    $sample = $sayings->get(1) ?? $sayings->first();
    $description =
        $sayings->count() .
        ' hikmetli söz.' .
        ($sample ? ' “' . ExcerptGenerator::generate($sample->text, 120) . '” — Aykut Tosun' : '');
    $collection = [
        '@type' => 'CollectionPage',
        'name' => 'Aykut Tosun Sözleri',
        'url' => url('/sozler'),
        'inLanguage' => 'tr-TR',
        'hasPart' => $sayings
            ->map(fn($saying) => ['@type' => 'Quotation', 'text' => $saying->text, 'creator' => $schema->author()])
            ->values()
            ->all(),
    ];
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: 'Aykut Tosun Sözleri: Hikmetli ve Tasavvufî Sözler', description: $description, titleIsFull: true, jsonLd: [$collection, $schema->breadcrumbs([['Sözler', '/sozler']])]),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Sözler',
        'subtitle' => 'Aykut Tosun’dan hikmetli sözler',
        'crumbs' => [['Ana Sayfa', '/'], ['Sözler', null]],
    ])
    <section class="section" data-sozler data-sira-kapsayici>
        <div class="wrap">
            <div class="search-row">
                <input class="search" id="sozSearch" type="search" placeholder="Sözlerde ara… (ör. aşk, dert, gönül)"
                    aria-label="Sözlerde ara" autocomplete="off" data-soz-ara data-test="soz-arama">
                @include('site.partials.siralama-secici', [
                    'id' => 'sozSort',
                    'storageKey' => 'td-sira-sozler',
                    'manualOrder' => $manualOrder ?? false,
                    'testPrefix' => 'soz',
                    'inline' => true,
                ])
                <button type="button" class="btn" id="sozRandom" data-soz-rastgele
                    data-test="rastgele-soz">@include('site.partials.icon', ['icon' => SiteIcon::Shuffle])Rastgele</button>
            </div>
            <div class="soz-grid" id="sozGrid" data-sira-liste>
                @foreach ($sayings as $saying)
                    @include('site.sozler.partials.soz-karti', [
                        'saying' => $saying,
                        'sortIndex' => $loop->index,
                    ])
                @endforeach
            </div>
            <p class="muted center" id="sozEmpty" data-soz-bos data-test="soz-sonuc-yok"
                @if ($sayings->isNotEmpty()) hidden @endif>
                Sonuç bulunamadı.</p>
        </div>
    </section>
@endsection
