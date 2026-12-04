{{--
    Üye hesap yönetimi (#64): GET /hesabim.
    Profil, parola, isteğe bağlı TOTP MFA (yerel SVG QR kod + şifreli kurtarma kodları), başvurularım özeti ve
    KVKK hesap silme (anonimleştirme).
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\PhoneNumber;
    use App\Domain\Events\RegistrationStatus;
    use App\Domain\Site\SiteIcon;
    use App\Domain\Zoom\ZoomJoinWindow;
    use App\Http\Requests\MemberRegisterRequest;
    use Illuminate\Support\Carbon;

    $basari = session('uyelik.basari');
    $bilgi = session('uyelik.bilgi');
    $existingPhone = $member->phone();
    $selectedCountry = old('ulke', PhoneNumber::DEFAULT_REGION);
    $phoneValue = old('telefon', $existingPhone?->international() ?? '');
    $now = Carbon::now();
    $joinWindowMinutes ??= ZoomJoinWindow::DEFAULT_MINUTES;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Hesabım',
        'subtitle' => 'Profil bilgilerinizi, parolanızı ve iki adımlı doğrulama tercihlerinizi yönetin.',
        'crumbs' => [['Ana Sayfa', '/'], ['Hesabım', null]],
    ])
    <section class="section">
        <div class="wrap narrow uyelik-yigin">
            @if (is_string($basari) && $basari !== '')
                <div class="card uyelik-bilgi uyelik-basari" role="status" data-test="uyelik-basari">
                    <p>{{ $basari }}</p>
                </div>
            @endif

            @if (is_string($bilgi) && $bilgi !== '')
                <div class="card uyelik-bilgi" role="status" data-test="uyelik-bilgi">
                    <p>{{ $bilgi }}</p>
                </div>
            @endif

            {{-- Hesap özeti --}}
            <div class="card uyelik-ozet-karti" data-test="uyelik-hesap-ozet">
                <div class="uyelik-ozet-baslik">
                    <div>
                        <h2>{{ $member->full_name }}</h2>
                        <p class="muted">{{ $member->email }}</p>
                    </div>
                    <form method="post" action="{{ route('site.uyelik.cikis') }}">
                        @csrf
                        <button class="btn sm" type="submit" data-test="uyelik-cikis">Çıkış Yap</button>
                    </form>
                </div>
                <div class="uyelik-rozetler">
                    @if ($member->hasVerifiedEmail())
                        <span class="uyelik-rozet uyelik-rozet-etkin" data-test="uyelik-eposta-durum">E-posta
                            doğrulandı</span>
                    @else
                        <span class="uyelik-rozet uyelik-rozet-uyari" data-test="uyelik-eposta-durum">E-posta doğrulama
                            bekliyor</span>
                    @endif
                    @if ($member->hasMfaEnabled())
                        <span class="uyelik-rozet uyelik-rozet-etkin" data-test="uyelik-mfa-durum">İki adımlı doğrulama
                            etkin</span>
                    @else
                        <span class="uyelik-rozet" data-test="uyelik-mfa-durum">İki adımlı doğrulama kapalı</span>
                    @endif
                </div>

                @if (!$member->hasVerifiedEmail())
                    <div class="uyelik-dogrulama-uyari" role="status" data-test="uyelik-dogrulanmamis-uyari">
                        <p>Tevhidhâne etkinliklerine katılabilmek için e-posta adresinizi doğrulamanız gerekir.</p>
                        <form method="post" action="{{ route('site.uyelik.dogrula.yeniden') }}">
                            @csrf
                            <button class="btn sm btn-gold" type="submit" data-test="uyelik-dogrula-yeniden">
                                @include('site.partials.icon', ['icon' => SiteIcon::Mail])Doğrulama E-postasını Yeniden Gönder
                            </button>
                        </form>
                    </div>
                @endif
            </div>

            {{-- 1. Profil bilgileri --}}
            <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.hesabim.profil') }}"
                data-test="uyelik-profil-formu">
                @csrf
                <h2>Profil Bilgileri</h2>

                @if ($errors->profil->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-profil-hatalari">
                        <p><b>Profil güncellenemedi:</b></p>
                        <ul>
                            @foreach ($errors->profil->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="profil-ad">Ad ve soyad *</label>
                    <input id="profil-ad" name="ad_soyad" type="text" required autocomplete="name"
                        maxlength="{{ MemberRegisterRequest::NAME_MAX }}" value="{{ old('ad_soyad', $member->full_name) }}"
                        @error('ad_soyad', 'profil') aria-invalid="true" aria-describedby="profil-ad-hata" @enderror
                        data-test="uyelik-profil-ad">
                    @error('ad_soyad', 'profil')
                        <p class="alan-hata" id="profil-ad-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="alan">
                    <label for="profil-sehir">Şehir / ülke <span class="muted">(isteğe bağlı)</span></label>
                    <input id="profil-sehir" name="sehir" type="text" autocomplete="address-level2"
                        maxlength="{{ MemberRegisterRequest::CITY_MAX }}" value="{{ old('sehir', $member->city) }}"
                        @error('sehir', 'profil') aria-invalid="true" aria-describedby="profil-sehir-hata" @enderror
                        data-test="uyelik-profil-sehir">
                    @error('sehir', 'profil')
                        <p class="alan-hata" id="profil-sehir-hata">{{ $message }}</p>
                    @enderror
                </div>

                <fieldset class="alan alan-telefon">
                    <legend>Telefon <span class="muted">(isteğe bağlı)</span></legend>
                    <div class="telefon-satiri">
                        <label class="gizli" for="profil-ulke">Ülke kodu</label>
                        <select id="profil-ulke" name="ulke" autocomplete="tel-country-code"
                            data-test="uyelik-profil-ulke">
                            @foreach ($countries as $group => $options)
                                <optgroup label="{{ $group }}">
                                    @foreach ($options as $region => $label)
                                        <option value="{{ $region }}" @selected($selectedCountry === $region)>
                                            {{ $label }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                        </select>
                        <label class="gizli" for="profil-telefon">Telefon numarası</label>
                        <input id="profil-telefon" name="telefon" type="tel" inputmode="tel" autocomplete="tel-national"
                            maxlength="{{ PhoneNumber::MAX_INPUT_LENGTH }}" placeholder="5XX XXX XX XX"
                            value="{{ $phoneValue }}"
                            @error('telefon', 'profil') aria-invalid="true" aria-describedby="profil-telefon-hata" @enderror
                            data-test="uyelik-profil-telefon">
                    </div>
                    @error('telefon', 'profil')
                        <p class="alan-hata" id="profil-telefon-hata">{{ $message }}</p>
                    @enderror
                </fieldset>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-profil-kaydet">Değişiklikleri
                        Kaydet</button>
                </div>
            </form>

            {{-- 2. Parola güncelleme --}}
            <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.hesabim.parola') }}"
                data-test="uyelik-parola-formu">
                @csrf
                <h2>Parola Değiştir</h2>
                <p class="muted uyelik-aciklama">Parolanızı değiştirdiğinizde diğer cihazlardaki tüm açık oturumlarınız
                    güvenliğiniz için otomatik kapatılır.</p>

                @if ($errors->parola->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-parola-hatalari">
                        <p><b>Parola değiştirilemedi:</b></p>
                        <ul>
                            @foreach ($errors->parola->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="parola-mevcut">Mevcut parola *</label>
                    <input id="parola-mevcut" name="mevcut_parola" type="password" required
                        autocomplete="current-password" maxlength="255"
                        @error('mevcut_parola', 'parola') aria-invalid="true" aria-describedby="parola-mevcut-hata" @enderror
                        data-test="uyelik-parola-mevcut">
                    @error('mevcut_parola', 'parola')
                        <p class="alan-hata" id="parola-mevcut-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="alan-cift">
                    <div class="alan">
                        <label for="parola-yeni">Yeni parola *</label>
                        <input id="parola-yeni" name="parola" type="password" required autocomplete="new-password"
                            minlength="12" maxlength="255"
                            @error('parola', 'parola') aria-invalid="true" aria-describedby="parola-yeni-hata" @enderror
                            data-test="uyelik-parola-yeni">
                        @error('parola', 'parola')
                            <p class="alan-hata" id="parola-yeni-hata">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="alan">
                        <label for="parola-yeni-onay">Yeni parola (tekrar) *</label>
                        <input id="parola-yeni-onay" name="parola_confirmation" type="password" required
                            autocomplete="new-password" minlength="12" maxlength="255"
                            data-test="uyelik-parola-yeni-onay">
                    </div>
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-parola-kaydet">Parolayı
                        Güncelle</button>
                </div>
            </form>

            {{-- 3. İsteğe bağlı iki adımlı doğrulama (MFA / TOTP + kurtarma kodları) --}}
            <section class="card uyelik-form" id="guvenlik-mfa" data-test="uyelik-mfa-bolumu">
                <h2>İki Adımlı Doğrulama (İsteğe Bağlı)</h2>
                <p class="muted uyelik-aciklama">Bir doğrulayıcı uygulama (Google Authenticator, Apple Parolalar,
                    Bitwarden vb.) ile hesabınıza ek güvenlik katmanı ekleyebilirsiniz. İsteğe bağlıdır; açmadığınız
                    sürece standart girişle devam edersiniz.</p>

                @if ($errors->mfa->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-mfa-hatalari">
                        <p><b>İşlem tamamlanamadı:</b></p>
                        <ul>
                            @foreach ($errors->mfa->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if (is_array($freshRecoveryCodes) && $freshRecoveryCodes !== [])
                    <div class="uyelik-kurtarma-kutusu" role="region" aria-label="Kurtarma kodları"
                        data-test="uyelik-kurtarma-kodlari">
                        <h3>Tek Kullanımlık Kurtarma Kodlarınız</h3>
                        <p>Telefonunuza erişemediğinizde bu kodlardan birini kullanarak giriş yapabilirsiniz. Her kod
                            yalnızca bir kez kullanılabilir ve bu ekrandan ayrıldıktan sonra tekrar gösterilmez.</p>
                        <ul class="uyelik-kurtarma-listesi">
                            @foreach ($freshRecoveryCodes as $code)
                                <li data-test="uyelik-kurtarma-kodu"><code>{{ $code }}</code></li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($member->hasMfaEnabled())
                    <p>İki adımlı doğrulama hesabınızda <b>etkin</b>. Kullanılabilir tek kullanımlık kurtarma kodu
                        sayısı: <b data-test="uyelik-kurtarma-sayisi">{{ $remainingRecoveryCount }}</b>.</p>

                    <div class="uyelik-mfa-islemler">
                        <form class="uyelik-alt-form" method="post"
                            action="{{ route('site.uyelik.hesabim.mfa.kurtarma') }}"
                            data-test="uyelik-mfa-kurtarma-formu">
                            @csrf
                            <div class="alan">
                                <label for="mfa-kurtarma-parola">Kurtarma kodlarını yenilemek için mevcut parolanız
                                    *</label>
                                <input id="mfa-kurtarma-parola" name="mevcut_parola" type="password" required
                                    autocomplete="current-password" maxlength="255"
                                    data-test="uyelik-mfa-kurtarma-parola">
                            </div>
                            <button class="btn sm" type="submit" data-test="uyelik-mfa-kurtarma-yenile">Kurtarma
                                Kodlarını Yenile</button>
                        </form>

                        <form class="uyelik-alt-form" method="post"
                            action="{{ route('site.uyelik.hesabim.mfa.kapat') }}" data-test="uyelik-mfa-kapat-formu">
                            @csrf
                            <div class="alan">
                                <label for="mfa-kapat-parola">İki adımlı doğrulamayı kapatmak için mevcut parolanız
                                    *</label>
                                <input id="mfa-kapat-parola" name="mevcut_parola" type="password" required
                                    autocomplete="current-password" maxlength="255" data-test="uyelik-mfa-kapat-parola">
                            </div>
                            <button class="btn sm uyelik-btn-tehlike" type="submit"
                                data-test="uyelik-mfa-kapat-gonder">İki Adımlı Doğrulamayı Kapat</button>
                        </form>
                    </div>
                @elseif ($mfaSetup !== null)
                    <div class="uyelik-mfa-kurulum" data-test="uyelik-mfa-kurulum">
                        <p>Doğrulayıcı uygulamanızla aşağıdaki QR kodu okutun veya gizli anahtarı elle girin:</p>
                        <div class="uyelik-qr-sarici">
                            <div class="qr uyelik-qr" data-test="uyelik-mfa-qr">{!! $mfaSetup['qr_svg'] !!}</div>
                            <div class="uyelik-mfa-anahtar">
                                <span class="muted">Elle giriş anahtarı</span>
                                <code data-test="uyelik-mfa-gizli">{{ $mfaSetup['formatted_secret'] }}</code>
                            </div>
                        </div>

                        <form method="post" action="{{ route('site.uyelik.hesabim.mfa.etkinlestir') }}"
                            data-test="uyelik-mfa-etkinlestir-formu">
                            @csrf
                            <div class="alan">
                                <label for="mfa-kurulum-kod">Uygulamanın ürettiği 6 haneli kod *</label>
                                <input id="mfa-kurulum-kod" name="kod" type="text" required inputmode="numeric"
                                    autocomplete="one-time-code" maxlength="12" placeholder="123456"
                                    @error('kod', 'mfa') aria-invalid="true" aria-describedby="mfa-kurulum-kod-hata" @enderror
                                    data-test="uyelik-mfa-kurulum-kod">
                                @error('kod', 'mfa')
                                    <p class="alan-hata" id="mfa-kurulum-kod-hata">{{ $message }}</p>
                                @enderror
                            </div>
                            <div class="listen uyelik-eylemler">
                                <button class="btn btn-gold" type="submit"
                                    data-test="uyelik-mfa-etkinlestir-gonder">Doğrula ve Etkinleştir</button>
                            </div>
                        </form>
                    </div>
                @else
                    <form method="post" action="{{ route('site.uyelik.hesabim.mfa.baslat') }}"
                        data-test="uyelik-mfa-baslat-formu">
                        @csrf
                        <div class="listen uyelik-eylemler">
                            <button class="btn btn-gold" type="submit" data-test="uyelik-mfa-baslat">
                                @include('site.partials.icon', ['icon' => SiteIcon::QrCode])İki Adımlı Doğrulamayı Kur
                            </button>
                        </div>
                    </form>
                @endif
            </section>

            {{-- 4. Başvurularım listesi (#65) --}}
            <section class="card uyelik-kart" data-test="uyelik-basvurularim">
                <h2>Başvurularım</h2>
                @if ($registrations->isEmpty())
                    <p class="muted">Henüz bir Tevhidhâne etkinliğine başvurunuz bulunmuyor.</p>
                @else
                    <ul class="tevhidhane-basvuru-listesi" data-test="uyelik-basvuru-listesi">
                        @foreach ($registrations as $registration)
                            @php
                                $regEvent = $registration->event;
                                $eventVisible = $regEvent !== null && !$regEvent->trashed() && $regEvent->isVisible();
                                $regJoinState =
                                    $eventVisible &&
                                    $registration->status === RegistrationStatus::Approved &&
                                    $regEvent->medium === EventMedium::Zoom
                                        ? ZoomJoinWindow::state(
                                            $regEvent->eventSchedule(),
                                            $regEvent->isCancelled(),
                                            $joinWindowMinutes,
                                            $now,
                                        )
                                        : null;
                            @endphp
                            <li class="tevhidhane-basvuru-satiri" data-test="uyelik-basvuru-satiri">
                                <div>
                                    @if ($eventVisible)
                                        <a href="{{ $regEvent->path() }}"><b>{{ $regEvent->title }}</b></a>
                                    @else
                                        <b>{{ $regEvent?->title ?? 'Etkinlik' }}</b>
                                    @endif
                                    @if ($regEvent !== null)
                                        <small class="muted">{{ $regEvent->timeLabel()->longDate() }} ·
                                            {{ $regEvent->timeLabel()->timeRange() }} ·
                                            {{ $regEvent->placeName() }}</small>
                                    @endif
                                    @if ($regJoinState === ZoomJoinWindow::STATE_EARLY)
                                        <small class="muted" data-test="uyelik-basvuru-katil-bekleme">Katıl butonu
                                            etkinlikten {{ $joinWindowMinutes }} dakika önce açılacaktır.</small>
                                    @endif
                                </div>
                                <div class="tevhidhane-basvuru-eylemler">
                                    @if ($regJoinState === ZoomJoinWindow::STATE_OPEN)
                                        <a class="btn btn-gold sm" href="{{ $regEvent->path() }}/katil"
                                            data-test="uyelik-basvuru-katil">@include('site.partials.icon', ['icon' => SiteIcon::Play])Katıl</a>
                                    @endif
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
                                        data-test="uyelik-basvuru-durumu">{{ $registration->status->memberBadgeLabel() }}</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="listen uyelik-eylemler">
                    <a class="btn sm btn-gold" href="{{ route('site.etkinlikler.tevhidhane') }}">
                        @include('site.partials.icon', ['icon' => SiteIcon::Calendar])Tevhidhâne Etkinlikleri
                    </a>
                    <a class="btn sm" href="{{ route('site.etkinlikler') }}">Açık Etkinlikler</a>
                </div>
            </section>

            {{-- 5. Hesabı kalıcı olarak silme / anonimleştirme (KVKK hakkı) --}}
            <form class="card uyelik-form uyelik-tehlike" method="post" action="{{ route('site.uyelik.hesabim.sil') }}"
                data-test="uyelik-hesap-sil-formu">
                @csrf
                <h2>Hesabımı Sil (KVKK)</h2>
                <p class="muted uyelik-aciklama">Bu işlem ad soyad, e-posta, şehir, telefon ve iki adımlı doğrulama
                    verilerinizi kalıcı olarak siler (anonimleştirir) ve tüm oturumlarınızı kapatır. Bu işlem geri
                    alınamaz.</p>

                @if ($errors->hesap_sil->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-sil-hatalari">
                        <p><b>Hesap silinemedi:</b></p>
                        <ul>
                            @foreach ($errors->hesap_sil->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="sil-parola">Onaylamak için mevcut parolanız *</label>
                    <input id="sil-parola" name="mevcut_parola" type="password" required autocomplete="current-password"
                        maxlength="255"
                        @error('mevcut_parola', 'hesap_sil') aria-invalid="true" aria-describedby="sil-parola-hata" @enderror
                        data-test="uyelik-sil-parola">
                    @error('mevcut_parola', 'hesap_sil')
                        <p class="alan-hata" id="sil-parola-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn sm uyelik-btn-tehlike" type="submit" data-test="uyelik-hesap-sil-gonder">Hesabımı
                        Kalıcı Olarak Sil</button>
                </div>
            </form>
        </div>
    </section>
@endsection
