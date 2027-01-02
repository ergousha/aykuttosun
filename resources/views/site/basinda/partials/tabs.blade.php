{{--
    Basında Yayımlananlar sekme navigasyonu: Tümü (/basinda) | Dergiler (/basinda/dergiler) | Gazeteler (/basinda/gazeteler).
    Değişkenler: $medium (PressMedium|null).
--}}
@php
    use App\Domain\Press\PressMedium;

    $medium ??= null;
@endphp
<nav class="tabs basinda-tabs" aria-label="Basında Yayımlananlar bölümleri" data-test="basinda-sekmeler">
    <a href="{{ PressMedium::ALL_PATH }}" @class(['on' => $medium === null])
        @if ($medium === null) aria-current="page" @endif data-test="basinda-sekme-tumu">Tümü</a>
    <a href="{{ PressMedium::Magazine->listPath() }}" @class(['on' => $medium === PressMedium::Magazine])
        @if ($medium === PressMedium::Magazine) aria-current="page" @endif
        data-test="basinda-sekme-dergiler">{{ PressMedium::Magazine->pluralLabel() }}</a>
    <a href="{{ PressMedium::Newspaper->listPath() }}" @class(['on' => $medium === PressMedium::Newspaper])
        @if ($medium === PressMedium::Newspaper) aria-current="page" @endif
        data-test="basinda-sekme-gazeteler">{{ PressMedium::Newspaper->pluralLabel() }}</a>
</nav>
