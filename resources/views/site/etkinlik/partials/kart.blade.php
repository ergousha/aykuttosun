{{--
    Etkinlik kartı (eski a.card.event-row: tarih kutusu + başlık + "gün · saat · yer"). Başlık bağlantısı tüm kartı
    kaplar ve etkinlik sayfasına gider; başvuruya açık etkinlikte "Katılım Talebi Oluştur" doğrudan forma, kapalıysa
    nedeni (ör. "Kontenjan dolmuştur."), herkese açık yayında izleme bağlantısı. Yalnızca EventPublicView (TG-APP-14).
    Değişken: $event (EventPublicView).
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventStatus;
    use App\Domain\Events\RegistrationClosure;

    $showStatus = $event->status !== EventStatus::Planned;
    $closedMessage =
        $event->closure !== null &&
        !in_array(
            $event->closure,
            [RegistrationClosure::NotRequired, RegistrationClosure::Cancelled, RegistrationClosure::Completed],
            true,
        )
            ? $event->closure->message()
            : null;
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
        @if ($showStatus || $event->registrationOpen || $closedMessage !== null || $watchUrl !== null)
            <div class="etkinlik-eylemler">
                @if ($showStatus)
                    <span class="tag etkinlik-durum" data-test="etkinlik-durumu">{{ $event->status->getLabel() }}</span>
                @endif
                @if ($event->registrationOpen)
                    <a class="btn btn-gold sm" href="{{ $event->path }}/katilim"
                        data-test="katilim-talebi-olustur">Katılım Talebi Oluştur</a>
                @elseif ($closedMessage !== null)
                    <span class="etkinlik-kapali" data-test="basvuru-kapali">{{ $closedMessage }}</span>
                @endif
                @if ($watchUrl !== null)
                    <a class="btn sm" href="{{ $watchUrl }}" target="_blank" rel="noopener"
                        data-test="etkinlik-izle">{{ $event->medium === EventMedium::YouTube ? 'YouTube’da izle' : 'Yayını izle' }}</a>
                @endif
            </div>
        @endif
    </div>
</article>
