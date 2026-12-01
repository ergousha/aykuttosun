{{--
    /etkinlik/{slug} ve /onizleme/etkinlik/{id}: etkinliğin tarihi, saati, yeri/mecrası, serisi, durumu ve açıklaması;
    başvuruya açıksa "Katılım Talebi Oluştur" (form ayrı adreste, "web" grubunda; bu sayfa önbellekte kalır ve CSRF
    belirteci taşımaz), kapalıysa nedeni, herkese açık yayında izleme bağlantısı. Zoom bağlantısı ve şifresi burada
    hiçbir zaman yoktur (TG-APP-14): görünüm yalnızca EventPublicView alır.
    Değişkenler: $meta, $event (EventPublicView), $descriptionHtml (BlockRenderer çıktısı; güvenli), $preview.
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventStatus;
    use App\Domain\Events\RegistrationClosure;
    use App\Domain\Site\SiteIcon;

    $closedMessage =
        $event->closure !== null &&
        !in_array($event->closure, [RegistrationClosure::NotRequired, RegistrationClosure::Cancelled], true)
            ? $event->closure->message()
            : null;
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
                                <dd><a href="{{ $event->talkSeries['path'] }}">{{ $event->talkSeries['title'] }}</a></dd>
                            </div>
                        @endif
                        @if ($event->status !== EventStatus::Planned)
                            <div>
                                <dt>Durum</dt>
                                <dd><span class="tag etkinlik-durum"
                                        data-test="etkinlik-durumu">{{ $event->status->getLabel() }}</span></dd>
                            </div>
                        @endif
                        @if ($event->registrationOpen && $event->registrationClosesAt !== null)
                            <div>
                                <dt>Son başvuru</dt>
                                <dd>{{ $event->registrationClosesAt->setTimezone($event->time->startsAt->getTimezone())->format('d.m.Y H:i') }}
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>
                <div class="listen" data-test="etkinlik-eylemler">
                    @if ($event->registrationOpen)
                        <a class="btn btn-gold" href="{{ $event->path }}/katilim"
                            data-test="katilim-talebi-olustur">@include('site.partials.icon', ['icon' => SiteIcon::Pen])Katılım Talebi Oluştur</a>
                    @elseif ($closedMessage !== null)
                        <p class="etkinlik-kapali" data-test="basvuru-kapali">{{ $closedMessage }}</p>
                    @endif
                    @if ($watchUrl !== null)
                        <a class="btn" href="{{ $watchUrl }}" target="_blank" rel="noopener"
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
                @if ($event->registrationOpen && $event->medium === EventMedium::Zoom)
                    <p class="muted etkinlik-not">Zoom bağlantısı sitede yayımlanmaz; talebiniz onaylanınca etkinlik
                        öncesinde WhatsApp üzerinden size iletilir.</p>
                @endif
            </div>
            @if ($event->cover !== null)
                <figure class="etkinlik-kapak">
                    <x-media.picture :media="$event->cover" sizes="(min-width: 860px) 760px, 100vw" :alt="$event->title" />
                </figure>
            @endif
            @if ($descriptionHtml !== '')
                <div class="prose mt" data-test="etkinlik-aciklama">{!! $descriptionHtml !!}</div>
            @endif
            <p class="mt"><a class="btn sm" href="/etkinlikler">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])Tüm etkinlikler</a></p>
        </div>
    </section>
@endsection
