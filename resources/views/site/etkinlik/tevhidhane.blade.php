{{--
    /etkinlikler/tevhidhane — Sekme 2: Tevhidhâne (#65, "web" grubu — no-store, noindex).
    Giriş kapısı:
      - guest: etkinlik listesi gizli; tanıtım kartı + Giriş Yap / Kayıt Ol.
      - unverified: etkinlik listesi gizli; doğrulama hatırlatması + yeniden gönderme.
      - verified: yaklaşan Tevhidhâne etkinlikleri ve üyenin canlı başvuru durumu.
    Değişkenler: $meta, $gate ('guest'|'unverified'|'verified'), $member (?Member),
                 $events (list<EventPublicView>), $registrations (array<int, EventRegistration>), $emptyMessage.
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventSchedule;
    use App\Domain\Events\RegistrationClosure;
    use App\Domain\Events\RegistrationStatus;
    use App\Domain\Site\SiteIcon;
    use App\Domain\Zoom\ZoomJoinWindow;
    use App\Http\Controllers\Site\TevhidhaneRegistrationController;
    use App\Support\Events\EventPages;
    use Illuminate\Support\Carbon;

    $basari = session(TevhidhaneRegistrationController::SUCCESS_FLASH) ?? session('uyelik.basari');
    $bilgi = session(TevhidhaneRegistrationController::NOTICE_FLASH) ?? session('uyelik.bilgi');
    $now = Carbon::now();
    $joinWindowMinutes ??= ZoomJoinWindow::DEFAULT_MINUTES;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => EventPages::LIST_TITLE,
        'subtitle' => EventPages::TEVHIDHANE_SUBTITLE,
        'crumbs' => [
            ['Ana Sayfa', '/'],
            [EventPages::LIST_TITLE, '/etkinlikler'],
            [EventPages::TEVHIDHANE_TITLE, null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
            @include('site.etkinlik.partials.tabs', ['active' => 'tevhidhane'])

            @if (is_string($basari) && $basari !== '')
                <div class="card uyelik-bilgi uyelik-basari mb-sm" role="status" data-test="tevhidhane-basari">
                    <p>{{ $basari }}</p>
                </div>
            @endif

            @if (is_string($bilgi) && $bilgi !== '')
                <div class="card uyelik-bilgi mb-sm" role="status" data-test="tevhidhane-bilgi">
                    <p>{{ $bilgi }}</p>
                </div>
            @endif

            @if ($gate === 'guest')
                <div class="card center tevhidhane-kapi" data-test="tevhidhane-misafir-kapi">
                    <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])</div>
                    <h2>Tevhidhâne Sohbet Meclisleri</h2>
                    <p>Tevhidhâne kapsamında düzenlenen kayıtlı sohbet ve derslere ulaşmak, başvuru yapmak ve
                        başvurularınızı takip etmek için üye girişi yapmanız gerekir.</p>
                    <div class="listen listen-center">
                        <a class="btn btn-gold"
                            href="{{ route('site.uyelik.giris', ['hedef' => '/etkinlikler/tevhidhane']) }}"
                            data-test="tevhidhane-giris-yap">Giriş Yap</a>
                        <a class="btn" href="{{ route('site.uyelik.kayit') }}" data-test="tevhidhane-kayit-ol">Kayıt
                            Ol</a>
                    </div>
                </div>
            @elseif ($gate === 'unverified')
                <div class="card center tevhidhane-kapi" data-test="tevhidhane-dogrulanmamis-kapi">
                    <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::Mail])</div>
                    <h2>E-posta Adresinizi Doğrulayın</h2>
                    <p>Tevhidhâne etkinliklerini görüntülemek ve başvuru yapabilmek için
                        <b>{{ $member?->email }}</b> adresine gönderdiğimiz doğrulama bağlantısını onaylamanız gerekir.
                    </p>
                    <form method="post" action="{{ route('site.uyelik.dogrula.yeniden') }}" class="listen listen-center">
                        @csrf
                        <button class="btn btn-gold" type="submit" data-test="tevhidhane-dogrula-yeniden">
                            @include('site.partials.icon', ['icon' => SiteIcon::Mail])Doğrulama E-postasını Yeniden
                            Gönder
                        </button>
                        <a class="btn" href="{{ route('site.uyelik.hesabim') }}">Hesabım</a>
                    </form>
                </div>
            @else
                <div class="tevhidhane-uye-serit" data-test="tevhidhane-uye-serit">
                    <span class="muted">Hoş geldiniz, <b>{{ $member?->full_name }}</b></span>
                    <a class="btn sm" href="{{ route('site.uyelik.hesabim') }}" data-test="tevhidhane-hesabim">Hesabım</a>
                </div>

                @if ($events === [])
                    <div class="card center" data-test="tevhidhane-etkinlik-yok">
                        <h2>Yaklaşan Tevhidhâne etkinlikleri</h2>
                        <p>{{ $emptyMessage }}</p>
                    </div>
                @else
                    <h2 class="etkinlik-bolum-baslik">Yaklaşan Tevhidhâne etkinlikleri</h2>
                    <div data-test="tevhidhane-listesi">
                        @foreach ($events as $event)
                            @php
                                $registration = $registrations[$event->id] ?? null;
                                $needsExtraFields = $event->noteRequired || $event->offersContinuation;
                                $closedMessage =
                                    $event->closure !== null &&
                                    !in_array(
                                        $event->closure,
                                        [RegistrationClosure::NotRequired, RegistrationClosure::Completed],
                                        true,
                                    )
                                        ? $event->closure->message()
                                        : null;
                            @endphp
                            <article class="card event-row etkinlik-karti" data-test="tevhidhane-karti"
                                data-durum="{{ $event->status->value }}">
                                <div class="event-date">
                                    <b>{{ $event->time->day() }}</b><small>{{ $event->time->monthYear() }}</small>
                                </div>
                                <div class="etkinlik-govde">
                                    <h3><a class="etkinlik-baglanti" href="{{ $event->path }}"
                                            data-test="tevhidhane-baglanti">{{ $event->title }}</a></h3>
                                    <small>{{ $event->time->summary($event->place) }}</small>
                                    <div class="etkinlik-eylemler">
                                        @if ($event->cancelled)
                                            <span class="tevhidhane-rozet tevhidhane-rozet-iptal"
                                                data-test="tevhidhane-durum">İptal Edildi</span>
                                        @elseif ($registration !== null)
                                            @php
                                                $eventSchedule = new EventSchedule($event->startsAt, $event->endsAt);
                                                $joinState =
                                                    $registration->status === RegistrationStatus::Approved &&
                                                    $event->medium === EventMedium::Zoom
                                                        ? ZoomJoinWindow::state(
                                                            $eventSchedule,
                                                            $event->cancelled,
                                                            $joinWindowMinutes,
                                                            $now,
                                                        )
                                                        : null;
                                                $joinOpensAt = ZoomJoinWindow::opensAt(
                                                    $eventSchedule,
                                                    $joinWindowMinutes,
                                                );
                                            @endphp
                                            <span @class([
                                                'tevhidhane-rozet',
                                                'tevhidhane-rozet-onayli' =>
                                                    $registration->status === RegistrationStatus::Approved,
                                                'tevhidhane-rozet-bekliyor' =>
                                                    $registration->status === RegistrationStatus::Pending,
                                                'tevhidhane-rozet-red' =>
                                                    $registration->status === RegistrationStatus::Rejected,
                                                'tevhidhane-rozet-iptal' =>
                                                    $registration->status === RegistrationStatus::Cancelled,
                                            ])
                                                data-test="tevhidhane-basvuru-durumu">{{ $registration->status->memberBadgeLabel() }}</span>
                                            @if ($joinState === ZoomJoinWindow::STATE_OPEN)
                                                <a class="btn btn-gold sm" href="{{ $event->path }}/katil"
                                                    data-test="tevhidhane-katil">@include('site.partials.icon', [
                                                        'icon' => SiteIcon::Play,
                                                    ])Katıl</a>
                                            @elseif ($joinState === ZoomJoinWindow::STATE_EARLY)
                                                <span class="tevhidhane-katil-bilgi" data-test="tevhidhane-katil-bekleme"
                                                    data-opens-at="{{ $joinOpensAt->toIso8601String() }}">Katıl butonu
                                                    etkinlikten {{ $joinWindowMinutes }} dakika önce açılacaktır</span>
                                            @endif
                                        @elseif ($event->registrationOpen)
                                            @if ($needsExtraFields)
                                                <a class="btn btn-gold sm" href="{{ $event->path }}"
                                                    data-test="tevhidhane-basvur">Başvur</a>
                                            @else
                                                <form method="post" action="{{ $event->path }}/basvur"
                                                    class="tevhidhane-tek-tik">
                                                    @csrf
                                                    <input type="hidden" name="kaynak" value="liste">
                                                    <button class="btn btn-gold sm" type="submit"
                                                        data-test="tevhidhane-basvur">Başvur</button>
                                                </form>
                                            @endif
                                        @elseif ($closedMessage !== null)
                                            <span class="etkinlik-kapali"
                                                data-test="basvuru-kapali">{{ $closedMessage }}</span>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                @endif
            @endif
        </div>
    </section>
@endsection
