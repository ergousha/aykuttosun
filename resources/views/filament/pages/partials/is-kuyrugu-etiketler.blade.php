@php
    /** @var list<array{name: string, label: string, bg: string, text: string, border: string}> $labels */
    $labels = is_array($getState()) ? $getState() : [];
@endphp

@if ($labels === [])
    <span class="at-gh-label-empty">—</span>
@else
    <div class="at-gh-labels" data-test="is-kuyrugu-etiketler">
        @foreach ($labels as $label)
            <span class="at-gh-label"
                style="background-color: {{ $label['bg'] }}; color: {{ $label['text'] }}; border-color: {{ $label['border'] }};"
                title="{{ $label['name'] }}">
                {{ $label['label'] }}
            </span>
        @endforeach
    </div>
@endif
