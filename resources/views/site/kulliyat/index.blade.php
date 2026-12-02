{{--
    /kitaplar (eski P.kitaplar()): her görünür seri için başlık + eser kartları; görünür eseri olmayan seri
    "Yakında…" kartıdır (İG §4.5). Seri önizlemesi (/onizleme/kulliyat-serisi/{id}) aynı görünümü kullanır.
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
        'crumbs' => [['Ana Sayfa', '/'], ['Kitaplar', null]],
    ])
    <section class="section">
        <div class="wrap">
            @forelse ($shelves as $series)
                @if ($series->visibleBooks->isNotEmpty())
                    <div class="kulliyat-seri" id="{{ $series->slug }}" data-test="kulliyat-seri">
                        <div class="sec-head">
                            <h2>{{ $series->title }}</h2>
                        </div>
                        @if (filled($series->description))
                            <p class="kulliyat-seri-aciklama">{{ $series->description }}</p>
                        @endif
                        @include('site.kulliyat.partials.books', ['books' => $series->visibleBooks])
                    </div>
                @else
                    <div class="card mt kulliyat-seri-kart" id="{{ $series->slug }}" data-test="kulliyat-seri">
                        <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Book])</div>
                        <h3>{{ $series->title }}</h3>
                        @if (filled($series->description))
                            <p class="kulliyat-seri-aciklama">{{ $series->description }}</p>
                        @endif
                        <p data-test="kulliyat-yakinda">Yakında…</p>
                    </div>
                @endif
            @empty
                <div class="card" data-test="kulliyat-bos">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Book])</div>
                    <h3>Eserler hazırlanıyor</h3>
                    <p>Yakında…</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
