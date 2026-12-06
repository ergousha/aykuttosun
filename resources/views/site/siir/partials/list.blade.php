{{--
    Şiir / Nutuk / Hikmet satır listesi (panel sırasıyla numaralı, ses göstergeli).
    Değişkenler: $poems (Collection<Poem>), $emptyText (string), $listTest (string), $emptyTest (string).
--}}
@php
    use App\Domain\Site\SiteIcon;

    $listTest ??= 'siir-listesi';
    $emptyTest ??= 'siir-listesi-bos';
@endphp
@if ($poems->isEmpty())
    <p class="muted" data-test="{{ $emptyTest }}">{{ $emptyText }}</p>
@else
    <div class="list" data-test="{{ $listTest }}" data-sira-liste data-sira-numarali>
        @foreach ($poems as $poem)
            <a class="row" href="{{ $poem->path() }}" data-test="siir-satiri" data-sira-oge
                data-sira-varsayilan="{{ $loop->index }}" data-sira-gun="{{ $poem->sortDateKey() }}"
                data-sira-tarih="{{ $poem->sortTimestamp() }}" data-sira-sira="{{ $poem->sort_order }}"
                data-sira-id="{{ $poem->id }}"><span class="num">{{ $loop->iteration }}</span><span
                    class="t"><b>{{ $poem->title }}</b><span>
                        @if ($poem->written_at)
                            <time
                                datetime="{{ $poem->written_at->format('Y-m-d') }}">{{ $poem->writtenAtLabel() }}</time>
                            ·
                        @endif{{ $poem->excerpt() }}
                    </span>
                    <x-site.sesli-dinle-simge :record="$poem" class="siir-simge" />
                </span>@include('site.partials.icon', ['icon' => SiteIcon::Chevron])</a>
        @endforeach
    </div>
@endif
