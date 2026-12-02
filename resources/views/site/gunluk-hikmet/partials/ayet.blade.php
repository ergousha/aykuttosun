{{-- Günün Âyeti kartı (eski index.html .verse). $verse: App\Models\Verse --}}
@php use App\Domain\Site\SiteIcon; @endphp
<div class="verse" data-test="gunun-ayeti">
    <span class="eyebrow">Günün Âyeti</span>
    @if (filled($verse->arabic_text))
        <p class="ar" dir="rtl" lang="ar">{{ $verse->arabic_text }}</p>
    @endif
    <blockquote>{{ $verse->text }}</blockquote>
    <div class="verse-foot">
        <span class="src" data-test="gunun-ayeti-kaynak">{{ $verse->source_label }}</span>
        <button type="button" class="icon-btn sm verse-share" data-share data-share-title="Günün Âyeti"
            data-share-text="{{ $verse->shareText() }}" aria-label="Günün âyetini paylaş"
            data-test="gunun-ayeti-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])</button>
    </div>
</div>
