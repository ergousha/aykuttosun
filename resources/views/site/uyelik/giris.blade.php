{{--
    Üye giriş ekranı (#64): GET/POST /giris. Kademeli kilitleme (LoginThrottle) ve isteğe bağlı MFA akışına geçiş.
--}}
@php
    use App\Domain\Site\SiteIcon;

    $basari = session('uyelik.basari');
    $bilgi = session('uyelik.bilgi');
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Üye Girişi',
        'subtitle' => 'Hesabınıza giriş yaparak Tevhidhâne etkinliklerine ve hesap ayarlarınıza erişin.',
        'crumbs' => [['Ana Sayfa', '/'], ['Üye Girişi', null]],
    ])
    <section class="section">
        <div class="wrap narrow">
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

            <form class="card uyelik-form" method="post" action="{{ route('site.uyelik.giris.gonder') }}"
                data-test="uyelik-giris-formu">
                @csrf
                @if (is_string($intended) && $intended !== '')
                    <input type="hidden" name="hedef" value="{{ $intended }}">
                @elseif (is_string(old('hedef')) && old('hedef') !== '')
                    <input type="hidden" name="hedef" value="{{ old('hedef') }}">
                @endif

                @if ($errors->any())
                    <div class="uyelik-hatalar" role="alert" tabindex="-1" data-test="uyelik-hatalari">
                        <p><b>Giriş yapılamadı:</b></p>
                        <ul>
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alan">
                    <label for="giris-eposta">E-posta adresi *</label>
                    <input id="giris-eposta" name="eposta" type="email" required autocomplete="email" maxlength="190"
                        value="{{ old('eposta') }}"
                        @error('eposta') aria-invalid="true" aria-describedby="giris-eposta-hata" @enderror
                        data-test="uyelik-giris-eposta">
                    @error('eposta')
                        <p class="alan-hata" id="giris-eposta-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="alan">
                    <label for="giris-parola">Parola *</label>
                    <input id="giris-parola" name="parola" type="password" required autocomplete="current-password"
                        maxlength="255" @error('parola') aria-invalid="true" aria-describedby="giris-parola-hata" @enderror
                        data-test="uyelik-giris-parola">
                    @error('parola')
                        <p class="alan-hata" id="giris-parola-hata">{{ $message }}</p>
                    @enderror
                </div>

                <div class="alan alan-kutu">
                    <input id="giris-hatirla" name="hatirla" type="checkbox" value="1" @checked(old('hatirla'))
                        data-test="uyelik-giris-hatirla">
                    <label for="giris-hatirla">Bu cihazda oturumumu açık tut</label>
                </div>

                <div class="listen uyelik-eylemler">
                    <button class="btn btn-gold" type="submit" data-test="uyelik-giris-gonder">
                        @include('site.partials.icon', ['icon' => SiteIcon::Arrow])Giriş Yap
                    </button>
                    <a class="btn sm" href="{{ route('site.uyelik.parola-sifirla') }}"
                        data-test="uyelik-parola-unuttum">Parolamı Unuttum</a>
                </div>

                <p class="muted uyelik-alt-baglanti">
                    Henüz üye değil misiniz? <a href="{{ route('site.uyelik.kayit') }}" data-test="uyelik-kayita-git">Yeni
                        üyelik oluşturun</a>.
                </p>
            </form>
        </div>
    </section>
@endsection
