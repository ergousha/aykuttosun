{{-- "Sesli Dinle" oynatıcısı: App\View\Components\Site\SesliDinle (K-C0-02). Davranış: resources/js/moduller/sesli-dinle.js --}}
<section {{ $attributes->class(['card', 'sesli-dinle']) }} data-sesli-dinle
    @if ($listenUrl) data-dinle-url="{{ $listenUrl }}" @endif
    aria-label="Sesli Dinle: {{ $title() }}" data-test="sesli-dinle">
    <audio preload="none" src="{{ $src() }}" data-sesli-dinle-ses></audio>
    <button type="button" class="sesli-dinle-oynat" aria-label="Oynat: {{ $title() }}"
        data-label-oynat="Oynat: {{ $title() }}" data-label-duraklat="Duraklat: {{ $title() }}"
        data-sesli-dinle-oynat data-test="sesli-dinle-oynat">
        <svg class="sesli-dinle-i-oynat" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M7 4v16l13-8z" />
        </svg>
        <svg class="sesli-dinle-i-duraklat" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="M7 4h3v16H7zM14 4h3v16h-3z" />
        </svg>
    </button>
    <div class="sesli-dinle-govde">
        <div class="sesli-dinle-ust">
            <span class="eyebrow">
                {!! \App\Domain\Site\SiteIcon::Headphones->svg() !!}
                Sesli Dinle
            </span>
            <span class="sesli-dinle-sure">
                <span data-sesli-dinle-gecen>0:00</span>
                <span aria-hidden="true">/</span>
                <span data-sesli-dinle-toplam>{{ $totalTime() }}</span>
            </span>
        </div>
        <input type="range" class="sesli-dinle-cubuk" min="0" max="{{ $duration() }}" step="1"
            value="0" aria-label="Dinleme konumu" aria-valuetext="0:00 / {{ $totalTime() }}"
            data-sesli-dinle-cubuk data-test="sesli-dinle-cubuk">
        <div class="sesli-dinle-atla">
            <button type="button" class="btn sm" data-sesli-dinle-atla="-15" aria-label="15 saniye geri"
                data-test="sesli-dinle-geri">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M4 12a8 8 0 1 0 2.6-5.9" />
                    <path d="M4 4v5h5" />
                </svg>
                15 sn
            </button>
            <button type="button" class="btn sm" data-sesli-dinle-atla="15" aria-label="15 saniye ileri"
                data-test="sesli-dinle-ileri">
                15 sn
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path d="M20 12a8 8 0 1 1-2.6-5.9" />
                    <path d="M20 4v5h-5" />
                </svg>
            </button>
        </div>
    </div>
    <noscript>
        <audio class="sesli-dinle-yerel" controls preload="none" src="{{ $src() }}"></audio>
    </noscript>
</section>
