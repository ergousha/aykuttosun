{{-- Medya listesi önizleme hücresi (ızgara ve liste görünümü). Panelde özel Tailwind teması yoktur;
     Filament CSS'inde bulunmayan ölçü ve hizalamalar satır içi stille verilir. --}}
@php
    /** @var \App\Models\Media $record */
    $record = $getRecord();
    $thumbnail = $record->thumbnailUrl();
    $icon = match (true) {
        $record->isAudio() => 'heroicon-o-musical-note',
        $record->isPdf() => 'heroicon-o-document-text',
        default => 'heroicon-o-clock',
    };
@endphp

<div class="overflow-hidden rounded-lg bg-gray-50 dark:bg-white/5"
    style="display: flex; align-items: center; justify-content: center; width: 100%; min-width: 5rem; aspect-ratio: 4 / 3;"
    data-test="media-preview">
    @if ($thumbnail !== null)
        <img src="{{ $thumbnail }}" alt="{{ $record->alt ?? '' }}" loading="lazy" decoding="async"
            style="width: 100%; height: 100%; object-fit: cover;">
    @else
        <x-filament::icon :icon="$icon" class="text-gray-400 dark:text-gray-500"
            style="width: 2.5rem; height: 2.5rem;" />
    @endif
</div>
