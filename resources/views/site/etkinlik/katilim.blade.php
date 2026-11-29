{{--
    Katılım talebi formu (İG §4.7.2, TG-APP-15; docs/kararlar.md K-D1-02..04). "web" grubundadır: CSRF belirteci
    taşır, tam sayfa önbelleğine ve service worker'a girmez (Cache-Control: no-store). Sunucu taraflı doğrulama
    App\Http\Requests\EventRegistrationRequest'te; hata iletileri alanın altında ve formun başındaki özette.
    Bal küpü alanı (web_sitesi) görünmez; bot doğrulaması Cloudflare Turnstile (testlerde sahte belirteç).
    Değişkenler: $meta, $event (EventPublicView), $notice (?ConsentNotice), $countries (grup → [bölge → ad]),
    $botFake (bool), $botSiteKey.
--}}
@php
    use App\Domain\Events\EventMedium;
    use App\Domain\Events\PhoneNumber;
    use App\Domain\Site\SiteIcon;
    use App\Http\Controllers\Site\EventRegistrationController;
    use App\Http\Requests\EventRegistrationRequest;
    use App\Support\Http\Turnstile;

    $selectedCountry = old('ulke', PhoneNumber::DEFAULT_REGION);
    $info = session(EventRegistrationController::NOTICE_FLASH);
    $fields = ['ad_soyad', 'ulke', 'telefon', 'eposta', 'sehir', 'not', 'onay'];
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@if (!$botFake && $notice !== null && $event->registrationOpen)
    @push('scripts')
        <script src="{{ Turnstile::SCRIPT_URL }}" nonce="{{ csp_nonce() }}" async defer></script>
    @endpush
