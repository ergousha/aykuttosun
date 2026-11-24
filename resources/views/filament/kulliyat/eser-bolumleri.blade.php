{{--
    Eser düzenleme sayfasında bölüm listesi (App\Filament\Resources\Books\BookResource): her bölüm kendi sayfasında
    düzenlenir (EditBookSection). Başlıklar okuyucudaki içindekilerle aynıdır.
    Değişkenler: $sections (BookSections::split()), $urls (bölüm sırası → düzenleme adresi).
--}}
<div data-test="eser-icindekiler">
    @if ($sections === [])
        <p class="fi-section-header-description">Henüz bölüm yok. Üstteki “Bölüm ekle” ile ilk bölümü ekleyin.</p>
    @else
        <ol style="margin:0;padding:0;list-style:none;display:grid;gap:6px">
            @foreach ($sections as $index => $section)
                <li style="display:flex;flex-wrap:wrap;gap:8px;align-items:baseline">
                    <span
                        style="opacity:.6;min-width:1.8rem">{{ $section['title'] === null ? '·' : $loop->iteration - ($sections[0]['title'] === null ? 1 : 0) . '.' }}</span>
                    <x-filament::link :href="$urls[$index]" data-test="eser-bolum-duzenle">
                        {{ $section['title'] ?? 'Giriş (başlıksız)' }}
                    </x-filament::link>
                    <span style="opacity:.6;font-size:.85em">{{ count($section['blocks']) }} blok</span>
                </li>
            @endforeach
        </ol>
    @endif
</div>
