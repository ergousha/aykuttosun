{{--
    Yeni parola belirleme formu (#64): GET/POST /parola-sifirla/{token}.
--}}
@php
    use App\Domain\Site\SiteIcon;
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Yeni Parola Belirle',
        'subtitle' =>
            'Hesabınız için yeni bir parola belirleyin. Parola yenilendiğinde diğer tüm açık oturumlarınız kapatılır.',
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Parola Sıfırlama', route('site.uyelik.parola-sifirla', absolute: false)],
            ['Yeni Parola', null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
            <form class="card uyelik-form" method="post"
                action="{{ route('site.uyelik.parola-sifirla.guncelle', ['token' => $token]) }}"
                data-test="uyelik-yeni-parola-formu">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">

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

                <div class="alan">
                    <label for="yeni-eposta">E-posta adresi *</label>
                    <input id="yeni-eposta" name="eposta" type="email" required autocomplete="email" maxlength="190"
                        value="{{ old('eposta', $email) }}"
                        @error('eposta') aria-invalid="true" aria-describedby="yeni-eposta-hata" @enderror
                        data-test="uyelik-yeni-eposta">
                    @error('eposta')
                        <p class="alan-hata" id="yeni-eposta-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="alan-cift">
                    <div class="alan">
                        <label for="yeni-parola">Yeni parola *</label>
                        <input id="yeni-parola" name="parola" type="password" required autocomplete="new-password"
                            minlength="12" maxlength="255"
                            aria-describedby="yeni-parola-ipucu @error('parola') yeni-parola-hata @enderror"
                            @error('parola') aria-invalid="true" @enderror data-test="uyelik-yeni-parola">
                        <p class="alan-ipucu" id="yeni-parola-ipucu">En az 12 karakter uzunluğunda güçlü bir parola
                            seçin.</p>
                        @error('parola')
                            <p class="alan-hata" id="yeni-parola-hata">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="alan">
                        <label for="yeni-parola-onay">Yeni parola (tekrar) *</label>
                        <input id="yeni-parola-onay" name="parola_confirmation" type="password" required
                            autocomplete="new-password" minlength="12" maxlength="255" data-test="uyelik-yeni-parola-onay">
                    </div>
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-yeni-parola-gonder">
                        @include('site.partials.icon', ['icon' => SiteIcon::Arrow])Parolamı Yenile
                    </button>
                </div>
            </form>
        </div>
    </section>
@endsection
