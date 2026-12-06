{{--
    /etkinlikler — Sekme 1: Açık Etkinlikler (#65, "site" grubu — tam sayfa önbellekli).
    Yalnızca registration_required = false olan yaklaşan görünür etkinlikler listelenir.
    Değişkenler: $meta, $events (list<EventPublicView>), $emptyMessage.
--}}
@php
    use App\Support\Events\EventPages;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => EventPages::LIST_TITLE,
        'subtitle' => EventPages::LIST_SUBTITLE,
        'crumbs' => [['Ana Sayfa', '/'], [EventPages::LIST_TITLE, null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            @include('site.etkinlik.partials.tabs', ['active' => 'acik'])

            @if ($events === [])
                <div class="card center" data-test="etkinlik-yok">
                    <h2>Yaklaşan açık etkinlikler</h2>
                    <p>{{ $emptyMessage }}</p>
                </div>
            @else
                <h2 class="etkinlik-bolum-baslik">Yaklaşan açık etkinlikler</h2>
                <div data-test="etkinlik-listesi">
                    @foreach ($events as $event)
                        @include('site.etkinlik.partials.kart', ['event' => $event])
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
