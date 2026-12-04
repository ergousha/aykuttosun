{{--
    Parola sıfırlama talebi (#64): GET/POST /parola-sifirla.
--}}
@php
    use App\Domain\Site\SiteIcon;

    $basari = session('uyelik.basari');
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Parola Sıfırlama',
        'subtitle' => 'Kayıtlı e-posta adresinizi yazın; size tek kullanımlık sıfırlama bağlantısı gönderelim.',
        'crumbs' => [
            ['Ana Sayfa', '/'],
            ['Üye Girişi', route('site.uyelik.giris', absolute: false)],
            ['Parola Sıfırlama', null],
        ],
    ])
    <section class="section">
        <div class="wrap narrow">
            @if (is_string($basari) && $basari !== '')
                <div class="card uyelik-bilgi uyelik-basari" role="status" data-test="uyelik-basari">
                    <p>{{ $basari }}</p>
                </div>
            @endif

            <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.parola-sifirla.gonder') }}"
                data-test="uyelik-parola-sifirla-formu">
                @csrf

                @if ($errors->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-hatalari">
                        <p><b>Lütfen aşağıdaki alanı kontrol edin:</b></p>
                        <ul>
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="sifirla-eposta">E-posta adresi *</label>
                    <input id="sifirla-eposta" name="eposta" type="email" required autocomplete="email" maxlength="190"
                        value="{{ old('eposta') }}"
                        @error('eposta') aria-invalid="true" aria-describedby="sifirla-eposta-hata" @enderror
                        data-test="uyelik-sifirla-eposta">
                    @error('eposta')
                        <p class="alan-hata" id="sifirla-eposta-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-sifirla-gonder">
                        @include('site.partials.icon', ['icon' => SiteIcon::Mail])Sıfırlama Bağlantısı Gönder
                    </button>
                    <a class="btn sm" href="{{ route('site.uyelik.giris') }}">Giriş Ekranına Dön</a>
                </div>
            </form>
        </div>
    </section>
@endsection
