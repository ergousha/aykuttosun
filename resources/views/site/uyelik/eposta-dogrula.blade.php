{{--
    E-posta doğrulama bekleme ekranı (#64): GET /eposta-dogrula.
--}}
@php
    use App\Domain\Site\SiteIcon;

    $basari = session('uyelik.basari');
    $bilgi = session('uyelik.bilgi');
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'E-posta Doğrulama',
        'subtitle' => 'Devam etmek için e-posta adresinize gönderilen doğrulama bağlantısını onaylayın.',
        'crumbs' => [['Ana Sayfa', '/'], ['E-posta Doğrulama', null]],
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

            <div class="card uyelik-kart" data-test="uyelik-dogrulama-karti">
                <h2>E-posta gelen kutunuzu kontrol edin</h2>
                <p><b>{{ $member->email }}</b> adresine bir doğrulama bağlantısı gönderdik. Bağlantı 60 dakika boyunca
                    geçerlidir.</p>
                <p class="muted">E-postayı göremiyorsanız gereksiz (spam) klasörünü kontrol edebilir veya yeni bir bağlantı
                    isteyebilirsiniz.</p>

                <div class="listen uyelik-eylemler">
                    <form method="post" action="{{ route('site.uyelik.dogrula.yeniden') }}">
                        @csrf
                        <button class="btn btn-gold" type="submit" data-test="uyelik-dogrula-yeniden">
                            @include('site.partials.icon', ['icon' => SiteIcon::Mail])Doğrulama E-postasını Yeniden Gönder
                        </button>
                    </form>
                    <a class="btn sm" href="{{ route('site.uyelik.hesabim') }}" data-test="uyelik-hesabima-git">Hesabım</a>
                    <form method="post" action="{{ route('site.uyelik.cikis') }}">
                        @csrf
                        <button class="btn sm" type="submit" data-test="uyelik-cikis">Çıkış Yap</button>
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection
