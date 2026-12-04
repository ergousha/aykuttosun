{{--
    Açık etkinlik kartı (#65): tarih kutusu + başlık + "gün · saat · yer" + varsa izleme bağlantısı.
    Yalnızca EventPublicView (TG-APP-14).
    Değişken: $event (EventPublicView).
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventStatus;

    $showStatus = $event->status !== EventStatus::Planned;
    $watchUrl = $event->cancelled ? null : $event->publicUrl;
@endphp
<article class="card event-row etkinlik-karti" data-test="etkinlik-karti" data-durum="{{ $event->status->value }}">
    <div class="event-date">
        <b>{{ $event->time->day() }}</b><small>{{ $event->time->monthYear() }}</small>
    </div>
    <div class="etkinlik-govde">
        <h3><a class="etkinlik-baglanti" href="{{ $event->path }}" data-test="etkinlik-baglanti">{{ $event->title }}</a>
        </h3>
        <small>{{ $event->time->summary($event->place) }}</small>
        @if ($showStatus || $watchUrl !== null)
            <div class="etkinlik-eylemler">
                @if ($showStatus)
                    <span class="tag etkinlik-durum" data-test="etkinlik-durumu">{{ $event->status->getLabel() }}</span>
                @endif
                @if ($watchUrl !== null)
                    <a class="btn sm" href="{{ $watchUrl }}" target="_blank" rel="noopener"
                        data-test="etkinlik-izle">{{ $event->medium === EventMedium::YouTube ? 'YouTube’da izle' : 'Yayını izle' }}</a>
                @endif
            </div>
        @endif
    </div>
</article>
