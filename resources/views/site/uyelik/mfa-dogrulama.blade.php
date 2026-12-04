{{--
    İki adımlı doğrulama (TOTP / kurtarma kodu) giriş adımı (#64): GET/POST /giris/dogrulama.
--}}
@php
    use App\Domain\Site\SiteIcon;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'İki Adımlı Doğrulama',
        'subtitle' => 'Hesabınızda iki adımlı doğrulama etkin. Devam etmek için doğrulama kodunuzu girin.',
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Üye Girişi', route('site.uyelik.giris', absolute: false)],
            ['Doğrulama', null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
            <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.mfa.onayla') }}"
                data-test="uyelik-mfa-formu">
                @csrf

                @if ($errors->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-hatalari">
                        <p><b>Doğrulama tamamlanamadı:</b></p>
                        <ul>
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="mfa-kod">Doğrulama kodu veya kurtarma kodu *</label>
                    <input id="mfa-kod" name="kod" type="text" required autocomplete="one-time-code"
                        inputmode="text" maxlength="32" placeholder="123456 veya XXXX-XXXX"
                        aria-describedby="mfa-kod-ipucu @error('kod') mfa-kod-hata @enderror"
                        @error('kod') aria-invalid="true" @enderror data-test="uyelik-mfa-kod">
                    <p class="alan-ipucu" id="mfa-kod-ipucu">Doğrulayıcı uygulamanızdaki 6 haneli kodu veya daha önce
                        kaydettiğiniz tek kullanımlık kurtarma kodlarından birini girebilirsiniz.</p>
                    @error('kod')
                        <p class="alan-hata" id="mfa-kod-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-mfa-gonder">
                        @include('site.partials.icon', ['icon' => SiteIcon::Arrow])Doğrula ve Giriş Yap
                    </button>
                    <a class="btn sm" href="{{ route('site.uyelik.giris') }}">Giriş Ekranına Dön</a>
                </div>
            </form>
        </div>
    </section>
@endsection
