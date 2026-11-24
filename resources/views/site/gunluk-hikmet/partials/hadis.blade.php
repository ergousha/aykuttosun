{{-- Günün Hadîs-i Şerîfi kartı (eski index.html .verse; metnin satır sonları korunur). $hadith: App\Models\Hadith --}}
<div class="verse" data-test="gunun-hadisi">
    <span class="eyebrow">Günün Hadîs-i Şerîfi</span>
    @if (filled($hadith->intro))
        <p class="intro">{{ $hadith->introExcerpt() }}</p>
    @endif
    <blockquote class="pre-line">{{ $hadith->text }}</blockquote>
    @if (filled($hadith->source))
        <span class="src" data-test="gunun-hadisi-kaynak">{{ $hadith->source }}</span>
    @endif
</div>
