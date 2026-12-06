{{--
    /etkinlik/{slug} ve /onizleme/etkinlik/{id}: Açık etkinlik ayrıntı sayfası (#65, "site" grubu — tam sayfa önbellekli).
    Görünüm yalnızca EventPublicView alır (TG-APP-14).
    Değişkenler: $meta, $event (EventPublicView), $descriptionHtml (BlockRenderer çıktısı; güvenli), $preview.
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventStatus;
    use App\Domain\Site\SiteIcon;
    use App\Support\Events\EventPages;

    $youtubeJoinUrl =
        !$event->cancelled && $event->medium === EventMedium::YouTube ? EventPages::YOUTUBE_STREAMS_URL : null;
    $watchUrl = $event->cancelled ? null : $event->publicUrl;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $event->title,
        'subtitle' => $event->summary,
        'crumbs' => [['Ana Sayfa', '/'], ['Etkinlikler', '/etkinlikler'], [$event->title, null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            @if ($event->cancelled)
                <div class="card etkinlik-iptal" role="status" data-test="etkinlik-iptal">
                    <h2>Bu etkinlik iptal edilmiştir.</h2>
                    @if ($event->cancellationNote !== null)
                        <p>{{ $event->cancellationNote }}</p>
                    @endif
                </div>
            @endif
            <div class="card etkinlik-bilgi" data-test="etkinlik-bilgileri">
                <div class="event-row etkinlik-ust">
                    <div class="event-date">
                        <b>{{ $event->time->day() }}</b><small>{{ $event->time->monthYear() }}</small>
                    </div>
                    <dl class="etkinlik-ozellikler">
                        <div>
                            <dt>Tarih</dt>
                            <dd><time
                                    datetime="{{ $event->startsAt->toIso8601String() }}">{{ $event->time->longDate() }}</time>
                            </dd>
                        </div>
                        <div>
                            <dt>Saat</dt>
                            <dd>{{ $event->time->timeRange() }} <span class="muted">(Türkiye saati)</span></dd>
                        </div>
                        <div>
                            <dt>{{ $event->medium === EventMedium::InPerson ? 'Yer' : 'Mecra' }}</dt>
                            <dd data-test="etkinlik-yeri">{{ $event->place }}</dd>
                        </div>
                        @if ($event->talkSeries !== null)
                            <div>
                                <dt>Seri</dt>
                                <dd><a href="{{ $event->talkSeries['path'] }}">{{ $event->talkSeries['title'] }}</a>
                                </dd>
                            </div>
                        @endif
                        @if ($event->status !== EventStatus::Planned)
                            <div>
                                <dt>Durum</dt>
                                <dd><span class="tag etkinlik-durum"
                                        data-test="etkinlik-durumu">{{ $event->status->getLabel() }}</span></dd>
                            </div>
                        @endif
                    </dl>
                </div>
                <div class="listen" data-test="etkinlik-eylemler">
                    @if ($youtubeJoinUrl !== null)
                        <a class="btn btn-gold" href="{{ $youtubeJoinUrl }}" target="_blank" rel="noopener"
                            data-test="etkinlik-katil">@include('site.partials.icon', ['icon' => SiteIcon::Play])Katıl</a>
                    @endif
                    @if ($watchUrl !== null)
                        <a class="btn{{ $youtubeJoinUrl === null ? ' btn-gold' : '' }}" href="{{ $watchUrl }}"
                            target="_blank" rel="noopener"
                            data-test="etkinlik-izle">@include('site.partials.icon', [
                                'icon' =>
                                    $event->medium === EventMedium::YouTube
                                        ? SiteIcon::YouTube
                                        : SiteIcon::External,
                            ]){{ $event->medium === EventMedium::YouTube ? 'YouTube’da izle' : 'Yayını izle' }}</a>
                    @endif
                    <button class="btn" type="button" data-share data-share-title="{{ $event->title }}"
                        data-test="etkinlik-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])Paylaş</button>
                </div>
            </div>
            @if ($event->cover !== null)
                <figure class="etkinlik-kapak">
                    <x-media.picture :media="$event->cover" sizes="(min-width: 860px) 760px, 100vw" :alt="$event->title" />
                </figure>
            @endif
            @if ($descriptionHtml !== '')
                <div class="prose mt" data-test="etkinlik-aciklama">{!! $descriptionHtml !!}</div>
            @endif
            <p class="mt"><a class="btn sm" href="/etkinlikler">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])Açık
                    Etkinlikler</a></p>
        </div>
    </section>
@endsection
