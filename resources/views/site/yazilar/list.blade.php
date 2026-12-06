{{--
    /makaleler, /denemeler (eski assets/app.js rows()): numaralı satırlar; tarih (varsa) · kısa özet. Ses dosyası olan
    yazıda "Sesli Dinle" göstergesi (TG-APP-21). Değişkenler: $meta, $type (ContentType), $writings (liste sırasıyla).
--}}
@php
    use App\Domain\Site\SiteIcon;
    use App\Domain\Text\ExcerptGenerator;
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => $type->pluralLabel(),
        'crumbs' => [['Yazılar', '/yazilar'], [$type->pluralLabel(), null]],
    ])
    <section class="section" data-yazilar data-sira-kapsayici>
        <div class="wrap narrow">
            @if ($writings->isEmpty())
                <p class="muted" data-test="yazi-listesi-bos">Henüz {{ mb_strtolower($type->label()) }} yayımlanmadı.</p>
            @else
                @include('site.partials.siralama-secici', [
                    'id' => 'yaziSort',
                    'storageKey' => 'td-sira-' . $type->value,
                    'manualOrder' => $manualOrder ?? false,
                    'testPrefix' => 'yazi',
                ])
                <div class="list" data-test="yazi-listesi" data-sira-liste data-sira-numarali>
                    @foreach ($writings as $writing)
                        <a class="row" href="{{ $writing->path() }}" data-test="yazi-satiri" data-sira-oge
                            data-sira-varsayilan="{{ $loop->index }}" data-sira-gun="{{ $writing->sortDateKey() }}"
                            data-sira-tarih="{{ $writing->sortTimestamp() }}" data-sira-id="{{ $writing->id }}">
                            <span class="num">{{ $loop->iteration }}</span>
                            <span class="t">
                                <b data-test="yazi-satiri-baslik">{{ $writing->title }}</b>
                                <span>
                                    @if ($writing->signed_at)
                                        <time
                                            datetime="{{ $writing->signed_at->format('Y-m-d') }}">{{ $writing->signedDate() }}</time>
                                        ·
                                    @endif
                                    {{ ExcerptGenerator::generate($writing->summary(), 90) }}
                                </span>
                                <x-site.sesli-dinle-simge :record="$writing" />
                            </span>
                            @include('site.partials.icon', ['icon' => SiteIcon::Chevron])
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
