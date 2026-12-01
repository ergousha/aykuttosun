{{--
    Sayfa başlığı bandı (eski pageHead()). Değişkenler: $title, $subtitle (isteğe bağlı),
    $crumbs: list<array{0: string, 1: string|null}> — [ad, yol]; yol null ise bağlantısız (son öğe).
--}}
<section class="page-head" data-test="sayfa-baslik">
    <div class="wrap">
        @if (!empty($crumbs))
            <div class="crumbs">
                @foreach ($crumbs as [$crumbLabel, $crumbUrl])
                    @if (!$loop->first)
                        /
                    @endif
                    @if ($crumbUrl !== null)
                        <a href="{{ $crumbUrl }}" data-test="breadcrumb-link">{{ $crumbLabel }}</a>
                    @else
                        {{ $crumbLabel }}
                    @endif
                @endforeach
            </div>
        @endif
        <h1>{{ $title }}</h1>
        @if (!empty($subtitle))
            <p>{{ $subtitle }}</p>
        @endif
    </div>
</section>
