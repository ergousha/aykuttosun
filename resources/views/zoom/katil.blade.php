{{--
    GET /etkinlikler/tevhidhane/{slug}/katil — Site içi gömülü Zoom odası (#66, Epic #41).
    web + auth:member + verified + MemberNoCacheHeaders (no-store, noindex) + AllowZoomEmbed.
    Giriş hakkı GET isteğinde ASLA tüketilmez; yalnızca "Toplantıya Katıl" ile POST .../katil/oturum atılır.
    Değişkenler: $meta, $event (EventPublicView), $member (Member), $room (ZoomRoomState), $sessionEndpoint.
--}}
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Zoom\ZoomRoomState;

    $opensAtDisplay = $room->opensAt->setTimezone($event->time->startsAt->getTimezone())->format('d.m.Y H:i');
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@push('head')
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/zoom-room.css'])
@endpush

@section('main')
    @include('site.partials.page-head', [
        'title' => $event->title,
        'subtitle' => $event->time->longDate() . ' · ' . $event->time->timeRange() . ' (Türkiye saati)',
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Etkinlikler', '/etkinlikler'],
            ['Tevhidhâne', '/etkinlikler/tevhidhane'],
            [$event->title, $event->path],
            ['Katılım Odası', null],
        ],
    ])

    <section class="section">
        <div class="wrap narrow zoom-oda-duzen" data-zoom-room data-status="{{ $room->status }}"
            data-session-url="{{ $sessionEndpoint }}" data-in-app-hint="{{ $room->inAppBrowser ? '1' : '0' }}"
            data-test="zoom-oda-sayfasi">
            @if ($room->status === ZoomRoomState::CANCELLED)
                <div class="card zoom-durum-karti zoom-durum-uyari" role="status" data-test="zoom-durum-iptal">
                    <h2>Bu etkinlik iptal edilmiştir.</h2>
                    @if ($event->cancellationNote !== null)
                        <p>{{ $event->cancellationNote }}</p>
                    @else
                        <p>Bu etkinlik için katılım odası kapalıdır.</p>
                    @endif
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne Etkinlikleri</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::ENDED)
                <div class="card zoom-durum-karti" role="status" data-test="zoom-durum-bitmis">
                    <h2>Bu etkinlik sona ermiştir.</h2>
                    <p class="muted">Etkinlik süresi tamamlandığı için toplantı odası kapanmıştır.</p>
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne Etkinlikleri</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::NOT_APPROVED)
                <div class="card zoom-durum-karti zoom-durum-uyari" role="status" data-test="zoom-durum-onaysiz">
                    <h2>Onaylı başvuru gerekiyor</h2>
                    <p>Bu toplantı odasına yalnızca başvurusu onaylanan Tevhidhâne üyeleri katılabilir.</p>
                    <div class="listen mt-sm">
                        <a class="btn btn-gold sm" href="{{ $event->path }}">Etkinlik Sayfasına Dön</a>
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::NOT_ZOOM)
                <div class="card zoom-durum-karti" role="status" data-test="zoom-durum-uygunsuz">
                    <h2>Bu etkinlik çevrimiçi Zoom odası kullanmıyor.</h2>
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ $event->path }}">Etkinlik Sayfasına Dön</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::EARLY)
                <div class="card center zoom-durum-karti" role="status" data-test="zoom-durum-erken">
                    <div class="card-ico centered">@include('site.partials.icon', ['icon' => SiteIcon::Calendar])</div>
                    <h2>Toplantı odası henüz açılmadı</h2>
                    <p>Katıl butonu etkinlik başlangıcından <b>{{ $room->joinWindowMinutes }} dakika önce</b>
                        ({{ $opensAtDisplay }}) açılacaktır.</p>
                    <p class="zoom-geri-sayim" data-zoom-countdown="{{ $room->opensAt->toIso8601String() }}"
                        data-seconds="{{ $room->secondsUntilOpen }}" data-test="zoom-geri-sayim" aria-live="polite">
                        Açılışa kalan süre hesaplanıyor…
                    </p>
                    <div class="listen listen-center mt-sm">
                        <a class="btn sm" href="{{ $event->path }}">Etkinlik Detayına Dön</a>
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::LOCKED)
                <div class="card zoom-durum-karti zoom-durum-uyari" role="status" data-test="zoom-durum-kilitli">
                    <h2>Giriş hakkınız kullanılmıştır</h2>
                    <p>Bu etkinlik için tek kullanımlık oda giriş hakkınız daha önce kullanılmıştır. Bağlantınız
                        koptuysa veya yeniden giriş yapmanız gerekiyorsa yönetim ekibiyle iletişime geçerek giriş
                        hakkınızın sıfırlanmasını talep edebilirsiniz.</p>
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne Etkinlikleri</a>
                        <a class="btn sm" href="{{ route('site.uyelik.hesabim') }}">Hesabım</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::REVOKED)
                <div class="card zoom-durum-karti zoom-durum-uyari" role="status" data-test="zoom-durum-iptal-hak">
                    <h2>Oda erişiminiz iptal edilmiştir</h2>
                    <p>Bu etkinlik için toplantı odası erişiminiz yönetici tarafından iptal edilmiştir.</p>
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ route('site.etkinlikler.tevhidhane') }}">Tevhidhâne Etkinlikleri</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::UNAVAILABLE)
                <div class="card zoom-durum-karti" role="status" data-test="zoom-durum-hazir-degil">
                    <h2>Toplantı odası henüz hazır değil</h2>
                    <p class="muted">Toplantı bağlantısı kısa süre içinde hazır olacaktır. Lütfen birkaç dakika sonra
                        sayfayı yenileyerek tekrar deneyin.</p>
                    <div class="listen mt-sm">
                        <a class="btn sm" href="{{ $event->path }}/katil">Sayfayı Yenile</a>
                        <a class="btn sm" href="{{ $event->path }}">Etkinlik Sayfası</a>
                    </div>
                </div>
            @elseif ($room->status === ZoomRoomState::MANUAL_READY && $room->manualLink !== null)
                <div class="card zoom-durum-karti" data-test="zoom-manuel-yedek">
                    <h2>Toplantıya Katıl</h2>
                    <p>Bu etkinlik yedek bağlantı kipiyle açılmıştır. Aşağıdaki düğmeyle toplantıya doğrudan
                        geçebilirsiniz.</p>
                    @if ($room->noteText !== null)
                        <p class="muted mt-sm">{{ $room->noteText }}</p>
                    @endif
                    <div class="listen mt-sm">
                        <a class="btn btn-gold" href="{{ $room->manualLink }}" target="_blank" rel="noopener noreferrer"
                            data-test="zoom-manuel-ac">
                            @include('site.partials.icon', ['icon' => SiteIcon::External])Toplantıyı Aç
                        </a>
                        <a class="btn sm" href="{{ $event->path }}">Etkinlik Sayfası</a>
                    </div>
                    @if ($room->manualMeetingLabel !== null || $room->manualSecretLabel !== null)
                        <dl class="zoom-bilgi-ozet mt-sm">
                            @if ($room->manualMeetingLabel !== null)
                                <div>
                                    <dt>Toplantı kimliği</dt>
                                    <dd>{{ $room->manualMeetingLabel }}</dd>
                                </div>
                            @endif
                            @if ($room->manualSecretLabel !== null)
                                <div>
                                    <dt>Toplantı şifresi</dt>
                                    <dd>{{ $room->manualSecretLabel }}</dd>
                                </div>
                            @endif
                        </dl>
                    @endif
                </div>
            @else
                {{-- E-posta / uygulama içi tarayıcı (WebView) uyarısı — giriş hakkını yakmadan önce gösterilir --}}
                <div @class([
                    'card',
                    'zoom-webview-uyari',
                    'zoom-gizli' => !$room->inAppBrowser,
                ]) role="alert" data-zoom-webview-warning data-test="zoom-webview-uyari">
                    <h2>Safari veya Chrome ile Açın</h2>
                    <p>Bu sayfayı bir e-posta veya sosyal medya uygulamasının yerleşik tarayıcısında açtınız. Ses ve
                        kamera izinlerinin sorunsuz çalışması için lütfen bu bağlantıyı kopyalayıp <b>Safari</b> veya
                        <b>Chrome</b> tarayıcısında açın.
                    </p>
                    <p class="muted">Giriş hakkınız henüz kullanılmamıştır.</p>
                    <div class="listen mt-sm">
                        <button class="btn btn-gold" type="button" data-zoom-copy-url data-test="zoom-baglanti-kopyala">
                            @include('site.partials.icon', ['icon' => SiteIcon::Copy])Bağlantıyı Kopyala
                        </button>
                        <span class="muted zoom-kopya-durum" role="status" aria-live="polite" data-zoom-copy-status></span>
                    </div>
                </div>

                {{-- Gömülü oda karşılama ekranı --}}
                <div @class([
                    'card',
                    'zoom-karsilama',
                    'zoom-gizli' => $room->inAppBrowser,
                ]) data-zoom-welcome data-test="zoom-oda-karsilama">
                    <h2>Site İçi Toplantı Odasına Hazırsınız</h2>
                    <p>Ayrı bir Zoom uygulaması kurmadan doğrudan bu sayfa içinden toplantıya katılabilirsiniz.</p>

                    <dl class="zoom-bilgi-ozet">
                        <div>
                            <dt>Odada görünecek adınız</dt>
                            <dd data-test="zoom-uye-adi">{{ $member->full_name }}</dd>
                        </div>
                        <div>
                            <dt>Giriş kuralı</dt>
                            <dd>Tek cihaz kuralı (aynı anda yalnızca bir cihazdan katılım sağlanabilir)</dd>
                        </div>
                    </dl>

                    @if ($room->noteText !== null)
                        <p class="muted mt-sm">{{ $room->noteText }}</p>
                    @endif

                    <div class="zoom-izin-rehberi">
                        <h3>Mikrofon ve Kamera İzni Rehberi</h3>
                        <ul>
                            <li>"Toplantıya Katıl" butonuna bastığınızda tarayıcınız mikrofon ve kamera izni
                                isteyebilir; lütfen <b>İzin Ver</b> seçeneğini onaylayın.</li>
                            <li>Ses duymakta zorlanırsanız toplantı çubuğundaki <b>Sese Katıl</b> düğmesine dokunun.
                            </li>
                            <li>Toplantıya katıldıktan sonra bağlantınız kopar ve giriş hakkınız kilitlenirse
                                yönetim ekibi panelden giriş hakkınızı sıfırlayabilir.</li>
                        </ul>
                    </div>

                    <div class="zoom-mesaj zoom-mesaj-hata zoom-gizli" role="alert" data-zoom-error
                        data-test="zoom-oda-hata"></div>
                    <div class="zoom-mesaj zoom-mesaj-bilgi zoom-gizli" role="status" aria-live="polite"
                        data-zoom-status data-test="zoom-oda-durum"></div>

                    <div class="listen mt-sm">
                        <button class="btn btn-gold" type="button" data-zoom-join-btn data-test="zoom-oturum-baslat">
                            @include('site.partials.icon', ['icon' => SiteIcon::Play])Toplantıya Katıl
                        </button>
                        <a class="btn sm" href="{{ $event->path }}">Etkinlik Sayfası</a>
                    </div>
                </div>

                {{-- SharedArrayBuffer yedek uyarısı (gerekirse JS gösterir) --}}
                <div class="card zoom-sab-uyari zoom-gizli" role="status" data-zoom-sab-warning
                    data-test="zoom-sab-uyari">
                    <p>Tarayıcınız gelişmiş çoklu video görünümünü (SharedArrayBuffer) desteklemiyor; toplantı standart
                        ses ve görüntü kipinde açılmaktadır.</p>
                </div>

                {{-- @zoom/meetingsdk gömülü oda alanı --}}
                <div class="zoom-oda-kap zoom-gizli" data-zoom-stage data-test="zoom-oda-kap">
                    <div id="zoom-meeting-root" class="zoom-meeting-root" data-test="zoom-meeting-root"></div>
                </div>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    @vite(['resources/js/zoom-room.js'])
@endpush
