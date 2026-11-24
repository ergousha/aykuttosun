{{-- "Bu dosya nerede kullanılıyor" listesi. --}}
@php
    $usages = \App\Filament\Resources\Media\Schemas\MediaForm::usages($getRecord());
@endphp

<div data-test="media-usages">
    @if ($usages === [])
        <p class="text-sm text-gray-500 dark:text-gray-400">Bu dosya hiçbir içerikte kullanılmıyor; güvenle silinebilir.
        </p>
    @else
        <p class="mb-3 text-sm text-gray-500 dark:text-gray-400">
            Kullanımdaki dosya silinemez. Silmek için önce aşağıdaki içeriklerden kaldırın.
        </p>
        <ul class="divide-y divide-gray-200 text-sm dark:divide-white/10">
            @foreach ($usages as $usage)
                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2">
                    <span class="font-medium text-gray-950 dark:text-white">
                        @if ($usage['url'] !== null)
                            <a href="{{ $usage['url'] }}" class="underline">{{ $usage['title'] }}</a>
                        @else
                            {{ $usage['title'] }}
                        @endif
                    </span>
                    <span class="text-gray-500 dark:text-gray-400">{{ $usage['type'] }} · {{ $usage['role'] }}</span>
                    @if ($usage['trashed'])
                        <x-filament::badge color="gray">Çöp kutusunda</x-filament::badge>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
