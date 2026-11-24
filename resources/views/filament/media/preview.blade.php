{{-- Medya düzenleme sayfasındaki büyük önizleme. --}}
@php
    /** @var \App\Models\Media $record */
    $record = $getRecord();
    $url = $record->url();
@endphp

<div data-test="media-large-preview">
    @if ($url === null)
        <p class="text-sm text-gray-500 dark:text-gray-400">
            @if ($record->status === \App\Domain\Media\MediaStatus::Failed)
                Dosya işlenemedi: {{ $record->processing_error }}
            @else
                Dosya işleniyor; birkaç dakika içinde hazır olur.
            @endif
        </p>
    @elseif ($record->isImage())
        <img src="{{ $record->thumbnailUrl(960) }}" alt="{{ $record->alt ?? '' }}" class="rounded-lg"
            style="display: block; margin-inline: auto; max-height: 28rem; width: auto; max-width: 100%; height: auto;"
            @if ($record->width && $record->height) width="{{ $record->width }}" height="{{ $record->height }}" @endif>
    @elseif ($record->isAudio())
        <audio controls preload="metadata" src="{{ $url }}" class="w-full"></audio>
    @else
        <a href="{{ $url }}" target="_blank" rel="noopener"
            class="inline-flex items-center gap-2 text-primary-600 underline dark:text-primary-400">
            <x-filament::icon icon="heroicon-o-document-text" style="width: 1.25rem; height: 1.25rem;" />
            PDF dosyasını yeni sekmede aç
        </a>
    @endif
</div>
