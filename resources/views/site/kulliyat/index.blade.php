{{--
    /kitaplar ve /kitaplar/{slug}: görünür külliyat serileri için dinamik sekme çubuğu ve seçili serinin
    başlık + eser kartları; görünür eseri olmayan seri "Yakında…" kartıdır (İG §4.5). Seri önizlemesi
    (/onizleme/kulliyat-serisi/{id}) aynı görünümü kullanır.
--}}
@php
    use App\Domain\Site\SiteIcon;
    use App\Models\BookSeries;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Kitaplar',
        'subtitle' => BookSeries::COLLECTION_NAME,
        'crumbs' => $crumbs,
    ])
    <section class="section">
        <div class="wrap">
            @include('site.kulliyat.partials.tabs', [
                'tabs' => $tabs,
                'active' => $active,
                'defaultSeries' => $defaultSeries,
            ])
            @if ($active !== null)
                @if ($active->visibleBooks->isNotEmpty())
                    <div class="kulliyat-seri" id="{{ $active->slug }}" data-test="kulliyat-seri">
                        <div class="sec-head">
                            <h2>{{ $active->title }}</h2>
                        </div>
                        @if (filled($active->description))
                            <p class="kulliyat-seri-aciklama">{{ $active->description }}</p>
                        @endif
                        @include('site.kulliyat.partials.books', ['books' => $active->visibleBooks])
                    </div>
                @else
                    <div class="card kulliyat-seri-kart" id="{{ $active->slug }}" data-test="kulliyat-seri">
                        <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Book])</div>
                        <h2>{{ $active->title }}</h2>
                        @if (filled($active->description))
                            <p class="kulliyat-seri-aciklama">{{ $active->description }}</p>
                        @endif
                        <p data-test="kulliyat-yakinda">Yakında…</p>
                    </div>
                @endif
            @else
                <div class="card" data-test="kulliyat-bos">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Book])</div>
                    <h2>Eserler hazırlanıyor</h2>
                    <p>Yakında…</p>
                </div>
            @endif
        </div>
    </section>
@endsection
