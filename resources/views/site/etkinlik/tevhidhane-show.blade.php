{{--
    /etkinlikler/tevhidhane/{slug}: Tevhidhâne etkinlik detay ve üye başvuru sayfası (#65).
    "web" + AuthenticateMember + EnsureMemberEmailIsVerified korumalı (no-store, noindex).
    Görünüm yalnızca EventPublicView alır; gizli Zoom alanlarına hiç dokunmaz (TG-APP-14).
    Değişkenler: $meta, $event (EventPublicView), $member (Member), $registration (?EventRegistration), $descriptionHtml.
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\EventSchedule;
    use App\Domain\Events\RegistrationClosure;
    use App\Domain\Events\RegistrationStatus;
    use App\Domain\Site\SiteIcon;
    use App\Domain\Zoom\ZoomJoinWindow;
    use App\Http\Controllers\Site\TevhidhaneRegistrationController;
    use App\Http\Requests\TevhidhaneApplyRequest;
    use Illuminate\Support\Carbon;

    $basari = session(TevhidhaneRegistrationController::SUCCESS_FLASH);
    $bilgi = session(TevhidhaneRegistrationController::NOTICE_FLASH);
    $joinWindowMinutes ??= ZoomJoinWindow::DEFAULT_MINUTES;
    $eventSchedule = new EventSchedule($event->startsAt, $event->endsAt);
    $joinState =
        $registration !== null &&
        $registration->status === RegistrationStatus::Approved &&
        $event->medium === EventMedium::Zoom
            ? ZoomJoinWindow::state($eventSchedule, $event->cancelled, $joinWindowMinutes, Carbon::now())
            : null;
    $joinOpensAt = ZoomJoinWindow::opensAt($eventSchedule, $joinWindowMinutes);
    $closedMessage =
        $event->closure !== null &&
        !in_array($event->closure, [RegistrationClosure::NotRequired, RegistrationClosure::Cancelled], true)
            ? $event->closure->message()
            : null;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $event->title,
        'subtitle' => $event->summary,
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Etkinlikler', '/etkinlikler'],
            ['Tevhidhâne', '/etkinlikler/tevhidhane'],
            [$event->title, null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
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

            @if ($event->cancelled)
                <div class="card etkinlik-iptal" role="status" data-test="etkinlik-iptal">
                    <h2>Bu etkinlik iptal edilmiştir.</h2>
                    @if ($event->cancellationNote !== null)
                        <p>{{ $event->cancellationNote }}</p>
                    @endif
                </div>
            @endif

            <div class="card etkinlik-bilgi" data-test="tevhidhane-etkinlik-bilgileri">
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
                        @if ($event->registrationOpen && $event->registrationClosesAt !== null)
                            <div>
                                <dt>Son başvuru</dt>
                                <dd>{{ $event->registrationClosesAt->setTimezone($event->time->startsAt->getTimezone())->format('d.m.Y H:i') }}
                                </dd>
                            </div>
                        @endif
                    </dl>
                </div>

                @if ($registration !== null)
                    <div class="tevhidhane-durum-kutusu" role="status" data-test="tevhidhane-basvuru-durumu">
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
                        ])>{{ $registration->status->memberBadgeLabel() }}</span>
                        @if ($registration->status === RegistrationStatus::Approved)
                            @if ($joinState === ZoomJoinWindow::STATE_OPEN)
                                <p class="muted">Toplantı odası açılmıştır. Aşağıdaki butonla doğrudan site içinden
                                    katılabilirsiniz.</p>
                                <div class="listen mt-sm">
                                    <a class="btn btn-gold" href="{{ $event->path }}/katil"
                                        data-test="tevhidhane-katil">@include('site.partials.icon', ['icon' => SiteIcon::Play])Katıl</a>
                                </div>
                            @elseif ($joinState === ZoomJoinWindow::STATE_EARLY)
                                <p class="muted" data-test="tevhidhane-katil-bekleme"
                                    data-opens-at="{{ $joinOpensAt->toIso8601String() }}">Başvurunuz onaylandı. Katıl
                                    butonu etkinlikten {{ $joinWindowMinutes }} dakika önce açılacaktır
                                    ({{ $joinOpensAt->setTimezone($event->time->startsAt->getTimezone())->format('d.m.Y H:i') }}).
                                </p>
                            @else
                                <p class="muted">Başvurunuz onaylandı. Katılım bilgilendirmesi ve hatırlatma e-postası
                                    kayıtlı e-posta adresinize iletilir.</p>
                            @endif
                        @elseif ($registration->status === RegistrationStatus::Pending)
                            <p class="muted">Başvurunuz alındı ve inceleniyor. Onaylandığında e-posta ile
                                bilgilendirileceksiniz.</p>
                        @elseif ($registration->status === RegistrationStatus::Rejected)
                            <p class="muted">Bu etkinlik için başvurunuz onaylanmadı.</p>
                        @else
                            <p class="muted">Bu etkinlik için başvurunuz iptal edilmiştir.</p>
                        @endif
                    </div>
                @elseif (!$event->registrationOpen)
                    @if ($closedMessage !== null)
                        <p class="etkinlik-kapali mt-sm" data-test="basvuru-kapali">{{ $closedMessage }}</p>
                    @endif
                @endif
            </div>

            @if ($registration === null && $event->registrationOpen)
                <form class="card etkinlik-form mt-sm" method="post" action="{{ $event->path }}/basvur"
                    data-test="tevhidhane-basvuru-formu">
                    @csrf
                    <input type="hidden" name="kaynak" value="detay">
                    <h2>Etkinliğe Başvur</h2>

                    @if ($errors->any())
                        <div class="etkinlik-hatalar" role="alert" tabindex="-1" data-test="tevhidhane-hatalar">
                            <p><b>Lütfen aşağıdaki alanları kontrol edin:</b></p>
                            <ul>
                                @foreach ($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <dl class="tevhidhane-profil-ozet" data-test="tevhidhane-profil-ozet">
                        <div>
                            <dt>Ad ve soyad</dt>
                            <dd>{{ $member->full_name }}</dd>
                        </div>
                        <div>
                            <dt>E-posta</dt>
                            <dd>{{ $member->email }}</dd>
                        </div>
                        @if ($member->city !== null && $member->city !== '')
                            <div>
                                <dt>Şehir</dt>
                                <dd>{{ $member->city }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($event->noteRequired || $event->offersContinuation)
                        <div class="alan">
                            <label for="tevhidhane-sehir">Şehir / ülke <span class="muted">(isteğe bağlı)</span></label>
                            <input id="tevhidhane-sehir" name="sehir" type="text"
                                maxlength="{{ TevhidhaneApplyRequest::CITY_MAX }}"
                                value="{{ old('sehir', $member->city) }}"
                                @error('sehir') aria-invalid="true" aria-describedby="tevhidhane-sehir-hata" @enderror
                                data-test="tevhidhane-sehir">
                            @error('sehir')
                                <p class="alan-hata" id="tevhidhane-sehir-hata">{{ $message }}</p>
                            @enderror
                        </div>

                        <div class="alan">
                            <label for="tevhidhane-not">Katılım notu
                                @if ($event->noteRequired)
                                    *
                                @else
                                    <span class="muted">(isteğe bağlı)</span>
                                @endif
                            </label>
                            <textarea id="tevhidhane-not" name="not" rows="3" maxlength="{{ TevhidhaneApplyRequest::NOTE_MAX }}"
                                @if ($event->noteRequired) required @endif
                                @error('not') aria-invalid="true" aria-describedby="tevhidhane-not-hata" @enderror data-test="tevhidhane-not">{{ old('not') }}</textarea>
                            @error('not')
                                <p class="alan-hata" id="tevhidhane-not-hata">{{ $message }}</p>
                            @enderror
                        </div>

                        @if ($event->offersContinuation)
                            <div class="alan alan-kutu">
                                <input id="tevhidhane-devam" name="devam" type="checkbox" value="1"
                                    @checked(old('devam')) data-test="tevhidhane-devam">
                                <label for="tevhidhane-devam">Bu ders serisinin sonraki haftalardaki oturumlarına da
                                    katılmak istiyorum.</label>
                            </div>
                        @endif
                    @endif

                    <div class="listen">
                        <button class="btn btn-gold" type="submit"
                            data-test="tevhidhane-basvur-gonder">@include('site.partials.icon', ['icon' => SiteIcon::Arrow])Başvur</button>
                    </div>
                </form>
            @endif

            @if ($event->cover !== null)
                <figure class="etkinlik-kapak">
                    <x-media.picture :media="$event->cover" sizes="(min-width: 860px) 760px, 100vw" :alt="$event->title" />
                </figure>
            @endif

            @if ($descriptionHtml !== '')
                <div class="prose mt" data-test="etkinlik-aciklama">{!! $descriptionHtml !!}</div>
            @endif

            <p class="mt"><a class="btn sm"
                    href="{{ route('site.etkinlikler.tevhidhane') }}">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])Tevhidhâne
                    Etkinlikleri</a></p>
        </div>
    </section>
@endsection
