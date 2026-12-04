{{--
    Üye kayıt ekranı (#64): "web" grubu (CSRF, no-store, noindex). Bal küpü (web_sitesi), Cloudflare Turnstile
    (AllowBotChallenge) ve KVKK açık rıza onay kutusu taşır.
--}}
@php
    use App\Domain\Events\PhoneNumber;
    use App\Domain\Site\SiteIcon;
    use App\Http\Requests\MemberRegisterRequest;
    use App\Support\Http\Turnstile;

    $selectedCountry = old('ulke', PhoneNumber::DEFAULT_REGION);
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@if (!$botFake && $notice !== null)
    @push('scripts')
        <script src="{{ Turnstile::SCRIPT_URL }}" nonce="{{ csp_nonce() }}" async defer></script>
    @endpush
@endif

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Üye Ol',
        'subtitle' => 'Tevhidhâne dersleri ve site bildirimleri için e-posta doğrulamalı üyelik oluşturun.',
        'crumbs' => [['Ana Sayfa', '/'], ['Üye Ol', null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            @if ($notice === null)
                <div class="card center" data-test="uyelik-kayit-kapali">
                    <h2>Üyelik kaydı şu an geçici olarak kapalıdır.</h2>
                    <p class="muted">Lütfen daha sonra tekrar deneyin veya iletişim sayfasından bize ulaşın.</p>
                </div>
            @else
                <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.kayit.gonder') }}"
                    data-test="uyelik-kayit-formu">
                    @csrf
                    <input type="hidden" name="onay_surumu" value="{{ $notice->version }}">

                    @if ($errors->any())
                        <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-hatalari">
                            <p><b>Lütfen aşağıdaki alanları kontrol edin:</b></p>
                            <ul>
                                @foreach ($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <p class="muted uyelik-zorunlu">Yıldızlı (*) alanlar zorunludur.</p>

                    <div class="alan">
                        <label for="kayit-ad">Ad ve soyad *</label>
                        <input id="kayit-ad" name="ad_soyad" type="text" required autocomplete="name"
                            maxlength="{{ MemberRegisterRequest::NAME_MAX }}" value="{{ old('ad_soyad') }}"
                            @error('ad_soyad') aria-invalid="true" aria-describedby="kayit-ad-hata" @enderror
                            data-test="uyelik-kayit-ad">
                        @error('ad_soyad')
                            <p class="alan-hata" id="kayit-ad-hata">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="alan">
                        <label for="kayit-eposta">E-posta adresi *</label>
                        <input id="kayit-eposta" name="eposta" type="email" required autocomplete="email" maxlength="190"
                            value="{{ old('eposta') }}"
                            aria-describedby="kayit-eposta-ipucu @error('eposta') kayit-eposta-hata @enderror"
                            @error('eposta') aria-invalid="true" @enderror data-test="uyelik-kayit-eposta">
                        <p class="alan-ipucu" id="kayit-eposta-ipucu">Üyeliğinizi tamamlamak için bu adrese doğrulama
                            bağlantısı gönderilecektir.</p>
                        @error('eposta')
                            <p class="alan-hata" id="kayit-eposta-hata">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="alan-cift">
                        <div class="alan">
                            <label for="kayit-parola">Parola *</label>
                            <input id="kayit-parola" name="parola" type="password" required autocomplete="new-password"
                                minlength="12" maxlength="255"
                                aria-describedby="kayit-parola-ipucu @error('parola') kayit-parola-hata @enderror"
                                @error('parola') aria-invalid="true" @enderror data-test="uyelik-kayit-parola">
                            <p class="alan-ipucu" id="kayit-parola-ipucu">En az 12 karakter uzunluğunda güçlü bir parola
                                belirleyin.</p>
                            @error('parola')
                                <p class="alan-hata" id="kayit-parola-hata">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="alan">
                            <label for="kayit-parola-onay">Parola (tekrar) *</label>
                            <input id="kayit-parola-onay" name="parola_confirmation" type="password" required
                                autocomplete="new-password" minlength="12" maxlength="255"
                                data-test="uyelik-kayit-parola-onay">
                        </div>
                    </div>

                    <div class="alan">
                        <label for="kayit-sehir">Şehir / ülke <span class="muted">(isteğe bağlı)</span></label>
                        <input id="kayit-sehir" name="sehir" type="text" autocomplete="address-level2"
                            maxlength="{{ MemberRegisterRequest::CITY_MAX }}" value="{{ old('sehir') }}"
                            @error('sehir') aria-invalid="true" aria-describedby="kayit-sehir-hata" @enderror
                            data-test="uyelik-kayit-sehir">
                        @error('sehir')
                            <p class="alan-hata" id="kayit-sehir-hata">{{ $message }}</p>
                        @enderror
                    </div>

                    <fieldset class="alan alan-telefon">
                        <legend>Telefon <span class="muted">(isteğe bağlı)</span></legend>
                        <div class="telefon-satiri">
                            <label class="gizli" for="kayit-ulke">Ülke kodu</label>
                            <select id="kayit-ulke" name="ulke" autocomplete="tel-country-code"
                                data-test="uyelik-kayit-ulke">
                                @foreach ($countries as $group => $options)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $region => $label)
                                            <option value="{{ $region }}" @selected($selectedCountry === $region)>
                                                {{ $label }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <label class="gizli" for="kayit-telefon">Telefon numarası</label>
                            <input id="kayit-telefon" name="telefon" type="tel" inputmode="tel"
                                autocomplete="tel-national" maxlength="{{ PhoneNumber::MAX_INPUT_LENGTH }}"
                                placeholder="5XX XXX XX XX" value="{{ old('telefon') }}"
                                @error('telefon') aria-invalid="true" aria-describedby="kayit-telefon-hata" @enderror
                                data-test="uyelik-kayit-telefon">
                        </div>
                        @error('telefon')
                            <p class="alan-hata" id="kayit-telefon-hata">{{ $message }}</p>
                        @enderror
                    </fieldset>

                    {{-- Bal küpü: ekran okuyuculardan ve klavyeden gizli; insanlar doldurmaz. --}}
                    <div class="bal-kupu" aria-hidden="true">
                        <label for="kayit-web-sitesi">Web siteniz (boş bırakın)</label>
                        <input id="kayit-web-sitesi" name="{{ MemberRegisterRequest::HONEYPOT }}" type="text"
                            tabindex="-1" autocomplete="off" value="">
                    </div>

                    <div class="alan alan-kutu alan-onay">
                        <input id="kayit-onay" name="onay" type="checkbox" value="1" required
                            @checked(old('onay'))
                            @error('onay') aria-invalid="true" aria-describedby="kayit-onay-hata" @enderror
                            data-test="uyelik-kayit-onay">
                        <label for="kayit-onay">{!! $notice->html() !!} *</label>
                    </div>
                    @error('onay')
                        <p class="alan-hata" id="kayit-onay-hata">{{ $message }}</p>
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

                    <div class="listen uyelik-eylemler">
                        <button class="btn btn-gold" type="submit" data-test="uyelik-kayit-gonder">
                            @include('site.partials.icon', ['icon' => SiteIcon::Arrow])Üye Ol
                        </button>
                    </div>

                    <p class="muted uyelik-alt-baglanti">
                        Zaten üye misiniz? <a href="{{ route('site.uyelik.giris') }}" data-test="uyelik-girise-git">Giriş
                            yapın</a>.
                    </p>
                </form>
            @endif
        </div>
    </section>
@endsection
