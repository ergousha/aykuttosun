{{-- Günün Hadîs-i Şerîfi kartı (eski index.html .verse; metnin satır sonları korunur). $hadith: App\Models\Hadith --}}
@php use App\Domain\Site\SiteIcon; @endphp
<div class="verse" data-test="gunun-hadisi">
    <span class="eyebrow">Günün Hadîs-i Şerîfi</span>
    @if (filled($hadith->intro))
        <p class="intro">{{ $hadith->introExcerpt() }}</p>
    @endif
    <blockquote class="pre-line">{{ $hadith->text }}</blockquote>
    <div class="verse-foot">
        @if (filled($hadith->source))
            <span class="src" data-test="gunun-hadisi-kaynak">{{ $hadith->source }}</span>
        @endif
        <button type="button" class="icon-btn sm verse-share" data-share data-share-title="Günün Hadîs-i Şerîfi"
            data-share-text="{{ $hadith->shareText() }}" aria-label="Günün hadisini paylaş"
            data-test="gunun-hadisi-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])</button>
    </div>
</div>
