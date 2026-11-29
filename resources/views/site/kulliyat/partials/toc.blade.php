{{--
    İçindekiler (TG-APP-12, İG §4.5; eski .r-toc): bölüm (H2) başlıklarından sunucuda üretilir; çapalar
    BlockRenderer'ın h2 kimlikleriyle aynıdır (TableOfContents). Tıklama site.js'teki [data-goto] davranışıyla
    bölüme kaydırır. $entries: list<App\Domain\Blocks\TocEntry>; boşsa hiçbir şey üretilmez.
--}}
@if ($entries !== [])
    <nav class="r-toc" aria-label="İçindekiler" data-test="icindekiler">
        <b>İçindekiler</b>
        <ol>
            @foreach ($entries as $entry)
                <li><button type="button" data-goto="{{ $entry->id }}"
                        data-test="icindekiler-bolum">{{ $entry->text }}</button></li>
            @endforeach
        </ol>
    </nav>
@endif
