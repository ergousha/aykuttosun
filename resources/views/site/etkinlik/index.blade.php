{{--
    /etkinlikler (eski P.etkinlikler): yaklaşan etkinlikler başlangıç sırasıyla (biten etkinlik kendiliğinden düşer,
    geçmiş arşivi panelde); hiç yoksa ayarlardaki bilgilendirme metni (İG §4.7.1). Altta eski sitenin bilgilendirme
    kartı (metin ayarlardan, düğmeler okulun Instagram ve WhatsApp kanallarından).
    Değişkenler: $meta, $events (list<EventPublicView>), $emptyMessage, $infoText, $channels (list<ContactChannel>).
--}}
@php
    use App\Domain\Site\ContactChannelType;
    use App\Domain\Site\SiteIcon;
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
            @if ($events === [])
                <div class="card center" data-test="etkinlik-yok">
                    <h2>Yaklaşan etkinlikler</h2>
                    <p>{{ $emptyMessage }}</p>
                </div>
            @else
                <h2 class="etkinlik-bolum-baslik">Yaklaşan etkinlikler</h2>
                <div data-test="etkinlik-listesi">
                    @foreach ($events as $event)
                        @include('site.etkinlik.partials.kart', ['event' => $event])
                    @endforeach
                </div>
            @endif
            <div class="card center mt-sm" data-test="etkinlik-bilgi-karti">
                <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])</div>
                <p>{{ $infoText }}</p>
                @if ($channels !== [])
                    <div class="listen listen-center">
                        @foreach ($channels as $channel)
                            <a class="btn{{ $channel->type === ContactChannelType::Instagram ? ' btn-gold' : '' }}"
                                href="{{ $channel->href() }}"
                                @if ($channel->isExternal()) target="_blank" rel="noopener" @endif>@include('site.partials.icon', ['icon' => $channel->type->icon()]){{ $channel->type->getLabel() }}</a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection
