{{--
    Katılım talebi alındı (İG §4.7.2 "Başvuru Alındı Bilgilendirmesi"): talebin alındığı ve onaylanınca bağlantının
    etkinlik öncesinde WhatsApp ile iletileceği. Engellenen numara da aynı iletiyi görür (K-D1-03).
    Değişkenler: $meta, $event (EventPublicView), $result (RegistrationResult), $message.
--}}
@php
    use App\Domain\Site\SiteIcon;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Katılım Talebi',
        'subtitle' => $event->title,
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Etkinlikler', '/etkinlikler'],
            [$event->title, $event->path],
            ['Katılım Talebi', null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
            <div class="card center" role="status" data-test="katilim-alindi" data-sonuc="{{ $result->value }}">
                <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])</div>
                <h3>{{ $result->title() }}</h3>
                <p>{{ $message }}</p>
                <p class="muted">{{ $event->time->longDate() }} · {{ $event->time->timeRange() }} · {{ $event->place }}</p>
                <div class="listen listen-center">
                    <a class="btn" href="{{ $event->path }}">Etkinlik sayfası</a>
                    <a class="btn" href="/etkinlikler">Tüm etkinlikler</a>
                </div>
            </div>
        </div>
    </section>
@endsection