@endif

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
            <p class="etkinlik-ozet" data-test="katilim-etkinlik">
                @include('site.partials.icon', ['icon' => SiteIcon::Calendar])
                <span>{{ $event->time->longDate() }} · {{ $event->time->timeRange() }} · {{ $event->place }}</span>
            </p>

            @if (is_string($info) && $info !== '')
                <div class="card etkinlik-uyari" role="status" data-test="katilim-uyari">
                    <p>{{ $info }}</p>
                    <p><a href="{{ $event->path }}">Etkinlik sayfasına dön</a></p>
                </div>
            @endif

            @if (!$event->registrationOpen)
                <div class="card center" data-test="basvuru-kapali">
                    <h2>{{ $event->closure?->message() ?? 'Bu etkinlik için başvuru alınmıyor.' }}</h2>
                    <p><a class="btn sm" href="{{ $event->path }}">Etkinlik sayfasına dön</a></p>
                </div>
            @elseif ($notice === null)
                <div class="card center" data-test="basvuru-kapali">
                    <h2>Başvurular şu an alınamıyor.</h2>
                    <p>Lütfen daha sonra tekrar deneyin veya iletişim sayfasındaki kanallardan bize ulaşın.</p>
                </div>
            @else
                <form class="card etkinlik-form" method="post" action="{{ $event->path }}/katilim"
                    data-test="katilim-formu" data-katilim-formu>
                    @csrf
                    <input type="hidden" name="onay_surumu" value="{{ $notice->version }}">

                    @if ($errors->any())
                        <div class="etkinlik-hatalar" role="alert" tabindex="-1" data-test="katilim-hatalari">
                            <p><b>Lütfen aşağıdaki alanları kontrol edin:</b></p>
                            <ul>
                                @foreach ($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <p class="muted etkinlik-zorunlu">Yıldızlı (*) alanlar zorunludur.</p>

                    <div class="alan">
                        <label for="katilim-ad">Ad ve soyad *</label>
                        <input id="katilim-ad" name="ad_soyad" type="text" required autocomplete="name"
                            maxlength="{{ EventRegistrationRequest::NAME_MAX }}" value="{{ old('ad_soyad') }}"
                            @error('ad_soyad') aria-invalid="true" aria-describedby="katilim-ad-hata" @enderror
                            data-test="katilim-ad">
                        @error('ad_soyad')
                            <p class="alan-hata" id="katilim-ad-hata">{{ $message }}</p>
                        @enderror
                    </div>

                    <fieldset class="alan alan-telefon">
                        <legend>WhatsApp kullandığınız cep telefonu *</legend>
                        <div class="telefon-satiri">
                            <label class="gizli" for="katilim-ulke">Ülke kodu</label>
                            <select id="katilim-ulke" name="ulke" autocomplete="tel-country-code"
                                data-test="katilim-ulke">
                                @foreach ($countries as $group => $options)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $region => $label)
                                            <option value="{{ $region }}" @selected($selectedCountry === $region)>
                                                {{ $label }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <label class="gizli" for="katilim-telefon">Telefon numarası</label>
                            <input id="katilim-telefon" name="telefon" type="tel" inputmode="tel" required
                                autocomplete="tel-national" maxlength="{{ PhoneNumber::MAX_INPUT_LENGTH }}"
                                placeholder="5XX XXX XX XX" value="{{ old('telefon') }}"
                                aria-describedby="katilim-telefon-ipucu @error('telefon') katilim-telefon-hata @enderror"
                                @error('telefon') aria-invalid="true" @enderror data-test="katilim-telefon">
                        </div>
                        <p class="alan-ipucu" id="katilim-telefon-ipucu">Numaranız yalnızca bu etkinlikle ilgili WhatsApp
                            bilgilendirmesi için kullanılır; başkalarına gösterilmez.</p>
                        @error('telefon')
                            <p class="alan-hata" id="katilim-telefon-hata" data-test="katilim-telefon-hatasi">
                                {{ $message }}</p>
                        @enderror
                    </fieldset>

                    <div class="alan-cift">
                        <div class="alan">
                            <label for="katilim-eposta">E-posta <span class="muted">(isteğe bağlı)</span></label>
                            <input id="katilim-eposta" name="eposta" type="email" autocomplete="email" maxlength="190"
                                value="{{ old('eposta') }}"
                                @error('eposta') aria-invalid="true" aria-describedby="katilim-eposta-hata" @enderror
                                data-test="katilim-eposta">
                            @error('eposta')
                                <p class="alan-hata" id="katilim-eposta-hata">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="alan">
                            <label for="katilim-sehir">Şehir / ülke *</label>
                            <input id="katilim-sehir" name="sehir" type="text" required autocomplete="address-level2"
                                maxlength="120" value="{{ old('sehir') }}"
                                @error('sehir') aria-invalid="true" aria-describedby="katilim-sehir-hata" @enderror
                                data-test="katilim-sehir">
                            @error('sehir')
                                <p class="alan-hata" id="katilim-sehir-hata">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="alan">
                        <label for="katilim-not">Katılım notu / kısaca tanışma
                            @if ($event->noteRequired)
                                *
                            @else
                                <span class="muted">(isteğe bağlı)</span>
                            @endif
                        </label>
                        <textarea id="katilim-not" name="not" rows="3" maxlength="{{ EventRegistrationRequest::NOTE_MAX }}"
                            @if ($event->noteRequired) required @endif
                            @error('not') aria-invalid="true" aria-describedby="katilim-not-hata" @enderror data-test="katilim-not">{{ old('not') }}</textarea>
                        @error('not')
                            <p class="alan-hata" id="katilim-not-hata">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($event->offersContinuation)
                        <div class="alan alan-kutu">
                            <input id="katilim-devam" name="devam" type="checkbox" value="1"
                                @checked(old('devam')) data-test="katilim-devam">
                            <label for="katilim-devam">Bu ders serisinin sonraki haftalardaki oturumlarına da katılmak
                                istiyorum.</label>
                        </div>
                    @endif

                    {{-- Bal küpü: ekran okuyuculardan ve klavyeden gizli; insanlar doldurmaz. --}}
                    <div class="bal-kupu" aria-hidden="true">
                        <label for="katilim-web-sitesi">Web siteniz (boş bırakın)</label>
                        <input id="katilim-web-sitesi" name="{{ EventRegistrationRequest::HONEYPOT }}" type="text"
                            tabindex="-1" autocomplete="off" value="">
                    </div>

                    <div class="alan alan-kutu alan-onay">
                        <input id="katilim-onay" name="onay" type="checkbox" value="1" required
                            @error('onay') aria-invalid="true" aria-describedby="katilim-onay-hata" @enderror
                            data-test="katilim-onay">
                        <label for="katilim-onay">{!! $notice->html() !!} *</label>
                    </div>
                    @error('onay')
                        <p class="alan-hata" id="katilim-onay-hata">{{ $message }}</p>
                    @enderror

                    <div class="alan bot-dogrulama">
                        @if ($botFake)
                            <input type="hidden" name="{{ Turnstile::FIELD }}"
                                value="{{ Turnstile::FAKE_PASSING_TOKEN }}" data-test="bot-dogrulama">
                        @else
                            <div class="cf-turnstile" data-sitekey="{{ $botSiteKey }}" data-language="tr"
                                data-theme="auto" data-test="bot-dogrulama"></div>
                        @endif
                    </div>

                    <div class="listen">
                        <button class="btn btn-gold" type="submit"
                            data-test="katilim-gonder">@include('site.partials.icon', ['icon' => SiteIcon::Arrow])Katılım Talebini Gönder</button>
                    </div>
                    @if ($event->medium === EventMedium::Zoom)
                        <p class="muted etkinlik-not">Zoom bağlantısı ve şifresi sitede gösterilmez; talebiniz onaylanınca
                            etkinlik öncesinde WhatsApp üzerinden size iletilir.</p>
                    @endif
                </form>
            @endif
        </div>
    </section>
@endsection
