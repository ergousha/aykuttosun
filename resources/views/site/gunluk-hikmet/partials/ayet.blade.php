{{-- Günün Âyeti kartı (eski index.html .verse). $verse: App\Models\Verse --}}
<div class="verse" data-test="gunun-ayeti">
    <span class="eyebrow">Günün Âyeti</span>
    @if (filled($verse->arabic_text))
        <p class="ar" dir="rtl" lang="ar">{{ $verse->arabic_text }}</p>
    @endif
    <blockquote>{{ $verse->text }}</blockquote>
    <span class="src" data-test="gunun-ayeti-kaynak">{{ $verse->source_label }}</span>
</div>
